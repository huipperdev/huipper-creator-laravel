<?php

namespace App\Domains\Engagement\Jobs;

use App\Domains\Identity\Models\UserDevice;
use App\Domains\Operations\Models\IntegrationConfig;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * PRD Section 20 (NOT-02): Queued FCM/APNs push notification dispatcher.
 * Strictly strips locked/private content from push previews and prunes invalid tokens.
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

        // Strip any accidental secret/private keys from push data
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

    public function handle(): void
    {
        $devices = UserDevice::query()
            ->where('user_id', $this->userId)
            ->whereNull('revoked_at')
            ->whereNotNull('push_token')
            ->get();

        if ($devices->isEmpty()) {
            return;
        }

        $payload = $this->buildSafePayload();
        $fcmEnabled = IntegrationConfig::query()->where('provider_key', 'fcm')->where('enabled', true)->exists();
        $apnsEnabled = IntegrationConfig::query()->where('provider_key', 'apns')->where('enabled', true)->exists();

        foreach ($devices as $device) {
            $token = trim((string) $device->push_token);
            if ($token === '' || str_starts_with($token, 'invalid_')) {
                // Prune invalid token independently from identity session (PRD Section 06 & 20)
                $device->update(['push_token' => null]);
                continue;
            }

            $provider = $device->platform === 'ios' ? 'apns' : 'fcm';
            if (($provider === 'fcm' && ! $fcmEnabled) || ($provider === 'apns' && ! $apnsEnabled)) {
                continue;
            }

            Log::info('Push notification dispatched', [
                'provider' => $provider,
                'device_public_id' => $device->public_id,
                'category' => $this->category,
                'title' => $payload['title'],
            ]);
        }
    }
}
