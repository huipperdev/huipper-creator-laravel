<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Configuration\Models\BrandConfiguration;
use App\Domains\Configuration\Services\BrandingService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class AdminBrandingController extends Controller
{
    public function __construct(
        private readonly BrandingService $brandingService,
    ) {}

    public function index(): Response
    {
        $active = $this->brandingService->activeConfiguration();
        $history = BrandConfiguration::query()
            ->orderByDesc('version')
            ->limit(20)
            ->get()
            ->map(fn (BrandConfiguration $c) => [
                'public_id' => $c->public_id,
                'version' => $c->version,
                'status' => $c->status,
                'app_name' => $c->app_name,
                'primary_hex' => $c->primary_hex,
                'change_note' => $c->change_note,
                'rollback_from_version' => $c->rollback_from_version,
                'published_at' => $c->published_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Branding', [
            'activeConfig' => array_merge($active->toPublicBrandingArray(), [
                'contrast_report' => $active->contrast_report,
            ]),
            'history' => $history,
            'nativeBoundaryFields' => [
                ['field' => 'OS Launch Screen', 'badge' => 'Requires App Release'],
                ['field' => 'Installed App Icon & Name', 'badge' => 'Requires App Release'],
                ['field' => 'Android Package / iOS Bundle ID', 'badge' => 'Requires App Release'],
            ],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'primary_hex' => ['required', 'string'],
            'app_name' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $preview = $this->brandingService->preview($validated['primary_hex'], $validated);

            return response()->json(['valid' => true, 'preview' => $preview]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['valid' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveDraft(Request $request): RedirectResponse
    {
        $validated = $this->validateBrandInput($request);

        /** @var User $admin */
        $admin = $request->user();

        try {
            $draft = $this->brandingService->saveDraft($admin, $validated);

            return back()->with('success', "Draft brand configuration v{$draft->version} saved.");
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['primary_hex' => [$e->getMessage()]]);
        }
    }

    public function publish(Request $request): RedirectResponse
    {
        $validated = $this->validateBrandInput($request);
        $expectedVersion = $request->input('expected_version') !== null
            ? (int) $request->input('expected_version')
            : null;

        /** @var User $admin */
        $admin = $request->user();

        try {
            $published = $this->brandingService->publish(
                admin: $admin,
                input: $validated,
                expectedActiveVersion: $expectedVersion,
                changeNote: $validated['change_note'] ?? 'Published updated brand identity',
            );

            return back()->with('success', "Published brand configuration v{$published->version}. Propagating to web & mobile surfaces within 60 seconds.");
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['primary_hex' => [$e->getMessage()]]);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['expected_version' => [$e->getMessage()]]);
        }
    }

    public function rollback(Request $request, int $version): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $restored = $this->brandingService->rollback($admin, $version, $validated['reason']);

        return back()->with('success', "Rolled back branding to v{$version} (published as new v{$restored->version}).");
    }

    public function uploadAsset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slot' => ['required', 'string', 'in:logo_light_path,logo_dark_path,square_mark_path,favicon_path'],
            'file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,svg,ico', 'max:4096'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = $validated['slot'].'_'.strtolower((string) \Illuminate\Support\Str::ulid()).'.'.$ext;
        $dir = public_path('brand-assets');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file->move($dir, $filename);

        return response()->json([
            'slot' => $validated['slot'],
            'path' => '/brand-assets/'.$filename,
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBrandInput(Request $request): array
    {
        return $request->validate([
            'app_name' => ['required', 'string', 'min:2', 'max:80'],
            'default_page_title' => ['required', 'string', 'min:3', 'max:120'],
            'meta_description' => ['required', 'string', 'min:10', 'max:300'],
            'primary_hex' => ['required', 'string', 'max:7'],
            'support_email' => ['required', 'email', 'max:190'],
            'support_url' => ['required', 'string', 'max:255'],
            'footer_text' => ['required', 'string', 'max:255'],
            'logo_light_path' => ['nullable', 'string', 'max:255'],
            'logo_dark_path' => ['nullable', 'string', 'max:255'],
            'square_mark_path' => ['nullable', 'string', 'max:255'],
            'favicon_path' => ['nullable', 'string', 'max:255'],
            'change_note' => ['nullable', 'string', 'max:300'],
        ]);
    }
}
