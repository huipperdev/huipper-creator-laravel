<?php

namespace App\Http\Controllers;

use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Services\MediaPipelineService;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaStreamController extends Controller
{
    public function __construct(
        private readonly MediaPipelineService $mediaPipeline,
    ) {}

    public function stream(Request $request, string $mediaPublicId): BinaryFileResponse
    {
        $asset = MediaAsset::query()->where('public_id', $mediaPublicId)->firstOrFail();

        $viewer = null;
        if ($request->bearerToken() !== null) {
            $pat = PersonalAccessToken::findToken($request->bearerToken());
            if ($pat !== null && ($pat->expires_at === null || $pat->expires_at->isFuture())) {
                $tokenable = $pat->tokenable;
                if ($tokenable instanceof User && $tokenable->isOperational()) {
                    $viewer = $tokenable;
                }
            }
        } else {
            $viewer = $request->user();
        }

        $filePath = $this->mediaPipeline->authorizeAndResolveStreamPath(
            asset: $asset,
            viewer: $viewer,
            contextType: (string) $request->query('ctx', ''),
            contextPublicId: (string) $request->query('ref', ''),
            claimedViewerSlot: (int) $request->query('uid', 0),
            expiresTimestamp: (int) $request->query('exp', 0),
            signature: (string) $request->query('sig', ''),
        );

        return response()->file($filePath, [
            'Content-Type' => $asset->detected_mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Vary' => 'Authorization, Cookie',
        ]);
    }
}
