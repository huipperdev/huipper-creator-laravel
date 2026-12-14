<?php

namespace App\Domains\Creator\Services;

use App\Domains\Content\Models\MediaAsset;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorApplication;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Identity\Models\UserConsent;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CreatorOnboardingService
{
    public const CREATOR_TERMS_VERSION = '2026.12.1';

    public function __construct(
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    /**
     * PRD CRE-01: Submit creator onboarding application with creator terms & community rules consent.
     *
     * @param  array<string, mixed>  $input
     */
    public function submitApplication(User $applicant, array $input, ?Request $request = null): CreatorApplication
    {
        if (! $applicant->isOperational() || $applicant->isRestrictedFor('publishing')) {
            throw new AuthorizationException('Account is not eligible to apply for creator publishing.');
        }

        if ($applicant->isApprovedCreator()) {
            throw ValidationException::withMessages([
                'requested_username' => ['Your account is already an approved creator.'],
            ]);
        }

        $requestedUsername = trim((string) $input['requested_username']);
        $normalizedUsername = strtolower($requestedUsername);

        $conflict = User::query()
            ->where('username_normalized', $normalizedUsername)
            ->where('id', '!=', $applicant->id)
            ->exists();
        if ($conflict) {
            throw ValidationException::withMessages([
                'requested_username' => ['This username is already taken.'],
            ]);
        }

        $categoryId = null;
        if (! empty($input['category_public_id'])) {
            $category = Category::query()
                ->where('public_id', (string) $input['category_public_id'])
                ->where('is_active', true)
                ->firstOrFail();
            $categoryId = $category->id;
        }

        $evidenceId = null;
        if (! empty($input['verification_evidence_media_public_id'])) {
            $evidence = MediaAsset::query()
                ->where('public_id', (string) $input['verification_evidence_media_public_id'])
                ->firstOrFail();
            if ($evidence->owner_user_id !== $applicant->id || $evidence->purpose !== 'verification_doc') {
                throw new AuthorizationException('Invalid verification evidence attachment.');
            }
            $evidenceId = $evidence->id;
        }

        return DB::transaction(function () use ($applicant, $input, $requestedUsername, $categoryId, $evidenceId, $request): CreatorApplication {
            $now = now()->utc();
            $ipHash = $request?->ip() ? hash('sha256', $request->ip().config('app.key')) : null;
            $ua = $request ? substr((string) $request->userAgent(), 0, 500) : null;

            foreach (['creator_terms', 'community_rules'] as $consentType) {
                UserConsent::query()->create([
                    'user_id' => $applicant->id,
                    'consent_type' => $consentType,
                    'policy_version' => self::CREATOR_TERMS_VERSION,
                    'accepted' => true,
                    'ip_hash' => $ipHash,
                    'user_agent' => $ua,
                    'recorded_at' => $now,
                ]);
            }

            $application = CreatorApplication::query()->create([
                'user_id' => $applicant->id,
                'category_id' => $categoryId,
                'requested_display_name' => trim((string) $input['requested_display_name']),
                'requested_username' => $requestedUsername,
                'bio' => trim((string) $input['bio']),
                'country_code' => strtoupper(trim((string) $input['country_code'])),
                'verification_evidence_media_id' => $evidenceId,
                'status' => 'submitted',
                'submitted_at_utc' => $now,
            ]);

            $applicant->update([
                'creator_review_state' => 'submitted',
            ]);

            $this->auditLogger->record(
                actor: $applicant,
                action: 'creator.application_submitted',
                targetType: 'creator_application',
                targetPublicId: $application->public_id,
                reason: 'Creator onboarding application submitted',
                request: $request,
            );

            return $application;
        });
    }

    /**
     * PRD CRE-02: Admin reviews application (approved | changes_requested | rejected) with mandatory reason.
     */
    public function reviewApplication(
        User $admin,
        CreatorApplication $application,
        string $decision,
        string $reason,
    ): CreatorApplication {
        if (! $admin->hasStaffCapability('users') && ! $admin->hasStaffCapability('moderation')) {
            throw new AuthorizationException('Staff users or moderation capability is required to review creator applications.');
        }

        if (! in_array($decision, ['approved', 'changes_requested', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => ['Invalid review decision.']]);
        }

        return DB::transaction(function () use ($admin, $application, $decision, $reason): CreatorApplication {
            $applicant = User::query()->lockForUpdate()->findOrFail($application->user_id);
            $beforeState = [
                'primary_role' => $applicant->primary_role,
                'creator_review_state' => $applicant->creator_review_state,
                'application_status' => $application->status,
            ];

            $application->update([
                'status' => $decision,
                'latest_reviewer_feedback' => trim($reason),
                'reviewed_by_user_id' => $admin->id,
                'reviewed_at_utc' => now()->utc(),
            ]);

            DB::table('creator_review_events')->insert([
                'creator_application_id' => $application->id,
                'actor_user_id' => $admin->id,
                'decision' => $decision,
                'reason' => trim($reason),
                'created_at' => now()->utc(),
            ]);

            if ($decision === 'approved') {
                // Record username redirect if username changed on approval
                $newNormalized = strtolower($application->requested_username);
                if ($applicant->username_normalized !== $newNormalized) {
                    DB::table('creator_username_redirects')->updateOrInsert(
                        ['old_username_normalized' => $applicant->username_normalized],
                        ['user_id' => $applicant->id, 'created_at' => now()->utc()]
                    );
                }

                $applicant->update([
                    'display_name' => $application->requested_display_name,
                    'username' => $application->requested_username,
                    'primary_role' => 'creator',
                    'creator_review_state' => 'approved',
                ]);

                CreatorProfile::query()->updateOrCreate(
                    ['user_id' => $applicant->id],
                    [
                        'primary_category_id' => $application->category_id,
                        'bio' => $application->bio,
                        'country_code' => $application->country_code,
                        'profile_mode' => 'free',
                    ]
                );
            } else {
                $applicant->update([
                    'creator_review_state' => $decision,
                ]);
            }

            $this->auditLogger->record(
                actor: $admin,
                action: 'creator.application_reviewed',
                targetType: 'creator_application',
                targetPublicId: $application->public_id,
                reason: $reason,
                beforeState: $beforeState,
                afterState: ['decision' => $decision, 'user_public_id' => $applicant->public_id],
            );

            $this->outboxRecorder->record(
                eventType: 'CreatorApplicationReviewed',
                aggregateType: 'creator_application',
                aggregatePublicId: $application->public_id,
                payload: [
                    'user_public_id' => $applicant->public_id,
                    'decision' => $decision,
                    'feedback' => trim($reason),
                ],
                actorPublicId: $admin->public_id,
            );

            return $application->fresh() ?? $application;
        });
    }

    /**
     * PRD Section 07 Profile editor: updates bio, avatar/cover, crop metadata, sanitized links, policies, and safe username rename.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateProfile(User $creator, array $input): CreatorProfile
    {
        if (! $creator->isApprovedCreator()) {
            throw new AuthorizationException('Only approved creators may manage a creator profile.');
        }

        $sanitizedLinks = $this->sanitizeExternalLinks((array) ($input['external_links'] ?? []));

        return DB::transaction(function () use ($creator, $input, $sanitizedLinks): CreatorProfile {
            $profile = CreatorProfile::query()->firstOrCreate(
                ['user_id' => $creator->id],
                ['profile_mode' => 'free']
            );

            if (! empty($input['username'])) {
                $newUsername = trim((string) $input['username']);
                $newNormalized = strtolower($newUsername);

                if ($newNormalized !== $creator->username_normalized) {
                    $taken = User::query()
                        ->where('username_normalized', $newNormalized)
                        ->where('id', '!=', $creator->id)
                        ->exists();
                    if ($taken) {
                        throw ValidationException::withMessages([
                            'username' => ['This username is already taken.'],
                        ]);
                    }

                    DB::table('creator_username_redirects')->updateOrInsert(
                        ['old_username_normalized' => $creator->username_normalized],
                        ['user_id' => $creator->id, 'created_at' => now()->utc()]
                    );
                    // Remove any stale redirect pointing from the new username back to someone else
                    DB::table('creator_username_redirects')
                        ->where('old_username_normalized', $newNormalized)
                        ->delete();

                    $creator->username = $newUsername;
                }
            }

            if (! empty($input['display_name'])) {
                $creator->display_name = trim((string) $input['display_name']);
            }
            $creator->save();

            $avatarId = $profile->avatar_media_id;
            if (! empty($input['avatar_media_public_id'])) {
                $avatar = MediaAsset::query()->where('public_id', (string) $input['avatar_media_public_id'])->firstOrFail();
                if ($avatar->owner_user_id !== $creator->id || ! $avatar->isPublishable() || $avatar->media_kind !== 'image') {
                    throw new AuthorizationException('Avatar must be a processed image owned by this creator.');
                }
                $avatarId = $avatar->id;
            }

            $coverId = $profile->cover_media_id;
            if (! empty($input['cover_media_public_id'])) {
                $cover = MediaAsset::query()->where('public_id', (string) $input['cover_media_public_id'])->firstOrFail();
                if ($cover->owner_user_id !== $creator->id || ! $cover->isPublishable() || $cover->media_kind !== 'image') {
                    throw new AuthorizationException('Cover must be a processed image owned by this creator.');
                }
                $coverId = $cover->id;
            }

            $categoryId = $profile->primary_category_id;
            if (! empty($input['category_public_id'])) {
                $cat = Category::query()->where('public_id', (string) $input['category_public_id'])->where('is_active', true)->firstOrFail();
                $categoryId = $cat->id;
            }

            $previousProfileMode = $profile->profile_mode;
            $nextProfileMode = isset($input['profile_mode']) && in_array($input['profile_mode'], ['free', 'subscription'], true)
                ? $input['profile_mode']
                : $profile->profile_mode;

            $nextMessagePolicy = isset($input['message_policy']) && in_array($input['message_policy'], ['off', 'free_eligible', 'subscribers_only', 'paid_sending'], true)
                ? $input['message_policy']
                : $profile->message_policy;

            $nextCallPolicy = isset($input['call_policy']) && in_array($input['call_policy'], ['off', 'approved_contacts', 'subscribers_only'], true)
                ? $input['call_policy']
                : $profile->call_policy;

            // Synchronize companion messaging & calling columns atomically (PRD Sec 07, 16, 18)
            $allowFreeMessages = match ($nextMessagePolicy) {
                'paid_sending' => false,
                default => true,
            };
            $callsEnabled = $nextCallPolicy !== 'off';
            $callsAccessMode = match ($nextCallPolicy) {
                'off' => 'disabled',
                'approved_contacts' => 'all_followers',
                default => 'subscribers',
            };

            $profile->update([
                'primary_category_id' => $categoryId,
                'headline' => isset($input['headline']) ? strip_tags(trim((string) $input['headline'])) : $profile->headline,
                'bio' => isset($input['bio']) ? strip_tags(trim((string) $input['bio'])) : $profile->bio,
                'avatar_media_id' => $avatarId,
                'cover_media_id' => $coverId,
                'crop_focal_metadata' => isset($input['crop_focal_metadata']) ? (array) $input['crop_focal_metadata'] : $profile->crop_focal_metadata,
                'external_links' => $sanitizedLinks !== [] ? $sanitizedLinks : ($input['external_links'] ?? $profile->external_links),
                'location_label' => isset($input['location_label']) ? strip_tags(trim((string) $input['location_label'])) : $profile->location_label,
                'location_visible' => isset($input['location_visible']) ? (bool) $input['location_visible'] : $profile->location_visible,
                'profile_mode' => $nextProfileMode,
                'message_policy' => $nextMessagePolicy,
                'allow_free_fan_messages' => $allowFreeMessages,
                'paid_message_send_price_minor' => isset($input['paid_message_send_price_minor'])
                    ? (int) $input['paid_message_send_price_minor']
                    : $profile->paid_message_send_price_minor,
                'paid_send_subscriber_exempt' => isset($input['paid_send_subscriber_exempt'])
                    ? (bool) $input['paid_send_subscriber_exempt']
                    : (bool) ($profile->paid_send_subscriber_exempt ?? true),
                'call_policy' => $nextCallPolicy,
                'calls_enabled' => $callsEnabled,
                'calls_access_mode' => $callsAccessMode,
            ]);

            // PRD Sec 07 & 12: Switching subscription -> free stops new subscription sales and schedules
            // existing renewals to end at period-end while preserving already-paid access.
            if ($previousProfileMode === 'subscription' && $nextProfileMode === 'free') {
                \App\Domains\Subscription\Models\SubscriptionPlanVersion::query()
                    ->where('creator_user_id', $creator->id)
                    ->where('status', 'active')
                    ->update(['status' => 'archived']);

                $affectedCount = \App\Domains\Subscription\Models\Subscription::query()
                    ->where('creator_user_id', $creator->id)
                    ->whereIn('status', ['active', 'grace'])
                    ->update([
                        'cancel_at_period_end' => true,
                        'canceled_at_utc' => now()->utc(),
                        'status' => 'canceled_at_period_end',
                    ]);

                $this->auditLogger->record(
                    actor: $creator,
                    action: 'creator.profile_switched_to_free',
                    targetType: 'creator_profile',
                    targetPublicId: $profile->public_id,
                    reason: 'Creator switched profile from subscription to free; renewals scheduled to stop at period end',
                    beforeState: ['profile_mode' => 'subscription'],
                    afterState: ['profile_mode' => 'free', 'subscriptions_set_cancel_at_period_end' => $affectedCount],
                );

                $this->outboxRecorder->record(
                    eventType: 'CreatorSwitchedToFreeProfile',
                    aggregateType: 'creator_profile',
                    aggregatePublicId: $profile->public_id,
                    payload: ['creator_public_id' => $creator->public_id, 'affected_subscriptions' => $affectedCount],
                    actorPublicId: $creator->public_id,
                );
            }

            return $profile->fresh(['category', 'avatarMedia', 'coverMedia']) ?? $profile;
        });
    }

    /**
     * PRD CRE-03: Public verification badge is strictly admin-controlled with an explanation.
     */
    public function setVerificationBadge(User $admin, User $creator, bool $verified, string $explanation): CreatorProfile
    {
        if (! $admin->hasStaffCapability('users')) {
            throw new AuthorizationException('Staff users capability is required to manage verification badges.');
        }

        $profile = CreatorProfile::query()->firstOrCreate(['user_id' => $creator->id]);
        $before = ['is_verified_badge' => $profile->is_verified_badge];

        $profile->update([
            'is_verified_badge' => $verified,
            'verification_badge_note' => trim($explanation),
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'creator.verification_badge_updated',
            targetType: 'creator_profile',
            targetPublicId: $profile->public_id,
            reason: $explanation,
            beforeState: $before,
            afterState: ['is_verified_badge' => $verified],
        );

        return $profile;
    }

    /**
     * @param  array<int, mixed>  $rawLinks
     * @return list<array{label: string, url: string}>
     */
    private function sanitizeExternalLinks(array $rawLinks): array
    {
        $clean = [];
        foreach (array_slice($rawLinks, 0, 5) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $label = strip_tags(trim((string) ($entry['label'] ?? 'Link')));
            $url = trim((string) ($entry['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $parsed = parse_url($url);
            if ($parsed === false || strtolower((string) ($parsed['scheme'] ?? '')) !== 'https' || empty($parsed['host'])) {
                throw ValidationException::withMessages([
                    'external_links' => ["External link [{$url}] must use a valid https:// URL."],
                ]);
            }
            $clean[] = [
                'label' => substr($label !== '' ? $label : $parsed['host'], 0, 40),
                'url' => $url,
            ];
        }

        return $clean;
    }
}
