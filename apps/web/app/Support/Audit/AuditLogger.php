<?php

namespace App\Support\Audit;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditLogger
{
    /** @var list<string> */
    private const SENSITIVE_PATTERNS = [
        'password',
        'secret',
        'token',
        'private_key',
        'certificate',
        'mfa_secret',
        'recovery_code',
        'webhook_secret',
        'credential',
        'authorization',
    ];

    /**
     * @param  array<string, mixed>|null  $beforeState
     * @param  array<string, mixed>|null  $afterState
     */
    public function record(
        ?User $actor,
        string $action,
        string $targetType,
        ?string $targetPublicId = null,
        ?string $reason = null,
        ?array $beforeState = null,
        ?array $afterState = null,
        ?Request $request = null,
    ): string {
        $req = $request ?? (app()->bound('request') ? request() : null);
        $publicId = (string) Str::ulid();

        $actorRole = 'system';
        if ($actor !== null) {
            $actorRole = $actor->is_staff_admin
                ? ($actor->is_owner_admin ? 'owner_admin' : 'staff_admin')
                : $actor->primary_role;
        }

        DB::table('audit_logs')->insert([
            'public_id' => $publicId,
            'actor_user_id' => $actor?->id,
            'actor_role' => $actorRole,
            'action' => $action,
            'target_type' => $targetType,
            'target_public_id' => $targetPublicId,
            'reason' => $reason,
            'before_state' => $beforeState !== null ? json_encode($this->redact($beforeState)) : null,
            'after_state' => $afterState !== null ? json_encode($this->redact($afterState)) : null,
            'ip_address' => $req?->ip(),
            'request_id' => $req?->attributes->get('request_id') ?? $req?->header('X-Request-Id'),
            'created_at' => now()->utc(),
        ]);

        return $publicId;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function redact(array $payload): array
    {
        $sanitized = [];
        foreach ($payload as $key => $value) {
            $keyString = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::SENSITIVE_PATTERNS as $pattern) {
                if (str_contains($keyString, $pattern)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->redact($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
