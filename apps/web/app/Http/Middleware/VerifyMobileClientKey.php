<?php

namespace App\Http\Middleware;

use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PRD Section 24: Validates public X-Mobile-Client-Key (including key-rotation overlap window).
 * Note: Public client key selects configuration & telemetry only — never grants user/admin authorization.
 */
class VerifyMobileClientKey
{
    public function __construct(
        private readonly MobileAppConnectionService $mobileService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $providedKey = $request->header('X-Mobile-Client-Key');
        if (! is_string($providedKey) || trim($providedKey) === '') {
            return ApiResponse::error(
                code: 'INVALID_MOBILE_CLIENT_KEY',
                message: 'X-Mobile-Client-Key header is required.',
                status: 401,
                retryable: false,
            );
        }

        // Ensure default local client exists in local/testing environments
        if (app()->environment(['local', 'testing'])) {
            $this->mobileService->ensureDefaultLocalClient();
        }

        $client = $this->mobileService->findAuthorizedClient(trim($providedKey));
        if ($client === null) {
            return ApiResponse::error(
                code: 'INVALID_MOBILE_CLIENT_KEY',
                message: 'Mobile client key is invalid or revoked.',
                status: 401,
                retryable: false,
            );
        }

        $request->attributes->set('mobile_client', $client);

        return $next($request);
    }
}
