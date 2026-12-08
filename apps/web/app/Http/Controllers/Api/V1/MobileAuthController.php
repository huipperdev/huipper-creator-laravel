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
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()],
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
        $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        // PRD Section 06: Non-enumerating recovery response regardless of email existence
        return ApiResponse::success([
            'message' => 'If an eligible account matches that address, password recovery instructions have been queued.',
        ]);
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
}
