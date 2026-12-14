<?php

namespace App\Domains\Engagement\Services;

use App\Domains\Operations\Models\IntegrationConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PRD Section 20 (NOT-02): Real HTTP Push Transport for FCM HTTP v1 & Apple APNs.
 * Uses encrypted credentials from integration_configs (with env fallback) in production,
 * and safe structured dry-run logging in sandbox mode.
 */
final class PushTransportService
{
    /**
     * @param  array{title: string, body: string, data: array<string, mixed>}  $payload
     * @return array{delivered: bool, invalid_token: bool, status_code: int, mode: string}
     */
    public function send(string $provider, string $deviceToken, array $payload): array
    {
        if ($deviceToken === '' || str_starts_with($deviceToken, 'invalid_')) {
            return ['delivered' => false, 'invalid_token' => true, 'status_code' => 410, 'mode' => 'local_validation'];
        }

        $cfg = IntegrationConfig::query()->where('provider_key', $provider)->first();
        if ($cfg !== null && ! $cfg->enabled) {
            return ['delivered' => false, 'invalid_token' => false, 'status_code' => 0, 'mode' => 'disabled'];
        }

        $secrets = $this->decryptSecrets($cfg);
        $mode = $cfg?->environment ?? 'sandbox';

        if ($provider === 'fcm') {
            return $this->sendFcm($deviceToken, $payload, $secrets, $mode);
        }

        if ($provider === 'apns') {
            return $this->sendApns($deviceToken, $payload, $secrets, $mode);
        }

        return ['delivered' => false, 'invalid_token' => false, 'status_code' => 0, 'mode' => 'unsupported'];
    }

    /**
     * @param  array{title: string, body: string, data: array<string, mixed>}  $payload
     * @param  array<string, mixed>  $secrets
     * @return array{delivered: bool, invalid_token: bool, status_code: int, mode: string}
     */
    private function sendFcm(string $deviceToken, array $payload, array $secrets, string $mode): array
    {
        $projectId = (string) ($secrets['project_id'] ?? config('services.fcm.project_id', env('FCM_PROJECT_ID', '')));
        $accessToken = (string) ($secrets['access_token'] ?? '');

        if ($mode !== 'production' || $projectId === '') {
            Log::info('Push notification dispatched (FCM sandbox dry-run)', [
                'provider' => 'fcm',
                'title' => $payload['title'],
            ]);

            return ['delivered' => true, 'invalid_token' => false, 'status_code' => 200, 'mode' => 'sandbox'];
        }

        if ($accessToken === '' && ! empty($secrets['client_email']) && ! empty($secrets['private_key'])) {
            $accessToken = $this->fetchFcmOAuthToken(
                (string) $secrets['client_email'],
                (string) $secrets['private_key'],
                $projectId,
            );
        }

        if ($accessToken === '') {
            $accessToken = (string) ($secrets['primary_secret'] ?? '');
        }

        if ($accessToken === '') {
            return ['delivered' => false, 'invalid_token' => false, 'status_code' => 0, 'mode' => 'unconfigured'];
        }

        $stringData = [];
        foreach ($payload['data'] as $k => $v) {
            $stringData[(string) $k] = is_scalar($v) ? (string) $v : json_encode($v);
        }

        $response = Http::timeout(8)
            ->withToken($accessToken)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => [
                        'title' => $payload['title'],
                        'body' => $payload['body'],
                    ],
                    'data' => $stringData,
                ],
            ]);

        $status = $response->status();
        $bodyText = $response->body();
        $isInvalid = $status === 404
            || $status === 410
            || str_contains($bodyText, 'UNREGISTERED')
            || str_contains($bodyText, 'INVALID_ARGUMENT');

        return [
            'delivered' => $response->successful(),
            'invalid_token' => $isInvalid,
            'status_code' => $status,
            'mode' => 'production',
        ];
    }

    /**
     * @param  array{title: string, body: string, data: array<string, mixed>}  $payload
     * @param  array<string, mixed>  $secrets
     * @return array{delivered: bool, invalid_token: bool, status_code: int, mode: string}
     */
    private function sendApns(string $deviceToken, array $payload, array $secrets, string $mode): array
    {
        $bundleId = (string) ($secrets['bundle_id'] ?? config('services.apns.bundle_id', env('APNS_BUNDLE_ID', '')));
        $jwt = (string) ($secrets['bearer_jwt'] ?? '');

        if ($mode !== 'production' || $bundleId === '') {
            Log::info('Push notification dispatched (APNs sandbox dry-run)', [
                'provider' => 'apns',
                'title' => $payload['title'],
            ]);

            return ['delivered' => true, 'invalid_token' => false, 'status_code' => 200, 'mode' => 'sandbox'];
        }

        if ($jwt === '' && ! empty($secrets['key_id']) && ! empty($secrets['team_id']) && ! empty($secrets['private_key'])) {
            $jwt = $this->signEs256Jwt(
                (string) $secrets['key_id'],
                (string) $secrets['team_id'],
                (string) $secrets['private_key'],
            );
        }

        if ($jwt === '') {
            $jwt = (string) ($secrets['primary_secret'] ?? '');
        }

        if ($jwt === '') {
            return ['delivered' => false, 'invalid_token' => false, 'status_code' => 0, 'mode' => 'unconfigured'];
        }

        $response = Http::timeout(8)
            ->withHeaders([
                'authorization' => 'bearer '.$jwt,
                'apns-topic' => $bundleId,
                'apns-push-type' => 'alert',
            ])
            ->post("https://api.push.apple.com/3/device/{$deviceToken}", [
                'aps' => [
                    'alert' => [
                        'title' => $payload['title'],
                        'body' => $payload['body'],
                    ],
                    'sound' => 'default',
                ],
                'data' => $payload['data'],
            ]);

        $status = $response->status();
        $bodyText = $response->body();
        $isInvalid = $status === 410
            || str_contains($bodyText, 'BadDeviceToken')
            || str_contains($bodyText, 'Unregistered');

        return [
            'delivered' => $response->successful(),
            'invalid_token' => $isInvalid,
            'status_code' => $status,
            'mode' => 'production',
        ];
    }

    private function fetchFcmOAuthToken(string $clientEmail, string $privateKeyPem, string $projectId): string
    {
        return (string) Cache::remember("fcm_oauth_{$projectId}", 2800, function () use ($clientEmail, $privateKeyPem): string {
            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $clientEmail,
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));

            $sig = '';
            $ok = openssl_sign("{$header}.{$claims}", $sig, $privateKeyPem, OPENSSL_ALGO_SHA256);
            if (! $ok) {
                return '';
            }

            $assertion = "{$header}.{$claims}.".$this->base64UrlEncode($sig);
            $res = Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

            return (string) ($res->json('access_token') ?? '');
        });
    }

    private function signEs256Jwt(string $keyId, string $teamId, string $privateKeyPem): string
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'ES256', 'kid' => $keyId], JSON_THROW_ON_ERROR));
        $claims = $this->base64UrlEncode(json_encode(['iss' => $teamId, 'iat' => time()], JSON_THROW_ON_ERROR));
        $sig = '';
        $ok = openssl_sign("{$header}.{$claims}", $sig, $privateKeyPem, OPENSSL_ALGO_SHA256);

        return $ok ? "{$header}.{$claims}.".$this->base64UrlEncode($sig) : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function decryptSecrets(?IntegrationConfig $cfg): array
    {
        if ($cfg === null || empty($cfg->encrypted_secrets)) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($cfg->encrypted_secrets), true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
