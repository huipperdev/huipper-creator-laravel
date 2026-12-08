<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BootstrapController extends Controller
{
    public function __construct(
        private readonly MobileAppConnectionService $mobileService,
    ) {}

    public function show(Request $request): JsonResponse|Response
    {
        /** @var MobileClient|null $client */
        $client = $request->attributes->get('mobile_client');
        $result = $this->mobileService->buildBootstrap($client);
        $etag = $result['etag'];

        $ifNoneMatch = $request->header('If-None-Match');
        if (is_string($ifNoneMatch) && trim($ifNoneMatch) === $etag) {
            return response()->noContent(304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=30, must-revalidate',
                'X-Request-Id' => ApiResponse::requestId($request),
            ]);
        }

        return ApiResponse::success(
            data: $result['payload'],
            status: 200,
            meta: ['config_version' => $result['payload']['config_version']],
            headers: [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=30, must-revalidate',
            ],
        );
    }
}
