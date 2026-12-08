<?php

namespace App\Domains\Realtime\Services;

use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Messaging\Models\Conversation;
use App\Domains\Operations\Services\PluginRuntimeRegistry;
use App\Domains\Realtime\Events\RealtimeSessionBroadcast;
use App\Domains\Realtime\Models\CallSession;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 17: Agora Live Streaming (public/followers/subscribers, 60s host reconnect,
 * INT-08 moderator termination) & Free 1:1 Audio/Video Calls (atomic state machine, 30s ring timeout,
 * mutual-consent audio->video upgrade, short-lived 5-min server-signed RTC tokens).
 */
final readonly class AgoraRtcService
{
    public const TOKEN_TTL_SECONDS = 300; // 5 minutes per PRD Section 17

    public function __construct(
        private ContentEntitlementService $entitlements,
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    /**
     * Generates a short-lived (5-minute) signed RTC token without ever leaking App Certificate.
     *
     * @return array{app_id: string, channel_name: string, rtc_token: string, uid: string, role: string, expires_at_utc: string}
     */
    public function issueRtcToken(string $channelName, User $user, string $role): array
    {
        $appId = (string) config('services.agora.app_id', env('AGORA_APP_ID', 'agora_sandbox_app'));
        $appCert = (string) config('services.agora.app_certificate', env('AGORA_APP_CERTIFICATE', config('app.key')));
        $expiresAt = now()->utc()->addSeconds(self::TOKEN_TTL_SECONDS);
        $expiresTs = $expiresAt->timestamp;

        $payload = "{$appId}:{$channelName}:{$user->public_id}:{$role}:{$expiresTs}";
        $signature = hash_hmac('sha256', $payload, $appCert);

        return [
            'app_id' => $appId,
            'channel_name' => $channelName,
            'rtc_token' => '007'.base64_encode("{$payload}:{$signature}"),
            'uid' => $user->public_id,
            'role' => $role,
            'expires_at_utc' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{session: LiveSession, rtc: array<string, string>}
     */
    public function startLiveSession(User $creator, string $title, string $accessMode = 'public'): array
    {
        if (! app(PluginRuntimeRegistry::class)->isEnabled('agora-live-hd')) {
            throw new AuthorizationException('Agora Live & Calls plugin is currently disabled by administrator.');
        }

        if (! $creator->isApprovedCreator() || $creator->isRestrictedFor('live')) {
            throw new AuthorizationException('Only approved, unrestricted creators can start a live stream.');
        }

        if (! in_array($accessMode, ['public', 'followers', 'subscribers'], true)) {
            throw ValidationException::withMessages(['access_mode' => ['Invalid live access mode.']]);
        }

        $alreadyLive = LiveSession::query()
            ->where('creator_user_id', $creator->id)
            ->whereIn('status', ['live', 'reconnecting'])
            ->exists();
        if ($alreadyLive) {
            throw ValidationException::withMessages(['live' => ['You already have an active live session.']]);
        }

        return DB::transaction(function () use ($creator, $title, $accessMode): array {
            $channelName = 'live_'.strtolower((string) Str::ulid());
            $session = LiveSession::query()->create([
                'creator_user_id' => $creator->id,
                'title' => trim($title),
                'access_mode' => $accessMode,
                'status' => 'live',
                'agora_channel_name' => $channelName,
                'started_at_utc' => now()->utc(),
            ]);

            DB::table('live_participants')->insert([
                'live_session_id' => $session->id,
                'user_id' => $creator->id,
                'role' => 'host',
                'joined_at_utc' => now()->utc(),
            ]);

            return [
                'session' => $session,
                'rtc' => $this->issueRtcToken($channelName, $creator, 'publisher'),
            ];
        });
    }

    /**
     * @return array{session: LiveSession, rtc: array<string, string>}
     */
    public function joinLiveSession(User $viewer, LiveSession $session): array
    {
        if (! in_array($session->status, ['live', 'reconnecting'], true)) {
            throw new AuthorizationException('This live session is no longer active.');
        }

        if ($viewer->id !== $session->creator_user_id) {
            if ($this->entitlements->isBlockedBetween($viewer, $session->creator_user_id)) {
                throw new AuthorizationException('You cannot join this creator\'s live session.');
            }

            if ($session->access_mode === 'followers') {
                $isFollowing = DB::table('follows')
                    ->where('follower_user_id', $viewer->id)
                    ->where('creator_user_id', $session->creator_user_id)
                    ->exists();
                if (! $isFollowing && ! $this->entitlements->hasActiveSubscription($viewer, $session->creator_user_id)) {
                    throw new AuthorizationException('Follow this creator to join this live session.');
                }
            } elseif ($session->access_mode === 'subscribers') {
                if (! $this->entitlements->hasActiveSubscription($viewer, $session->creator_user_id)) {
                    throw new AuthorizationException('An active subscription is required for this live session.');
                }
            }
        }

        $kicked = DB::table('live_participants')
            ->where('live_session_id', $session->id)
            ->where('user_id', $viewer->id)
            ->whereNotNull('kicked_at_utc')
            ->exists();
        if ($kicked) {
            throw new AuthorizationException('You were removed from this live session.');
        }

        $role = $viewer->id === $session->creator_user_id ? 'host' : 'audience';

        DB::table('live_participants')->upsert(
            [[
                'live_session_id' => $session->id,
                'user_id' => $viewer->id,
                'role' => $role,
                'joined_at_utc' => now()->utc(),
                'left_at_utc' => null,
            ]],
            ['live_session_id', 'user_id'],
            ['left_at_utc']
        );

        $activeCount = DB::table('live_participants')
            ->where('live_session_id', $session->id)
            ->where('role', 'audience')
            ->whereNull('left_at_utc')
            ->whereNull('kicked_at_utc')
            ->count();

        $session->update([
            'viewer_count_current' => $activeCount,
            'viewer_count_peak' => max($session->viewer_count_peak, $activeCount),
        ]);

        return [
            'session' => $session->fresh() ?? $session,
            'rtc' => $this->issueRtcToken(
                $session->agora_channel_name,
                $viewer,
                $role === 'host' ? 'publisher' : 'subscriber'
            ),
        ];
    }

    public function markHostReconnecting(User $creator, LiveSession $session): LiveSession
    {
        if ($session->creator_user_id !== $creator->id || $session->status !== 'live') {
            throw new AuthorizationException('Only the active host can enter reconnect state.');
        }

        $session->update([
            'status' => 'reconnecting',
            'reconnect_deadline_utc' => now()->utc()->addSeconds(60),
        ]);

        return $session->fresh() ?? $session;
    }

    public function hostReconnected(User $creator, LiveSession $session): LiveSession
    {
        if ($session->creator_user_id !== $creator->id || $session->status !== 'reconnecting') {
            throw new AuthorizationException('Live session is not awaiting host reconnect.');
        }

        if ($session->reconnect_deadline_utc !== null && $session->reconnect_deadline_utc->isPast()) {
            $session->update(['status' => 'ended', 'ended_at_utc' => now()->utc()]);

            throw ValidationException::withMessages(['session' => ['The 60-second host reconnect window expired; session ended.']]);
        }

        $session->update(['status' => 'live', 'reconnect_deadline_utc' => null]);

        return $session->fresh() ?? $session;
    }

    public function postLiveChatMessage(User $user, LiveSession $session, string $body): array
    {
        if ($session->status !== 'live') {
            throw ValidationException::withMessages(['session' => ['Live chat is only open while the session is live.']]);
        }

        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw ValidationException::withMessages(['body' => ['Chat message cannot be empty.']]);
        }

        $publicId = (string) Str::ulid();
        $now = now()->utc();
        DB::table('live_chat_messages')->insert([
            'public_id' => $publicId,
            'live_session_id' => $session->id,
            'user_id' => $user->id,
            'body' => Str::limit($cleanBody, 500, ''),
            'is_deleted' => false,
            'created_at' => $now,
        ]);

        return [
            'public_id' => $publicId,
            'username' => $user->username,
            'body' => Str::limit($cleanBody, 500, ''),
            'created_at_utc' => $now->toIso8601String(),
        ];
    }

    public function endLiveSession(User $creator, LiveSession $session): LiveSession
    {
        if ($session->creator_user_id !== $creator->id) {
            throw new AuthorizationException('Only the host can end this live session.');
        }

        $session->update([
            'status' => 'ended',
            'ended_at_utc' => now()->utc(),
            'viewer_count_current' => 0,
        ]);

        return $session->fresh() ?? $session;
    }

    /**
     * PRD INT-08: Moderator live termination immediately blocks new joins/tokens,
     * notifies participants via Reverb, and writes an immutable audit log entry.
     */
    public function terminateLiveSessionByModerator(User $moderator, LiveSession $session, string $reason): LiveSession
    {
        if (! $moderator->hasStaffCapability('moderation')) {
            throw new AuthorizationException('Moderation capability required to terminate live sessions.');
        }

        $session->update([
            'status' => 'terminated_by_moderator',
            'ended_at_utc' => now()->utc(),
            'viewer_count_current' => 0,
            'termination_reason' => trim($reason),
            'terminated_by_user_id' => $moderator->id,
        ]);

        $this->auditLogger->record(
            actor: $moderator,
            action: 'live.terminated_by_moderator',
            targetType: 'live_session',
            targetPublicId: $session->public_id,
            reason: $reason,
        );

        $this->outboxRecorder->record(
            eventType: 'LiveSessionTerminated',
            aggregateType: 'live_session',
            aggregatePublicId: $session->public_id,
            payload: ['reason' => $reason],
            actorPublicId: $moderator->public_id,
        );

        $creator = $session->creator()->first();
        if ($creator !== null) {
            try {
                event(new RealtimeSessionBroadcast(
                    targetUserPublicId: $creator->public_id,
                    eventType: 'live_terminated',
                    payload: ['live_public_id' => $session->public_id, 'reason' => $reason],
                ));
            } catch (\Throwable) {
            }
        }

        return $session->fresh() ?? $session;
    }

    /**
     * PRD Section 17: Free 1:1 Audio/Video Calls (atomic state machine, 30s ring timeout).
     *
     * @return array{call: CallSession, rtc: array<string, string>}
     */
    public function initiateCall(User $caller, Conversation $conversation, string $callType = 'audio'): array
    {
        if (! app(PluginRuntimeRegistry::class)->isEnabled('agora-live-hd')) {
            throw new AuthorizationException('Agora Live & Calls plugin is currently disabled by administrator.');
        }

        if (! $conversation->involves($caller) || $conversation->is_locked_by_moderation) {
            throw new AuthorizationException('You cannot start a call in this conversation.');
        }

        if (! in_array($callType, ['audio', 'video'], true)) {
            throw ValidationException::withMessages(['call_type' => ['Call type must be audio or video.']]);
        }

        $calleeId = $caller->id === $conversation->fan_user_id
            ? $conversation->creator_user_id
            : $conversation->fan_user_id;
        $callee = User::query()->findOrFail($calleeId);

        if (! $callee->isOperational() || $this->entitlements->isBlockedBetween($caller, $callee->id)) {
            throw new AuthorizationException('Calls are unavailable between these accounts.');
        }

        // Enforce creator call policy when a fan initiates the call
        $profile = CreatorProfile::query()->where('user_id', $conversation->creator_user_id)->first();
        if ($profile !== null && (! $profile->calls_enabled || $profile->calls_access_mode === 'disabled')) {
            throw new AuthorizationException('This creator has disabled 1:1 calls.');
        }

        if ($caller->id === $conversation->fan_user_id && $profile !== null) {
            if ($profile->calls_access_mode === 'subscribers' && ! $this->entitlements->hasActiveSubscription($caller, $conversation->creator_user_id)) {
                throw new AuthorizationException('An active subscription is required to call this creator.');
            }
        }

        // Expire any stale ringing calls older than 30s before checking concurrency
        CallSession::query()
            ->where('status', 'ringing')
            ->where('ring_expires_at_utc', '<', now()->utc())
            ->update(['status' => 'missed', 'ended_at_utc' => now()->utc()]);

        $busy = CallSession::query()
            ->whereIn('status', ['ringing', 'active'])
            ->where(function ($q) use ($caller, $callee): void {
                $q->whereIn('caller_user_id', [$caller->id, $callee->id])
                    ->orWhereIn('callee_user_id', [$caller->id, $callee->id]);
            })
            ->exists();
        if ($busy) {
            throw ValidationException::withMessages(['call' => ['One of the participants is already on another call.']]);
        }

        return DB::transaction(function () use ($caller, $callee, $conversation, $callType): array {
            $channelName = 'call_'.strtolower((string) Str::ulid());
            $call = CallSession::query()->create([
                'conversation_id' => $conversation->id,
                'caller_user_id' => $caller->id,
                'callee_user_id' => $callee->id,
                'call_type' => $callType,
                'status' => 'ringing',
                'agora_channel_name' => $channelName,
                'ring_expires_at_utc' => now()->utc()->addSeconds(30),
            ]);

            DB::table('call_participants')->insert([
                ['call_session_id' => $call->id, 'user_id' => $caller->id, 'joined_at_utc' => now()->utc()],
                ['call_session_id' => $call->id, 'user_id' => $callee->id, 'joined_at_utc' => null],
            ]);

            NotificationRecord::query()->create([
                'user_id' => $callee->id,
                'category' => 'live_call',
                'title' => "Incoming {$callType} call from @{$caller->username}",
                'body' => 'Tap to answer within 30 seconds.',
                'action_url' => "/messages?c={$conversation->public_id}",
                'payload' => ['call_public_id' => $call->public_id, 'call_type' => $callType],
            ]);

            try {
                event(new RealtimeSessionBroadcast(
                    targetUserPublicId: $callee->public_id,
                    eventType: 'call_ringing',
                    payload: ['call_public_id' => $call->public_id, 'caller_username' => $caller->username, 'call_type' => $callType],
                ));
            } catch (\Throwable) {
            }

            return [
                'call' => $call,
                'rtc' => $this->issueRtcToken($channelName, $caller, 'publisher'),
            ];
        });
    }

    /**
     * @return array{call: CallSession, rtc: array<string, string>}
     */
    public function acceptCall(User $callee, CallSession $call): array
    {
        return DB::transaction(function () use ($callee, $call): array {
            $locked = CallSession::query()->where('id', $call->id)->lockForUpdate()->firstOrFail();
            if ($locked->callee_user_id !== $callee->id) {
                throw new AuthorizationException('Only the callee can accept this call.');
            }
            if ($locked->status !== 'ringing') {
                throw ValidationException::withMessages(['call' => ['Call is no longer ringing.']]);
            }
            if ($locked->ring_expires_at_utc->isPast()) {
                $locked->update(['status' => 'missed', 'ended_at_utc' => now()->utc()]);
                throw ValidationException::withMessages(['call' => ['Call ring timed out after 30 seconds.']]);
            }

            $locked->update([
                'status' => 'active',
                'started_at_utc' => now()->utc(),
            ]);

            DB::table('call_participants')
                ->where('call_session_id', $locked->id)
                ->where('user_id', $callee->id)
                ->update(['joined_at_utc' => now()->utc()]);

            return [
                'call' => $locked->fresh() ?? $locked,
                'rtc' => $this->issueRtcToken($locked->agora_channel_name, $callee, 'publisher'),
            ];
        });
    }

    public function declineCall(User $callee, CallSession $call): CallSession
    {
        if ($call->callee_user_id !== $callee->id || $call->status !== 'ringing') {
            throw new AuthorizationException('Only the callee can decline a ringing call.');
        }

        $call->update(['status' => 'declined', 'ended_at_utc' => now()->utc()]);

        return $call->fresh() ?? $call;
    }

    public function endCall(User $actor, CallSession $call): CallSession
    {
        if ($call->caller_user_id !== $actor->id && $call->callee_user_id !== $actor->id) {
            throw new AuthorizationException('Only call participants can end this call.');
        }

        $now = now()->utc();
        $duration = $call->started_at_utc !== null
            ? max(0, (int) $call->started_at_utc->diffInSeconds($now))
            : 0;

        $call->update([
            'status' => 'ended',
            'ended_at_utc' => $now,
            'duration_seconds' => $duration,
        ]);

        return $call->fresh() ?? $call;
    }

    /**
     * PRD Section 17: Audio-to-video upgrade requires explicit mutual consent.
     */
    public function requestVideoUpgrade(User $actor, CallSession $call): CallSession
    {
        if (($call->caller_user_id !== $actor->id && $call->callee_user_id !== $actor->id) || $call->status !== 'active') {
            throw new AuthorizationException('Video upgrade is only allowed during an active call.');
        }

        $call->update(['video_upgrade_requested_by' => $actor->id]);

        return $call->fresh() ?? $call;
    }

    public function respondVideoUpgrade(User $responder, CallSession $call, bool $accept): CallSession
    {
        if (($call->caller_user_id !== $responder->id && $call->callee_user_id !== $responder->id) || $call->status !== 'active') {
            throw new AuthorizationException('Invalid call state for video upgrade response.');
        }

        if ($call->video_upgrade_requested_by === null || $call->video_upgrade_requested_by === $responder->id) {
            throw ValidationException::withMessages(['call' => ['The other participant must consent to a video upgrade.']]);
        }

        if ($accept) {
            $call->update([
                'call_type' => 'video',
                'video_upgrade_accepted_at_utc' => now()->utc(),
            ]);
        } else {
            $call->update(['video_upgrade_requested_by' => null]);
        }

        return $call->fresh() ?? $call;
    }
}
