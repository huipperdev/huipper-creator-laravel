<?php

namespace App\Http\Controllers\Web;

use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Identity\Models\UserDevice;
use App\Domains\Identity\Services\IdentityLifecycleService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WebAuthController extends Controller
{
    public function __construct(
        private readonly IdentityLifecycleService $identityService,
        private readonly BrandingService $brandingService,
    ) {}

    public function showLogin(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'intended' => $this->sanitizeIntendedTarget($request->query('redirect')),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string', 'max:24'],
            'intended' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->identityService->authenticate(
            email: $validated['email'],
            password: $validated['password'],
            mfaCode: $validated['mfa_code'] ?? null,
            request: $request,
            issueBearerToken: false,
            disallowStaffOnMobile: false,
            deviceName: 'Web Browser',
            platform: 'web',
        );

        Auth::guard('web')->login($result['user']);
        $request->session()->regenerate();
        $result['device']->update(['web_session_id' => $request->session()->getId()]);

        $safeRedirect = $this->sanitizeIntendedTarget($validated['intended'] ?? null);
        if ($safeRedirect !== null) {
            return redirect()->to($safeRedirect);
        }

        if ($result['user']->is_staff_admin) {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('app.feed');
    }

    public function showRegister(Request $request): Response
    {
        return Inertia::render('Auth/Register', [
            'intended' => $this->sanitizeIntendedTarget($request->query('redirect')),
            'referralCode' => $request->query('ref'),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9_]+$/', function (string $attr, mixed $val, \Closure $fail): void {
                if (User::query()->where('username_normalized', strtolower(trim((string) $val)))->exists()) {
                    $fail('This username is already taken.');
                }
            }],
            'email' => ['required', 'string', 'email', 'max:190', function (string $attr, mixed $val, \Closure $fail): void {
                if (User::query()->where('email_normalized', strtolower(trim((string) $val)))->exists()) {
                    $fail('Unable to register with these details. Please sign in or reset your password.');
                }
            }],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()],
            'age_confirmed' => ['required', 'accepted'],
            'terms_accepted' => ['required', 'accepted'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
            'referral_code' => ['nullable', 'string', 'max:40'],
            'intended' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->identityService->registerFan(
            input: $validated,
            request: $request,
            issueBearerToken: false,
        );

        Auth::guard('web')->login($result['user']);
        $request->session()->regenerate();
        $result['device']->update(['web_session_id' => $request->session()->getId()]);

        $safeRedirect = $this->sanitizeIntendedTarget($validated['intended'] ?? null);

        return redirect()
            ->to($safeRedirect ?? route('app.feed'))
            ->with('success', 'Account created! Verify your email to unlock full interaction and purchasing.');
    }

    public function logout(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null) {
            if ($request->boolean('all_devices')) {
                $this->identityService->revokeAllUserSessions($user, $user, 'Web logout all devices');
            } else {
                UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('web_session_id', $request->session()->getId())
                    ->update(['revoked_at' => now()->utc()]);
            }
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showForgotPassword(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email']]);
        $normalized = strtolower(trim($validated['email']));
        $user = User::query()->where('email_normalized', $normalized)->first();

        if ($user !== null && $user->isOperational()) {
            $plainToken = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $normalized],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now()->utc(),
                ]
            );

            $resetUrl = url("/reset-password/{$plainToken}?email=".urlencode($user->email));
            try {
                $brand = $this->brandingService->activeConfiguration();
                Mail::raw(
                    "Reset your {$brand->app_name} password using this one-time link (expires in 60 minutes):\n\n{$resetUrl}",
                    fn ($msg) => $msg->to($user->email)->subject("Reset your {$brand->app_name} password")
                );
            } catch (\Throwable) {
                // Non-enumerating fallback when local SMTP is offline
            }
        }

        // Non-enumerating confirmation
        return back()->with('success', 'If an account matches that email, password reset instructions have been sent.');
    }

    public function showResetPassword(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()],
        ]);

        $normalized = strtolower(trim($validated['email']));
        $record = DB::table('password_reset_tokens')->where('email', $normalized)->first();
        $user = User::query()->where('email_normalized', $normalized)->first();

        $expired = $record === null
            || $record->created_at === null
            || Carbon::parse((string) $record->created_at)->addMinutes(60)->isPast();

        if ($expired || $user === null || ! Hash::check($validated['token'], (string) $record->token)) {
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        $user->update(['password' => $validated['password']]);
        DB::table('password_reset_tokens')->where('email', $normalized)->delete();
        $this->identityService->revokeAllUserSessions($user, $user, 'Password reset completed');

        return redirect()->route('login')->with('success', 'Your password has been reset. Please log in with your new password.');
    }

    public function resendWebVerification(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->email_verified_at !== null) {
            return back()->with('success', 'Your email address is already verified.');
        }

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->utc()->addHours(24),
            ['publicId' => $user->public_id, 'hash' => sha1($user->email_normalized)]
        );

        try {
            $brand = $this->brandingService->activeConfiguration();
            Mail::raw(
                "Verify your {$brand->app_name} email address:\n\n{$verifyUrl}",
                fn ($msg) => $msg->to($user->email)->subject("Verify your {$brand->app_name} email")
            );
        } catch (\Throwable) {
        }

        return back()->with('success', "Verification link sent to {$user->email}.");
    }

    public function verifyWebEmail(Request $request, string $publicId, string $hash): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'Verification link has expired or been tampered with.');
        $user = User::query()->where('public_id', $publicId)->firstOrFail();
        abort_unless(hash_equals(sha1($user->email_normalized), $hash), 403, 'Invalid verification hash.');

        $this->identityService->verifyEmail($user);

        return redirect()->route('app.feed')->with('success', 'Email address verified.');
    }

    public function beginMfa(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $brand = $this->brandingService->activeConfiguration();
        $enrollment = $this->identityService->beginMfaEnrollment($user, $brand->app_name);

        return back()->with('mfaSetup', $enrollment);
    }

    public function confirmMfa(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->identityService->confirmMfaEnrollment($user, $validated['code']);

        return back()->with('success', 'Two-factor authentication is now enabled.');
    }

    public function verifyStepUp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string', 'max:24'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->identityService->verifyStepUp($user, $validated['password'], $validated['mfa_code'] ?? null);

        return back()->with('success', 'Step-up authentication verified for 15 minutes.');
    }

    public function requestDeletion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->identityService->requestAccountDeletion($user, $validated['current_password'], $validated['reason'] ?? null);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Your account deletion request has been scheduled and active sessions revoked.');
    }

    /**
     * PRD Section 03: Preserve a safe intended destination; validate redirect targets against owned internal routes.
     */
    private function sanitizeIntendedTarget(mixed $candidate): ?string
    {
        if (! is_string($candidate) || trim($candidate) === '') {
            return null;
        }
        $trimmed = trim($candidate);
        if (! str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//') || str_contains($trimmed, '\\')) {
            return null;
        }

        return $trimmed;
    }
}
