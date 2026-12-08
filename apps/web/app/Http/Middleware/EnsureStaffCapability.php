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
