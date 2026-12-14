<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Configuration\Models\BrandConfiguration;
use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Identity\Services\IdentityLifecycleService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminConsoleController extends Controller
{
    public function __construct(
        private readonly IdentityLifecycleService $identityService,
    ) {}

    public function dashboard(): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'metrics' => [
                'total_users' => User::query()->where('is_staff_admin', false)->count(),
                'active_users' => User::query()->where('is_staff_admin', false)->where('account_state', 'active')->count(),
                'approved_creators' => User::query()->where('primary_role', 'creator')->where('creator_review_state', 'approved')->count(),
                'pending_creators' => User::query()->where('creator_review_state', 'submitted')->count(),
                'active_mobile_profiles' => MobileClient::query()->where('status', 'active')->count(),
                'brand_version' => (int) BrandConfiguration::query()->where('status', 'published')->max('version'),
                'pending_outbox_events' => DB::table('outbox_events')->where('status', 'pending')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
                'freshness_utc' => now()->utc()->toIso8601String(),
                'currency' => config('app.currency', 'USD'),
            ],
        ]);
    }

    public function users(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $stateFilter = trim((string) $request->query('state', ''));

        $query = User::query()->orderByDesc('created_at');
        if ($search !== '') {
            $norm = strtolower($search);
            $query->where(function ($q) use ($norm) {
                $q->where('username_normalized', 'like', "%{$norm}%")
                    ->orWhere('email_normalized', 'like', "%{$norm}%")
                    ->orWhereRaw('LOWER(display_name) LIKE ?', ["%{$norm}%"]);
            });
        }
        if ($stateFilter !== '') {
            $query->where('account_state', $stateFilter);
        }

        $paginator = $query->paginate(20)->withQueryString();

        return Inertia::render('Admin/Users', [
            'filters' => ['q' => $search, 'state' => $stateFilter],
            'users' => $paginator->through(fn (User $u) => [
                'public_id' => $u->public_id,
                'display_name' => $u->display_name,
                'username' => $u->username,
                'email' => $u->email,
                'primary_role' => $u->primary_role,
                'account_state' => $u->account_state,
                'creator_review_state' => $u->creator_review_state,
                'is_staff_admin' => (bool) $u->is_staff_admin,
                'is_owner_admin' => (bool) $u->is_owner_admin,
                'mfa_enabled' => (bool) $u->mfa_enabled,
                'support_notes' => $u->support_notes,
                'restrictions' => $u->activeRestrictionScopes(),
                'created_at' => $u->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function restrictUser(Request $request, User $target): RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'string', 'in:publishing,messaging,live,purchases,withdrawals'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $expiresAt = isset($validated['duration_hours'])
            ? Carbon::now('UTC')->addHours((int) $validated['duration_hours'])
            : null;

        $this->identityService->adminImposeRestriction(
            admin: $admin,
            target: $target,
            scope: $validated['scope'],
            reason: $validated['reason'],
            expiresAt: $expiresAt,
        );

        return back()->with('success', "Scoped [{$validated['scope']}] restriction applied to @{$target->username}.");
    }

    public function suspendUser(Request $request, User $target): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->identityService->adminSuspendUser($admin, $target, $validated['reason']);

        return back()->with('success', "Account @{$target->username} suspended and active sessions revoked.");
    }

    public function reactivateUser(Request $request, User $target): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->identityService->adminReactivateUser($admin, $target, $validated['reason']);

        return back()->with('success', "Account @{$target->username} reactivated.");
    }

    public function updateUserSupportNotes(Request $request, User $target): RedirectResponse
    {
        $validated = $request->validate([
            'support_notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $before = ['has_notes' => $target->support_notes !== null && $target->support_notes !== ''];
        $target->update([
            'support_notes' => isset($validated['support_notes']) ? trim($validated['support_notes']) : null,
        ]);

        app(\App\Support\Audit\AuditLogger::class)->record(
            actor: $admin,
            action: 'admin.user_support_notes_updated',
            targetType: 'user',
            targetPublicId: $target->public_id,
            reason: $validated['reason'],
            beforeState: $before,
            afterState: ['has_notes' => $target->support_notes !== null && $target->support_notes !== ''],
        );

        return back()->with('success', "Support notes updated for @{$target->username}.");
    }

    public function staffSecurity(): Response
    {
        $staff = User::query()
            ->where('is_staff_admin', true)
            ->with('staffPermissions')
            ->orderByDesc('is_owner_admin')
            ->orderBy('username')
            ->get()
            ->map(fn (User $u) => [
                'public_id' => $u->public_id,
                'display_name' => $u->display_name,
                'username' => $u->username,
                'email' => $u->email,
                'is_owner_admin' => (bool) $u->is_owner_admin,
                'mfa_enabled' => (bool) $u->mfa_enabled,
                'capabilities' => $u->staffCapabilitiesList(),
            ]);

        return Inertia::render('Admin/StaffSecurity', [
            'staffMembers' => $staff,
            'availableCapabilities' => ['users', 'moderation', 'finance', 'settings', 'integrations', 'audit_read'],
        ]);
    }

    public function syncStaffPermissions(Request $request, User $target): RedirectResponse
    {
        $validated = $request->validate([
            'capabilities' => ['present', 'array'],
            'capabilities.*' => ['string', 'in:users,moderation,finance,settings,integrations,audit_read'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->identityService->adminSyncStaffPermissions(
            actor: $admin,
            staffTarget: $target,
            capabilities: $validated['capabilities'],
            reason: $validated['reason'],
        );

        return back()->with('success', "Updated staff capabilities for @{$target->username}.");
    }

    public function promoteStaffAdmin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'min:2', 'max:190'],
            'capabilities' => ['required', 'array', 'min:1'],
            'capabilities.*' => ['string', 'in:users,moderation,finance,settings,integrations,audit_read'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        abort_unless($admin->is_owner_admin && $admin->hasValidStepUp(), 403, 'Owner admin with active step-up authentication is required to promote staff.');

        $id = strtolower(trim($validated['identifier']));
        $target = User::query()
            ->where('email_normalized', $id)
            ->orWhere('username', ltrim($id, '@'))
            ->first();

        if ($target === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'identifier' => ['No matching user found for that email or username.'],
            ]);
        }

        $target->forceFill(['is_staff_admin' => true])->save();
        $this->identityService->adminSyncStaffPermissions(
            actor: $admin,
            staffTarget: $target,
            capabilities: $validated['capabilities'],
            reason: 'Promoted to staff admin: '.$validated['reason'],
        );

        return back()->with('success', "Promoted @{$target->username} to staff administrator.");
    }

    public function auditLogs(Request $request): Response
    {
        $actionFilter = trim((string) $request->query('action', ''));
        $query = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_user_id')
            ->select([
                'audit_logs.public_id',
                'audit_logs.actor_role',
                'audit_logs.action',
                'audit_logs.target_type',
                'audit_logs.target_public_id',
                'audit_logs.reason',
                'audit_logs.before_state',
                'audit_logs.after_state',
                'audit_logs.ip_address',
                'audit_logs.created_at',
                'users.username as actor_username',
            ])
            ->orderByDesc('audit_logs.id');

        if ($actionFilter !== '') {
            $query->where('audit_logs.action', 'like', "%{$actionFilter}%");
        }

        $logs = $query->paginate(25)->withQueryString()->through(fn ($row) => [
            'public_id' => $row->public_id,
            'actor_username' => $row->actor_username ?? 'system',
            'actor_role' => $row->actor_role,
            'action' => $row->action,
            'target_type' => $row->target_type,
            'target_public_id' => $row->target_public_id,
            'reason' => $row->reason,
            'before_state' => $row->before_state ? json_decode($row->before_state, true) : null,
            'after_state' => $row->after_state ? json_decode($row->after_state, true) : null,
            'ip_address' => $row->ip_address,
            'created_at' => $row->created_at,
        ]);

        return Inertia::render('Admin/AuditLogs', [
            'filters' => ['action' => $actionFilter],
            'logs' => $logs,
        ]);
    }
}
