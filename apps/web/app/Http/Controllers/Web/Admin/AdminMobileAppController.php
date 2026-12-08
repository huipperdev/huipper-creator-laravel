<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class AdminMobileAppController extends Controller
{
    public function __construct(
        private readonly MobileAppConnectionService $mobileService,
    ) {}

    public function index(): Response
    {
        $this->mobileService->ensureDefaultLocalClient();

        $clients = MobileClient::query()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (MobileClient $c) => [
                'public_id' => $c->public_id,
                'name' => $c->name,
                'environment' => $c->environment,
                'client_key' => $c->client_key,
                'has_rotation_overlap' => $c->previous_client_key !== null
                    && $c->previous_key_grace_until !== null
                    && $c->previous_key_grace_until->isFuture(),
                'previous_key_grace_until' => $c->previous_key_grace_until?->toIso8601String(),
                'website_origin' => $c->website_origin,
                'api_base_url' => $c->api_base_url,
                'websocket_origin' => $c->websocket_origin,
                'domain_verified' => (bool) $c->domain_verified,
                'last_health_check_at' => $c->last_health_check_at?->toIso8601String(),
                'last_health_status' => $c->last_health_status,
                'min_android_build' => $c->min_android_build,
                'recommended_android_build' => $c->recommended_android_build,
                'min_ios_build' => $c->min_ios_build,
                'recommended_ios_build' => $c->recommended_ios_build,
                'android_package_id' => $c->android_package_id,
                'ios_bundle_id' => $c->ios_bundle_id,
                'feature_flags' => $c->feature_flags,
                'status' => $c->status,
                'handoff' => $this->mobileService->developerHandoffPayload($c),
            ]);

        return Inertia::render('Admin/MobileApp', [
            'clients' => $clients,
            'tabs' => ['Overview', 'Connection', 'Branding', 'Features', 'Versions', 'Push', 'Billing', 'Deep Links', 'Diagnostics'],
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'environment' => ['required', 'string', 'in:local,staging,production'],
            'website_origin' => ['required', 'string', 'max:255'],
            'websocket_origin' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();

        try {
            $client = $this->mobileService->generateProfile($admin, $validated);

            return back()
                ->with('success', "Generated {$client->environment} mobile connection profile [{$client->name}].")
                ->with('handoff', $this->mobileService->developerHandoffPayload($client));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['website_origin' => [$e->getMessage()]]);
        }
    }

    public function rotate(Request $request, MobileClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'overlap_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->mobileService->rotateKey($admin, $client, (int) $validated['overlap_hours'], $validated['reason']);

        return back()->with('success', "Rotated public client key for [{$client->name}] with {$validated['overlap_hours']}h overlap window.");
    }

    public function revoke(Request $request, MobileClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->mobileService->revoke($admin, $client, $validated['reason']);

        return back()->with('success', "Revoked mobile client profile [{$client->name}].");
    }

    public function updatePolicy(Request $request, MobileClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'min_android_build' => ['required', 'integer', 'min:1'],
            'recommended_android_build' => ['required', 'integer', 'min:1'],
            'min_ios_build' => ['required', 'integer', 'min:1'],
            'recommended_ios_build' => ['required', 'integer', 'min:1'],
            'feature_flags' => ['required', 'array'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->mobileService->updateRuntimePolicy($admin, $client, $validated, $validated['reason']);

        return back()->with('success', "Updated runtime policy & build version thresholds for [{$client->name}].");
    }

    public function downloadHandoff(MobileClient $client): JsonResponse
    {
        $payload = $this->mobileService->developerHandoffPayload($client);

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="mobile-connection-'.$client->environment.'-'.$client->public_id.'.json"',
        ]);
    }
}
