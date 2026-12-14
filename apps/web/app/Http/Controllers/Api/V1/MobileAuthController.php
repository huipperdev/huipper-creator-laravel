<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Identity\Models\UserDevice;
use App\Domains\Identity\Services\IdentityLifecycleService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class MobileAuthController extends Controller
{
    public function __construct(
        private readonly IdentityLifecycleService $identityService,
    ) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9_]+$/', function (string $attr, mixed $val, \Closure $fail): void {
                if (User::query()->where('username_normalized', strtolower(trim((string) $val)))->exists()) {
                    $fail('This username is already taken.');
                }
            }],
            'email' => ['required', 'string', 'email', 'max:190', function (string $attr, mixed $val, \Closure $fail): void {
                // Non-enumerating generic error message for duplicate signup email check
                if (User::query()->where('email_normalized', strtolower(trim((string) $val)))->exists()) {
                    $fail('Unable to complete signup with the provided details. Try signing in or recovering your password.');
                }
            }],
            'password' => ['required', 'string', 'min:1', 'confirmed'],
            'age_confirmed' => ['required', 'accepted'],
            'terms_accepted' => ['required', 'accepted'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
            'device_name' => ['sometimes', 'string', 'max:120'],
            'platform' => ['sometimes', 'string', 'in:android,ios,other'],
            'referral_code' => ['nullable', 'string', 'max:40'],
        ]);

        $result = $this->identityService->registerFan(
            input: $validated,
            request: $request,
            issueBearerToken: true,
        );

        return ApiResponse::success([
            'access_token' => $result['access_token'],
            'device_public_id' => $result['device']->public_id,
            'user' => $result['user']->toSessionPayload(),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string', 'max:24'],
            'device_name' => ['sometimes', 'string', 'max:120'],
            'platform' => ['sometimes', 'string', 'in:android,ios,other'],
        ]);

        $result = $this->identityService->authenticate(
            email: $validated['email'],
            password: $validated['password'],
            mfaCode: $validated['mfa_code'] ?? null,
            request: $request,
            issueBearerToken: true,
            disallowStaffOnMobile: true,
            deviceName: $validated['device_name'] ?? 'Mobile Device',
            platform: $validated['platform'] ?? 'android',
        );

        return ApiResponse::success([
            'access_token' => $result['access_token'],
            'device_public_id' => $result['device']->public_id,
            'user' => $result['user']->toSessionPayload(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($user->toSessionPayload());
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $allDevices = $request->boolean('all_devices', false);

        if ($allDevices) {
            $this->identityService->revokeAllUserSessions($user, $user, 'Mobile logout all devices');
        } else {
            $currentToken = $user->currentAccessToken();
            if ($currentToken !== null) {
                UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('personal_access_token_id', $currentToken->id)
                    ->update([
                        'revoked_at' => now()->utc(),
                        'push_token' => null,
                    ]);
                $currentToken->delete();
            }
        }

        return ApiResponse::success(['logged_out' => true]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->email_verified_at === null) {
            $user->sendEmailVerificationNotification();
        }

        return ApiResponse::success(['sent' => true]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $normalized = strtolower(trim($validated['email']));
        $user = User::query()->where('email_normalized', $normalized)->first();

        if ($user !== null && $user->isOperational()) {
            $plainToken = \Illuminate\Support\Str::random(64);
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $normalized],
                [
                    'token' => \Illuminate\Support\Facades\Hash::make($plainToken),
                    'created_at' => now()->utc(),
                ]
            );

            $resetUrl = url("/reset-password/{$plainToken}?email=".urlencode($user->email));
            app(\App\Domains\Engagement\Services\NotificationAndSupportService::class)->sendBrandedEmail(
                $user->email,
                'password_reset',
                [
                    'display_name' => $user->display_name,
                    'action_url' => $resetUrl,
                    'reset_token' => $plainToken,
                ]
            );
        }

        // PRD Section 06: Non-enumerating recovery response regardless of email existence
        return ApiResponse::success([
            'message' => 'If an eligible account matches that address, password recovery instructions have been queued.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'min:1', 'confirmed'],
        ]);

        $normalized = strtolower(trim($validated['email']));
        $record = \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $normalized)->first();
        $user = User::query()->where('email_normalized', $normalized)->first();

        $expired = $record === null
            || $record->created_at === null
            || \Carbon\Carbon::parse((string) $record->created_at)->addMinutes(60)->isPast();

        if ($expired || $user === null || ! \Illuminate\Support\Facades\Hash::check($validated['token'], (string) $record->token)) {
            return ApiResponse::error('INVALID_INPUT', 'This password reset token is invalid or has expired.', 422, retryable: false);
        }

        $user->update(['password' => $validated['password']]);
        \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $normalized)->delete();
        $this->identityService->revokeAllUserSessions($user, $user, 'Mobile password reset completed');

        return ApiResponse::success(['reset' => true]);
    }

    public function devices(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $devices = $user->devices()
            ->whereNull('revoked_at')
            ->orderByDesc('last_active_at')
            ->get()
            ->map(fn (UserDevice $d) => [
                'public_id' => $d->public_id,
                'device_name' => $d->device_name,
                'platform' => $d->platform,
                'last_active_at' => $d->last_active_at?->toIso8601String(),
                'is_current' => $currentTokenId !== null && $d->personal_access_token_id === $currentTokenId,
            ])
            ->values();

        return ApiResponse::success($devices);
    }

    public function registerPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'push_token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $device = $currentTokenId !== null
            ? UserDevice::query()->where('user_id', $user->id)->where('personal_access_token_id', $currentTokenId)->first()
            : $user->devices()->whereNull('revoked_at')->latest('id')->first();

        if ($device !== null) {
            $device->update([
                'push_token' => isset($validated['push_token']) && trim($validated['push_token']) !== ''
                    ? trim($validated['push_token'])
                    : null,
                'platform' => $validated['platform'] ?? $device->platform,
                'last_active_at' => now()->utc(),
            ]);
        }

        return ApiResponse::success(['registered' => $device !== null]);
    }

    public function revokeDevice(Request $request, string $devicePublicId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $device = UserDevice::query()->where('public_id', $devicePublicId)->firstOrFail();

        // PRD Section 02 & INT-07: Strict ownership check without leaking another user's private device details
        if ($device->user_id !== $user->id) {
            return ApiResponse::error('FORBIDDEN', 'You do not have permission to access this device.', 403);
        }

        if ($device->personal_access_token_id !== null) {
            $user->tokens()->where('id', $device->personal_access_token_id)->delete();
        }

        $device->update([
            'revoked_at' => now()->utc(),
            'push_token' => null,
        ]);

        return ApiResponse::success(['revoked' => true]);
    }

    public function requestDeletion(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $deletion = $this->identityService->requestAccountDeletion(
            user: $user,
            currentPassword: $validated['current_password'],
            reason: $validated['reason'] ?? null,
        );

        return ApiResponse::success([
            'deletion_request_id' => $deletion->public_id,
            'status' => $deletion->status,
            'scheduled_purge_at' => $deletion->scheduled_purge_at->toIso8601String(),
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['creatorProfile.avatarMedia', 'creatorProfile.coverMedia']);
        $cp = $user->creatorProfile;
        $mediaPipeline = app(\App\Domains\Content\Services\MediaPipelineService::class);

        return ApiResponse::success([
            'display_name' => $user->display_name,
            'theme_preference' => $user->theme_preference,
            'locale' => $user->locale,
            'presence_visible' => (bool) $user->presence_visible,
            'notification_preferences' => $user->notification_preferences ?? [],
            'pending_email' => $user->pending_email,
            'creator_profile' => $cp !== null ? [
                'public_id' => $cp->public_id,
                'headline' => $cp->headline,
                'bio' => $cp->bio,
                'profile_mode' => $cp->profile_mode,
                'message_policy' => $cp->message_policy,
                'paid_send_subscriber_exempt' => (bool) ($cp->paid_send_subscriber_exempt ?? true),
                'paid_message_send_price_minor' => $cp->paid_message_send_price_minor,
                'call_policy' => $cp->call_policy,
                'avatar_url' => $mediaPipeline->signedProfileAssetUrl($cp->avatarMedia, $user, $user->public_id),
                'cover_url' => $mediaPipeline->signedProfileAssetUrl($cp->coverMedia, $user, $user->public_id),
            ] : null,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'theme_preference' => ['sometimes', 'string', 'in:system,light,dark'],
            'locale' => ['sometimes', 'string', 'min:2', 'max:12'],
            'presence_visible' => ['sometimes', 'boolean'],
            'notification_preferences' => ['sometimes', 'array'],
            'notification_preferences.social_in_app' => ['sometimes', 'boolean'],
            'notification_preferences.social_email' => ['sometimes', 'boolean'],
            'notification_preferences.social_push' => ['sometimes', 'boolean'],
            'notification_preferences.messages_push' => ['sometimes', 'boolean'],
            'notification_preferences.commerce_email' => ['sometimes', 'boolean'],
            'notification_preferences.marketing_email' => ['sometimes', 'boolean'],
            'notification_preferences.messages' => ['sometimes', 'boolean'],
            'notification_preferences.live_and_calls' => ['sometimes', 'boolean'],
            'notification_preferences.commerce' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (isset($validated['notification_preferences'])) {
            $incoming = $validated['notification_preferences'];
            if (array_key_exists('messages', $incoming) && ! array_key_exists('messages_push', $incoming)) {
                $incoming['messages_push'] = (bool) $incoming['messages'];
            }
            if (array_key_exists('live_and_calls', $incoming) && ! array_key_exists('social_push', $incoming)) {
                $incoming['social_push'] = (bool) $incoming['live_and_calls'];
            }
            if (array_key_exists('commerce', $incoming) && ! array_key_exists('commerce_email', $incoming)) {
                $incoming['commerce_email'] = (bool) $incoming['commerce'];
            }
            unset($incoming['messages'], $incoming['live_and_calls'], $incoming['commerce']);

            $validated['notification_preferences'] = array_merge(
                is_array($user->notification_preferences) ? $user->notification_preferences : [],
                $incoming
            );
        }

        $user->update($validated);

        return ApiResponse::success([
            'display_name' => $user->display_name,
            'theme_preference' => $user->theme_preference,
            'locale' => $user->locale,
            'presence_visible' => (bool) $user->presence_visible,
            'notification_preferences' => $user->notification_preferences ?? [],
        ]);
    }

    public function exportPersonalData(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->identityService->buildPersonalDataExport($user));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:1', 'confirmed'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! \Illuminate\Support\Facades\Hash::check($validated['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $user->update(['password' => $validated['password']]);
        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))->delete();

        return ApiResponse::success(['updated' => true, 'message' => 'Password updated and other sessions revoked.']);
    }

    public function requestEmailChange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_email' => ['required', 'string', 'email', 'max:190'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! \Illuminate\Support\Facades\Hash::check($validated['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $normalized = strtolower(trim($validated['new_email']));
        if (User::query()->where('email_normalized', $normalized)->where('id', '!=', $user->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'new_email' => ['That email address is already in use.'],
            ]);
        }

        $plainToken = \Illuminate\Support\Str::random(64);
        $user->update([
            'pending_email' => trim($validated['new_email']),
            'pending_email_token_hash' => \Illuminate\Support\Facades\Hash::make($plainToken),
            'pending_email_expires_at' => now()->utc()->addHours(24),
        ]);

        $confirmUrl = url("/settings/email/confirm/{$plainToken}");
        $engagement = app(\App\Domains\Engagement\Services\NotificationAndSupportService::class);
        $engagement->sendBrandedEmail($validated['new_email'], 'email_change_notice', [
            'display_name' => $user->display_name,
            'message_body' => 'Please confirm your new email address (expires in 24 hours).',
            'action_url' => $confirmUrl,
            'action_label' => 'Confirm Email',
        ]);
        $engagement->sendBrandedEmail($user->email, 'email_change_notice', [
            'display_name' => $user->display_name,
            'message_body' => "A request was made to change your email to {$validated['new_email']}.",
            'action_url' => url('/settings'),
            'action_label' => 'Review Account Security',
        ]);

        return ApiResponse::success(['pending_email' => $user->pending_email]);
    }

    public function safetyLists(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $blocked = \Illuminate\Support\Facades\DB::table('user_blocks')
            ->join('users', 'users.id', '=', 'user_blocks.blocked_user_id')
            ->where('user_blocks.blocker_user_id', $user->id)
            ->orderByDesc('user_blocks.id')
            ->get(['users.public_id', 'users.username', 'users.display_name'])
            ->all();

        $muted = \Illuminate\Support\Facades\DB::table('user_mutes')
            ->join('users', 'users.id', '=', 'user_mutes.muted_user_id')
            ->where('user_mutes.muter_user_id', $user->id)
            ->orderByDesc('user_mutes.id')
            ->get(['users.public_id', 'users.username', 'users.display_name'])
            ->all();

        return ApiResponse::success([
            'blocked_users' => $blocked,
            'muted_users' => $muted,
        ]);
    }
}
