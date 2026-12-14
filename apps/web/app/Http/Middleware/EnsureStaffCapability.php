<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PRD ROLE-03: Deny-by-default staff admin guard & capability check.
 */
class EnsureStaffCapability
{
    public function handle(Request $request, Closure $next, ?string $capability = null): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_staff_admin || ! $user->isOperational()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error('FORBIDDEN', 'Staff administrator access is required.', 403);
            }

            abort(403, 'Staff administrator access is required.');
        }

        // PRD Section 07 & 25: Mandatory 2FA (TOTP) for all staff admin accounts
        if ((bool) config('security.require_staff_mfa', true) && ! $user->mfa_enabled) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    'MFA_REQUIRED',
                    'Two-factor authentication (TOTP) must be enabled before accessing staff admin controls.',
                    403
                );
            }

            return redirect('/settings?mfa_required=1')
                ->with('error', 'Staff administrators must enable two-factor authentication (TOTP) before accessing the Admin Console.');
        }

        if ($capability !== null && ! $user->hasStaffCapability($capability)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    'FORBIDDEN',
                    "Missing required staff capability [{$capability}].",
                    403
                );
            }

            abort(403, "Missing required staff capability [{$capability}].");
        }

        return $next($request);
    }
}
