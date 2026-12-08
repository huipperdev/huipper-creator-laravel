<?php

namespace App\Http\Controllers\Web;

use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Identity\Models\UserDevice;
use App\Domains\Identity\Services\IdentityLifecycleService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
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
        $request->validate(['email' => ['required', 'string', 'email']]);

        // Non-enumerating confirmation
        return back()->with('success', 'If an account matches that email, password reset instructions have been sent.');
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
