<?php

namespace App\Domains\Engagement\Jobs;

use App\Domains\Engagement\Services\PushTransportService;
use App\Domains\Identity\Models\UserDevice;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * PRD Section 20 (NOT-02): Queued FCM/APNs push notification dispatcher.
 * Strictly strips locked/private content from push previews, respects user preferences,
 * and prunes invalid/unregistered device tokens independently of auth sessions.
 */
class DispatchPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $category,
        public readonly string $title,
        public readonly string $body,
        public readonly bool $containsPrivateOrLockedContent = false,
        public readonly array $data = [],
    ) {}

    /**
     * Builds a PRD NOT-02 compliant privacy-safe push payload (never leaks locked text/media).
     *
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function buildSafePayload(): array
    {
        $safeBody = $this->containsPrivateOrLockedContent
            ? 'You have a new private update. Open the app to view.'
            : mb_substr(strip_tags($this->body), 0, 140);

        $safeData = array_filter(
            $this->data,
            static fn ($k): bool => ! in_array(strtolower((string) $k), ['password', 'token', 'secret', 'body', 'media_url', 'signed_url'], true),
            ARRAY_FILTER_USE_KEY
        );

        return [
            'title' => mb_substr(strip_tags($this->title), 0, 80),
            'body' => $safeBody,
            'data' => $safeData,
        ];
    }

    public function handle(?PushTransportService $transport = null): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null || ! $user->isOperational()) {
            return;
        }

        $prefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        if (in_array($this->category, ['messaging', 'live_call'], true) && array_key_exists('messages_push', $prefs) && ! $prefs['messages_push']) {
            return;
        }
        if ($this->category === 'social' && array_key_exists('social_push', $prefs) && ! $prefs['social_push']) {
            return;
        }

        $devices = UserDevice::query()
            ->where('user_id', $this->userId)
            ->whereNull('revoked_at')
            ->whereNotNull('push_token')
            ->get();

        if ($devices->isEmpty()) {
            return;
        }

        $transport ??= app(PushTransportService::class);
        $payload = $this->buildSafePayload();

        foreach ($devices as $device) {
            $token = trim((string) $device->push_token);
            $provider = $device->platform === 'ios' ? 'apns' : 'fcm';
            $result = $transport->send($provider, $token, $payload);

            if ($result['invalid_token']) {
                // Prune invalid token independently from identity session (PRD Section 06 & 20)
                $device->update(['push_token' => null]);
            }
        }
    }
}
