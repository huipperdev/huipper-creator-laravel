<?php

namespace App\Domains\ModerationSupport\Services;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\ModerationSupport\Models\ModerationAction;
use App\Domains\ModerationSupport\Models\ModerationAppeal;
use App\Domains\ModerationSupport\Models\Report;
use App\Domains\Social\Models\Comment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * PRD Sections 22 & 29:
 * Unified content reporting, SLA prioritization, revision-checked moderation actions, and independent appeal trail.
 */
final readonly class ModerationService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function submitReport(User $reporter, array $input): Report
    {
        if (! $reporter->isOperational()) {
            throw new AuthorizationException('Account cannot submit reports.');
        }

        $targetType = (string) $input['target_type'];
        $targetPublicId = trim((string) $input['target_public_id']);
        $reasonCode = trim((string) $input['reason_code']);

        $targetVersion = 1;
        if ($targetType === 'post') {
            $post = Post::query()->where('public_id', $targetPublicId)->firstOrFail();
            $targetVersion = $post->current_version;
        } elseif ($targetType === 'story') {
            $story = Story::query()->where('public_id', $targetPublicId)->firstOrFail();
            // PRD Section 11: Reported items retain bounded evidence for review even when public lifetime ends
            $story->update(['retained_for_moderation' => true]);
        } elseif ($targetType === 'comment') {
            Comment::query()->where('public_id', $targetPublicId)->firstOrFail();
        } elseif ($targetType === 'creator_profile') {
            User::query()->where('public_id', $targetPublicId)->firstOrFail();
        } else {
            throw ValidationException::withMessages(['target_type' => ['Unsupported report target_type.']]);
        }

        $priority = in_array($reasonCode, ['imminent_harm', 'child_safety', 'illegal_content'], true)
            ? 'critical'
            : (in_array($reasonCode, ['harassment', 'copyright', 'non_consensual'], true) ? 'urgent' : 'normal');

        // PRD Section 29 operational targets: critical immediate/15m, urgent 1h, normal 24h
        $slaDue = match ($priority) {
            'critical' => now()->utc()->addMinutes(15),
            'urgent' => now()->utc()->addHour(),
            default => now()->utc()->addHours(24),
        };

        return Report::query()->create([
            'reporter_user_id' => $reporter->id,
            'target_type' => $targetType,
            'target_public_id' => $targetPublicId,
            'target_version' => $targetVersion,
            'reason_code' => $reasonCode,
            'details' => isset($input['details']) ? mb_substr(strip_tags(trim((string) $input['details'])), 0, 1000) : null,
            'priority' => $priority,
            'status' => 'open',
            'sla_due_at_utc' => $slaDue,
        ]);
    }

    /**
     * PRD Section 22: Execute moderation decision with revision check, audit log, and outbox notification.
     */
    public function executeAction(
        User $admin,
        string $targetType,
        string $targetPublicId,
        string $actionTaken,
        string $reason,
        ?int $expectedVersion = null,
        ?Report $report = null,
    ): ModerationAction {
        if (! $admin->hasStaffCapability('moderation')) {
            throw new AuthorizationException('Staff moderation capability is required.');
        }

        if (! in_array($actionTaken, ['approve', 'quarantine', 'remove', 'restore', 'dismiss'], true)) {
            throw ValidationException::withMessages(['action_taken' => ['Unsupported moderation action.']]);
        }

        return DB::transaction(function () use ($admin, $targetType, $targetPublicId, $actionTaken, $reason, $expectedVersion, $report): ModerationAction {
            $evidenceSnapshot = [];
            $affectedOwnerPublicId = null;

            if ($targetType === 'post') {
                $post = Post::query()->with('creator')->where('public_id', $targetPublicId)->lockForUpdate()->firstOrFail();
                if ($expectedVersion !== null && $post->current_version !== $expectedVersion) {
                    throw new RuntimeException(
                        "STALE_REVISION: Post changed from v{$expectedVersion} to v{$post->current_version} during review."
                    );
                }
                $evidenceSnapshot = ['state_before' => $post->state, 'version' => $post->current_version];
                $affectedOwnerPublicId = $post->creator?->public_id;

                if ($actionTaken === 'quarantine') {
                    $post->update(['state' => 'quarantined', 'moderation_note' => $reason]);
                } elseif ($actionTaken === 'remove') {
                    $post->update(['state' => 'removed', 'moderation_note' => $reason]);
                } elseif ($actionTaken === 'restore' || $actionTaken === 'approve') {
                    $post->update(['state' => 'published', 'published_at_utc' => $post->published_at_utc ?? now()->utc(), 'moderation_note' => $reason]);
                }
            } elseif ($targetType === 'story') {
                $story = Story::query()->with('creator')->where('public_id', $targetPublicId)->lockForUpdate()->firstOrFail();
                $evidenceSnapshot = ['state_before' => $story->state];
                $affectedOwnerPublicId = $story->creator?->public_id;

                if ($actionTaken === 'quarantine' || $actionTaken === 'remove') {
                    $story->update(['state' => $actionTaken === 'quarantine' ? 'quarantined' : 'removed', 'retained_for_moderation' => true]);
                } elseif ($actionTaken === 'restore' || $actionTaken === 'approve') {
                    $story->update(['state' => 'published']);
                }
            } elseif ($targetType === 'comment') {
                $comment = Comment::query()->with('author')->where('public_id', $targetPublicId)->lockForUpdate()->firstOrFail();
                $evidenceSnapshot = ['state_before' => $comment->state, 'body' => $comment->body];
                $affectedOwnerPublicId = $comment->author?->public_id;

                if ($actionTaken === 'remove' || $actionTaken === 'quarantine') {
                    if ($comment->state === 'visible') {
                        $comment->update([
                            'state' => 'removed_by_moderator',
                            'deleted_at_utc' => now()->utc(),
                            'removed_by_user_id' => $admin->id,
                            'removal_reason' => $reason,
                        ]);
                        Post::query()->where('id', $comment->post_id)->where('comments_count', '>', 0)->decrement('comments_count');
                    }
                } elseif ($actionTaken === 'restore') {
                    $comment->update(['state' => 'visible', 'deleted_at_utc' => null]);
                    Post::query()->where('id', $comment->post_id)->increment('comments_count');
                }
            }

            $modAction = ModerationAction::query()->create([
                'report_id' => $report?->id,
                'actor_user_id' => $admin->id,
                'target_type' => $targetType,
                'target_public_id' => $targetPublicId,
                'action_taken' => $actionTaken,
                'reason' => trim($reason),
                'evidence_snapshot' => $evidenceSnapshot,
                'created_at' => now()->utc(),
            ]);

            if ($report !== null) {
                $report->update([
                    'status' => $actionTaken === 'dismiss' ? 'dismissed' : 'actioned',
                    'assigned_admin_id' => $admin->id,
                    'resolution_outcome' => $actionTaken,
                    'resolution_reason' => trim($reason),
                    'resolved_at_utc' => now()->utc(),
                ]);
            }

            $this->auditLogger->record(
                actor: $admin,
                action: "moderation.{$actionTaken}",
                targetType: $targetType,
                targetPublicId: $targetPublicId,
                reason: $reason,
                beforeState: $evidenceSnapshot,
                afterState: ['action_taken' => $actionTaken, 'moderation_action_id' => $modAction->public_id],
            );

            $this->outboxRecorder->record(
                eventType: 'ModerationActionRecorded',
                aggregateType: $targetType,
                aggregatePublicId: $targetPublicId,
                payload: [
                    'moderation_action_public_id' => $modAction->public_id,
                    'action_taken' => $actionTaken,
                    'reason' => trim($reason),
                    'affected_owner_public_id' => $affectedOwnerPublicId,
                ],
                actorPublicId: $admin->public_id,
            );

            return $modAction;
        });
    }

    public function submitAppeal(User $appellant, ModerationAction $action, string $statement): ModerationAppeal
    {
        if (! $appellant->isOperational()) {
            throw new AuthorizationException('Account cannot submit appeals.');
        }

        return ModerationAppeal::query()->create([
            'moderation_action_id' => $action->id,
            'appellant_user_id' => $appellant->id,
            'appeal_statement' => mb_substr(strip_tags(trim($statement)), 0, 1500),
            'status' => 'pending',
        ]);
    }

    public function resolveAppeal(
        User $reviewer,
        ModerationAppeal $appeal,
        string $decision,
        string $reason,
    ): ModerationAppeal {
        if (! $reviewer->hasStaffCapability('moderation')) {
            throw new AuthorizationException('Staff moderation capability is required.');
        }

        if (! in_array($decision, ['upheld', 'overturned'], true)) {
            throw ValidationException::withMessages(['decision' => ['Appeal decision must be upheld or overturned.']]);
        }

        return DB::transaction(function () use ($reviewer, $appeal, $decision, $reason): ModerationAppeal {
            $action = ModerationAction::query()->findOrFail($appeal->moderation_action_id);

            $appeal->update([
                'status' => $decision,
                'reviewer_user_id' => $reviewer->id,
                'decision_reason' => trim($reason),
                'reviewed_at_utc' => now()->utc(),
            ]);

            if ($decision === 'overturned') {
                $this->executeAction(
                    admin: $reviewer,
                    targetType: $action->target_type,
                    targetPublicId: $action->target_public_id,
                    actionTaken: 'restore',
                    reason: 'Appeal overturned: '.$reason,
                );
            }

            $this->auditLogger->record(
                actor: $reviewer,
                action: "moderation.appeal_{$decision}",
                targetType: 'moderation_appeal',
                targetPublicId: $appeal->public_id,
                reason: $reason,
            );

            return $appeal->fresh() ?? $appeal;
        });
    }
}
