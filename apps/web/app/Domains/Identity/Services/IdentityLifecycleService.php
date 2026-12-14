<?php

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\AccountDeletionRequest;
use App\Domains\Identity\Models\StaffPermission;
use App\Domains\Identity\Models\UserConsent;
use App\Domains\Identity\Models\UserDevice;
use App\Domains\Identity\Models\UserRestriction;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Outbox\OutboxRecorder;
use App\Support\Security\TotpAuthenticator;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final readonly class IdentityLifecycleService
{
    public const TERMS_VERSION = '2026.12.1';
    public const PRIVACY_VERSION = '2026.12.1';

    public function __construct(
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
        private TotpAuthenticator $totpAuthenticator,
    ) {}

    /**
     * PRD AUTH-01..03: Registers a default Fan account, records versioned consents, and optionally issues a mobile device token.
     *
     * @param  array<string, mixed>  $input
     * @return array{user: User, access_token: ?string, device: UserDevice}
     */
    public function registerFan(array $input, Request $request, bool $issueBearerToken): array
    {
        return DB::transaction(function () use ($input, $request, $issueBearerToken): array {
            $username = trim((string) $input['username']);
            $email = trim((string) $input['email']);

            $user = User::query()->create([
                'display_name' => trim((string) $input['display_name']),
                'username' => $username,
                'username_normalized' => strtolower($username),
                'email' => $email,
                'email_normalized' => strtolower($email),
                'password' => (string) $input['password'],
                'primary_role' => 'fan',
                'account_state' => 'unverified',
                'creator_review_state' => 'not_applied',
                'locale' => (string) ($input['locale'] ?? 'en'),
                'notification_preferences' => [
                    'social_in_app' => true,
                    'social_email' => true,
                    'social_push' => true,
                    'messages_push' => true,
                    'marketing_email' => (bool) ($input['marketing_opt_in'] ?? false),
                ],
            ]);

            $ipHash = $request->ip() ? hash('sha256', $request->ip().config('app.key')) : null;
            $ua = substr((string) $request->userAgent(), 0, 500);
            $now = now()->utc();

            foreach ([
                ['type' => 'age_18_declaration', 'version' => '18+', 'accepted' => true],
                ['type' => 'terms', 'version' => self::TERMS_VERSION, 'accepted' => true],
                ['type' => 'privacy', 'version' => self::PRIVACY_VERSION, 'accepted' => true],
                ['type' => 'marketing', 'version' => self::PRIVACY_VERSION, 'accepted' => (bool) ($input['marketing_opt_in'] ?? false)],
            ] as $consent) {
                UserConsent::query()->create([
                    'user_id' => $user->id,
                    'consent_type' => $consent['type'],
                    'policy_version' => $consent['version'],
                    'accepted' => $consent['accepted'],
                    'ip_hash' => $ipHash,
                    'user_agent' => $ua,
                    'recorded_at' => $now,
                ]);
            }

            $accessToken = null;
            $tokenId = null;
            if ($issueBearerToken) {
                $newToken = $user->createToken(
                    name: (string) ($input['device_name'] ?? 'Mobile Client'),
                    abilities: ['client:fan_creator'],
                    expiresAt: now()->utc()->addDays(30),
                );
                $accessToken = $newToken->plainTextToken;
                $tokenId = $newToken->accessToken->id;
            }

            $device = UserDevice::query()->create([
                'user_id' => $user->id,
                'device_name' => (string) ($input['device_name'] ?? 'Web Browser'),
                'platform' => $this->normalizePlatform((string) ($input['platform'] ?? 'web')),
                'personal_access_token_id' => $tokenId,
                'ip_address' => $request->ip(),
                'user_agent' => $ua,
                'last_active_at' => $now,
            ]);

            $this->auditLogger->record(
                actor: $user,
                action: 'auth.registered',
                targetType: 'user',
                targetPublicId: $user->public_id,
                reason: 'Self-service fan registration',
                beforeState: null,
                afterState: ['primary_role' => 'fan', 'account_state' => 'unverified'],
                request: $request,
            );

            $this->outboxRecorder->record(
                eventType: 'UserRegistered',
                aggregateType: 'user',
                aggregatePublicId: $user->public_id,
                payload: [
                    'user_public_id' => $user->public_id,
                    'referral_code' => $input['referral_code'] ?? null,
                ],
                actorPublicId: $user->public_id,
            );

            return [
                'user' => $user,
                'access_token' => $accessToken,
                'device' => $device,
            ];
        });
    }

    /**
     * PRD AUTH-01, AUTH-03, AUTH-04: Non-enumerating login with suspension check, MFA enforcement, and device tracking.
     *
     * @return array{user: User, access_token: ?string, device: UserDevice}
     */
    public function authenticate(
        string $email,
        string $password,
        ?string $mfaCode,
        Request $request,
        bool $issueBearerToken,
        bool $disallowStaffOnMobile = false,
        ?string $deviceName = null,
        ?string $platform = null,
    ): array {
        $normalizedEmail = strtolower(trim($email));
        $lockKey = 'auth_login:'.sha1($normalizedEmail.'|'.($request->ip() ?? 'unknown'));
        $maxAttempts = max(1, (int) config('security.login_max_attempts', 5));
        $lockoutSeconds = max(60, (int) config('security.login_lockout_seconds', 900));

        if (RateLimiter::tooManyAttempts($lockKey, $maxAttempts)) {
            $retryAfter = RateLimiter::availableIn($lockKey);
            throw ValidationException::withMessages([
                'email' => ["Too many failed login attempts. Try again in {$retryAfter} seconds."],
            ])->status(429);
        }

        $user = User::query()->where('email_normalized', $normalizedEmail)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($lockKey, $lockoutSeconds);
            $attempts = RateLimiter::attempts($lockKey);
            if ($user !== null) {
                $this->auditLogger->record(
                    actor: $user,
                    action: $attempts >= $maxAttempts ? 'auth.lockout_triggered' : 'auth.login_failed',
                    targetType: 'user',
                    targetPublicId: $user->public_id,
                    reason: $attempts >= $maxAttempts
                        ? "Account login locked out after {$attempts} failed attempts"
                        : "Failed password attempt ({$attempts}/{$maxAttempts})",
                    afterState: ['ip' => $request->ip(), 'attempts' => $attempts],
                );
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        RateLimiter::clear($lockKey);

        if (in_array($user->account_state, ['suspended', 'deletion_requested', 'deleted'], true)) {
            throw ValidationException::withMessages([
                'email' => ['This account is currently unavailable or suspended. Contact support for assistance.'],
            ]);
        }

        // PRD Section 01 & 02: Admin access restricted to web; admin permissions isolated from app client credentials
        if ($disallowStaffOnMobile && $user->is_staff_admin) {
            throw new AuthorizationException('Administrator accounts are restricted to the web console.');
        }

        if ($user->mfa_enabled) {
            if ($mfaCode === null || trim($mfaCode) === '') {
                throw ValidationException::withMessages([
                    'mfa_code' => ['Authenticator code or recovery code is required for this account.'],
                ]);
            }
            if (! $this->verifyMfaOrRecoveryCode($user, $mfaCode)) {
                throw ValidationException::withMessages([
                    'mfa_code' => ['Invalid authenticator or recovery code.'],
                ]);
            }
        }

        $accessToken = null;
        $tokenId = null;
        if ($issueBearerToken) {
            $newToken = $user->createToken(
                name: $deviceName ?? 'Mobile Device',
                abilities: ['client:fan_creator'],
                expiresAt: now()->utc()->addDays(30),
            );
            $accessToken = $newToken->plainTextToken;
            $tokenId = $newToken->accessToken->id;
        }

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_name' => $deviceName ?? 'Web Session',
            'platform' => $this->normalizePlatform($platform ?? ($issueBearerToken ? 'android' : 'web')),
            'personal_access_token_id' => $tokenId,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'last_active_at' => now()->utc(),
        ]);

        return [
            'user' => $user,
            'access_token' => $accessToken,
            'device' => $device,
        ];
    }

    public function verifyEmail(User $user): User
    {
        if ($user->email_verified_at === null) {
            $nextState = $user->account_state === 'unverified' ? 'active' : $user->account_state;
            $user->update([
                'email_verified_at' => now()->utc(),
                'account_state' => $nextState,
            ]);

            $this->auditLogger->record(
                actor: $user,
                action: 'auth.email_verified',
                targetType: 'user',
                targetPublicId: $user->public_id,
                reason: 'Verified email ownership',
                beforeState: ['account_state' => 'unverified'],
                afterState: ['account_state' => $nextState],
            );
        }

        return $user;
    }

    /**
     * @return array{secret: string, provisioning_uri: string, recovery_codes: list<string>}
     */
    public function beginMfaEnrollment(User $user, string $appName): array
    {
        $secret = $this->totpAuthenticator->generateSecret();
        $recoveryCodes = $this->totpAuthenticator->generateRecoveryCodes();

        $user->update([
            'mfa_secret_encrypted' => $secret,
            'mfa_recovery_codes_encrypted' => $recoveryCodes,
        ]);

        return [
            'secret' => $secret,
            'provisioning_uri' => $this->totpAuthenticator->provisioningUri($appName, $user->email, $secret),
            'recovery_codes' => $recoveryCodes,
        ];
    }

    public function confirmMfaEnrollment(User $user, string $code): User
    {
        $secret = (string) $user->mfa_secret_encrypted;
        if ($secret === '' || ! $this->totpAuthenticator->verifyCode($secret, $code)) {
            throw ValidationException::withMessages([
                'code' => ['Invalid 6-digit authenticator code.'],
            ]);
        }

        $user->update([
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now()->utc(),
            'step_up_verified_until' => now()->utc()->addMinutes(15),
        ]);

        $this->auditLogger->record(
            actor: $user,
            action: 'auth.mfa_enabled',
            targetType: 'user',
            targetPublicId: $user->public_id,
            reason: 'Confirmed TOTP authenticator MFA',
            beforeState: ['mfa_enabled' => false],
            afterState: ['mfa_enabled' => true],
        );

        return $user;
    }

    public function verifyStepUp(User $user, string $password, ?string $mfaCode = null): User
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Current password could not be verified.'],
            ]);
        }

        if ($user->mfa_enabled) {
            if ($mfaCode === null || ! $this->verifyMfaOrRecoveryCode($user, $mfaCode)) {
                throw ValidationException::withMessages([
                    'mfa_code' => ['Valid MFA code is required for step-up authentication.'],
                ]);
            }
        }

        $user->update([
            'step_up_verified_until' => now()->utc()->addMinutes(15),
        ]);

        $this->auditLogger->record(
            actor: $user,
            action: 'auth.step_up_verified',
            targetType: 'user',
            targetPublicId: $user->public_id,
            reason: 'Step-up reauthentication completed',
        );

        return $user;
    }

    public function revokeAllUserSessions(User $target, ?User $actor = null, string $reason = 'Revoked all active sessions'): void
    {
        DB::transaction(function () use ($target, $actor, $reason): void {
            $target->tokens()->delete();
            DB::table('sessions')->where('user_id', $target->id)->delete();
            UserDevice::query()
                ->where('user_id', $target->id)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now()->utc(),
                    'push_token' => null,
                ]);

            $this->auditLogger->record(
                actor: $actor ?? $target,
                action: 'auth.sessions_revoked_all',
                targetType: 'user',
                targetPublicId: $target->public_id,
                reason: $reason,
            );
        });
    }

    public function requestAccountDeletion(User $user, string $currentPassword, ?string $reason = null): AccountDeletionRequest
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        if ($user->is_owner_admin && User::query()->where('is_owner_admin', true)->where('account_state', 'active')->count() <= 1) {
            throw ValidationException::withMessages([
                'current_password' => ['Cannot delete the last active owner-level administrator.'],
            ]);
        }

        return DB::transaction(function () use ($user, $reason): AccountDeletionRequest {
            $beforeState = ['account_state' => $user->account_state];

            $user->update([
                'account_state' => 'deletion_requested',
                'deletion_requested_at' => now()->utc(),
            ]);

            $requestRecord = AccountDeletionRequest::query()->create([
                'user_id' => $user->id,
                'status' => 'scheduled',
                'reason' => $reason,
                'obligations_snapshot' => [
                    'note' => 'Financial ledger records and external store subscriptions remain governed by retention and provider cancellation policies.',
                ],
                'scheduled_purge_at' => now()->utc()->addDays(30),
            ]);

            $this->revokeAllUserSessions($user, $user, 'Account deletion requested');

            $this->auditLogger->record(
                actor: $user,
                action: 'account.deletion_requested',
                targetType: 'user',
                targetPublicId: $user->public_id,
                reason: $reason ?? 'User requested account deletion',
                beforeState: $beforeState,
                afterState: ['account_state' => 'deletion_requested', 'scheduled_purge_at' => $requestRecord->scheduled_purge_at->toIso8601String()],
            );

            return $requestRecord;
        });
    }

    /**
     * PRD Section 29: Self-service personal data access/export (strictly scoped to the actor; zero secrets).
     *
     * @return array<string, mixed>
     */
    public function buildPersonalDataExport(User $user): array
    {
        $this->auditLogger->record(
            actor: $user,
            action: 'account.personal_data_exported',
            targetType: 'user',
            targetPublicId: $user->public_id,
            reason: 'User downloaded personal data export',
        );

        return [
            'exported_at_utc' => now()->utc()->toIso8601String(),
            'account' => [
                'public_id' => $user->public_id,
                'display_name' => $user->display_name,
                'username' => $user->username,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->utc()->toIso8601String(),
                'primary_role' => $user->primary_role,
                'account_state' => $user->account_state,
                'locale' => $user->locale,
                'theme_preference' => $user->theme_preference,
                'presence_visible' => (bool) $user->presence_visible,
                'notification_preferences' => $user->notification_preferences ?? [],
                'created_at_utc' => $user->created_at?->utc()->toIso8601String(),
            ],
            'consents' => $user->consents()
                ->orderBy('id')
                ->get(['consent_type', 'policy_version', 'accepted', 'recorded_at'])
                ->toArray(),
            'devices' => $user->devices()
                ->orderByDesc('last_active_at')
                ->get(['public_id', 'device_name', 'platform', 'last_active_at', 'revoked_at'])
                ->toArray(),
            'orders_as_buyer' => DB::table('orders')
                ->where('buyer_user_id', $user->id)
                ->orderByDesc('id')
                ->limit(200)
                ->get(['public_id', 'product_type', 'channel', 'provider', 'currency', 'gross_amount_minor', 'status', 'paid_at_utc'])
                ->toArray(),
            'subscriptions' => DB::table('subscriptions')
                ->where('fan_user_id', $user->id)
                ->orderByDesc('id')
                ->limit(100)
                ->get(['public_id', 'provider', 'status', 'paid_through_at_utc', 'cancel_at_period_end'])
                ->toArray(),
            'posts_authored' => DB::table('posts')
                ->where('creator_user_id', $user->id)
                ->orderByDesc('id')
                ->limit(200)
                ->get(['public_id', 'access_mode', 'state', 'caption', 'published_at_utc'])
                ->toArray(),
        ];
    }

    public function adminImposeRestriction(
        User $admin,
        User $target,
        string $scope,
        string $reason,
        ?CarbonInterface $expiresAt = null,
    ): UserRestriction {
        if (! $admin->hasStaffCapability('users')) {
            throw new AuthorizationException('Staff users capability is required.');
        }

        return DB::transaction(function () use ($admin, $target, $scope, $reason, $expiresAt): UserRestriction {
            $restriction = UserRestriction::query()->create([
                'user_id' => $target->id,
                'scope' => $scope,
                'reason' => trim($reason),
                'imposed_by_user_id' => $admin->id,
                'expires_at' => $expiresAt,
            ]);

            if ($target->account_state === 'active') {
                $target->update(['account_state' => 'restricted']);
            }

            $this->auditLogger->record(
                actor: $admin,
                action: 'admin.user_restricted',
                targetType: 'user',
                targetPublicId: $target->public_id,
                reason: $reason,
                beforeState: null,
                afterState: ['scope' => $scope, 'expires_at' => $expiresAt?->toIso8601String()],
            );

            return $restriction;
        });
    }

    public function adminSuspendUser(User $admin, User $target, string $reason): User
    {
        if (! $admin->hasStaffCapability('users')) {
            throw new AuthorizationException('Staff users capability is required.');
        }

        if ($target->is_owner_admin && User::query()->where('is_owner_admin', true)->where('account_state', 'active')->count() <= 1) {
            throw ValidationException::withMessages([
                'reason' => ['Cannot suspend the last owner-level administrator.'],
            ]);
        }

        return DB::transaction(function () use ($admin, $target, $reason): User {
            $before = ['account_state' => $target->account_state];

            $target->update([
                'account_state' => 'suspended',
                'suspended_at' => now()->utc(),
                'suspension_reason' => trim($reason),
            ]);

            $this->revokeAllUserSessions($target, $admin, 'Suspended by administrator: '.$reason);

            $this->auditLogger->record(
                actor: $admin,
                action: 'admin.user_suspended',
                targetType: 'user',
                targetPublicId: $target->public_id,
                reason: $reason,
                beforeState: $before,
                afterState: ['account_state' => 'suspended'],
            );

            $this->outboxRecorder->record(
                eventType: 'UserSuspended',
                aggregateType: 'user',
                aggregatePublicId: $target->public_id,
                payload: ['user_public_id' => $target->public_id, 'reason' => $reason],
                actorPublicId: $admin->public_id,
            );

            return $target;
        });
    }

    public function adminReactivateUser(User $admin, User $target, string $reason): User
    {
        if (! $admin->hasStaffCapability('users')) {
            throw new AuthorizationException('Staff users capability is required.');
        }

        return DB::transaction(function () use ($admin, $target, $reason): User {
            $before = ['account_state' => $target->account_state];
            $nextState = $target->email_verified_at !== null ? 'active' : 'unverified';

            $target->update([
                'account_state' => $nextState,
                'suspended_at' => null,
                'suspension_reason' => null,
            ]);

            UserRestriction::query()
                ->where('user_id', $target->id)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now()->utc(),
                    'revoked_by_user_id' => $admin->id,
                    'revoke_reason' => $reason,
                ]);

            $this->auditLogger->record(
                actor: $admin,
                action: 'admin.user_reactivated',
                targetType: 'user',
                targetPublicId: $target->public_id,
                reason: $reason,
                beforeState: $before,
                afterState: ['account_state' => $nextState],
            );

            return $target;
        });
    }

    /**
     * @param  list<string>  $capabilities
     */
    public function adminSyncStaffPermissions(User $actor, User $staffTarget, array $capabilities, string $reason): void
    {
        if (! $actor->is_owner_admin || ! $actor->isOperational()) {
            throw new AuthorizationException('Only an active owner-level administrator may modify staff permissions.');
        }

        if (! $actor->hasValidStepUp()) {
            throw new AuthorizationException('Step-up authentication is required before modifying staff permissions.');
        }

        $allowed = ['users', 'moderation', 'finance', 'settings', 'integrations', 'audit_read'];
        $filtered = array_values(array_intersect($allowed, array_unique($capabilities)));

        DB::transaction(function () use ($actor, $staffTarget, $filtered, $reason): void {
            $before = $staffTarget->staffPermissions()->pluck('capability')->values()->all();

            $staffTarget->forceFill(['is_staff_admin' => count($filtered) > 0 || $staffTarget->is_owner_admin])->save();
            $staffTarget->staffPermissions()->delete();

            foreach ($filtered as $cap) {
                StaffPermission::query()->create([
                    'user_id' => $staffTarget->id,
                    'capability' => $cap,
                    'granted_by_user_id' => $actor->id,
                    'reason' => $reason,
                    'created_at' => now()->utc(),
                ]);
            }

            $this->auditLogger->record(
                actor: $actor,
                action: 'admin.staff_permissions_synced',
                targetType: 'user',
                targetPublicId: $staffTarget->public_id,
                reason: $reason,
                beforeState: ['capabilities' => $before],
                afterState: ['capabilities' => $filtered],
            );
        });
    }

    private function verifyMfaOrRecoveryCode(User $user, string $submittedCode): bool
    {
        $secret = (string) $user->mfa_secret_encrypted;
        if ($secret !== '' && $this->totpAuthenticator->verifyCode($secret, $submittedCode)) {
            return true;
        }

        $recoveryCodes = (array) ($user->mfa_recovery_codes_encrypted ?? []);
        $normalized = strtoupper(trim($submittedCode));
        $index = array_search($normalized, $recoveryCodes, true);
        if ($index !== false) {
            unset($recoveryCodes[$index]);
            $user->update([
                'mfa_recovery_codes_encrypted' => array_values($recoveryCodes),
            ]);

            $this->auditLogger->record(
                actor: $user,
                action: 'auth.mfa_recovery_code_used',
                targetType: 'user',
                targetPublicId: $user->public_id,
                reason: 'One-time MFA recovery code consumed',
            );

            return true;
        }

        return false;
    }

    private function normalizePlatform(string $platform): string
    {
        $lower = strtolower(trim($platform));

        return in_array($lower, ['web', 'android', 'ios', 'other'], true) ? $lower : 'other';
    }
}
