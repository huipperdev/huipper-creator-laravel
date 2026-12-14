<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorApplication;
use App\Domains\Creator\Services\CreatorOnboardingService;
use App\Domains\ModerationSupport\Models\ModerationAppeal;
use App\Domains\ModerationSupport\Models\Report;
use App\Domains\ModerationSupport\Services\ModerationService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class AdminContentModerationController extends Controller
{
    public function __construct(
        private readonly CreatorOnboardingService $creatorOnboarding,
        private readonly ModerationService $moderationService,
    ) {}

    public function creators(): Response
    {
        $applications = CreatorApplication::query()
            ->with(['user', 'category'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (CreatorApplication $a) => [
                'public_id' => $a->public_id,
                'user_public_id' => $a->user->public_id,
                'requested_display_name' => $a->requested_display_name,
                'requested_username' => $a->requested_username,
                'bio' => $a->bio,
                'country_code' => $a->country_code,
                'category_name' => $a->category?->name,
                'status' => $a->status,
                'latest_reviewer_feedback' => $a->latest_reviewer_feedback,
                'submitted_at_utc' => $a->submitted_at_utc?->toIso8601String(),
            ]);

        $approvedCreators = User::query()
            ->with('creatorProfile')
            ->where('primary_role', 'creator')
            ->where('creator_review_state', 'approved')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (User $u) => [
                'public_id' => $u->public_id,
                'display_name' => $u->display_name,
                'username' => $u->username,
                'is_verified_badge' => (bool) ($u->creatorProfile?->is_verified_badge ?? false),
                'profile_mode' => $u->creatorProfile?->profile_mode ?? 'free',
                'followers_count' => $u->creatorProfile?->followers_count ?? 0,
            ]);

        return Inertia::render('Admin/Creators', [
            'applications' => $applications,
            'approvedCreators' => $approvedCreators,
        ]);
    }

    public function reviewCreatorApplication(Request $request, CreatorApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:approved,changes_requested,rejected'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->creatorOnboarding->reviewApplication($admin, $application, $validated['decision'], $validated['reason']);

        return back()->with('success', "Creator application marked [{$validated['decision']}].");
    }

    public function toggleVerificationBadge(Request $request, User $creator): RedirectResponse
    {
        $validated = $request->validate([
            'verified' => ['required', 'boolean'],
            'explanation' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->creatorOnboarding->setVerificationBadge($admin, $creator, (bool) $validated['verified'], $validated['explanation']);

        return back()->with('success', "Verification badge updated for @{$creator->username}.");
    }

    public function posts(): Response
    {
        $posts = Post::query()
            ->with(['creator', 'category'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Post $p) => [
                'public_id' => $p->public_id,
                'version' => $p->current_version,
                'creator_username' => $p->creator->username,
                'access_mode' => $p->access_mode,
                'state' => $p->state,
                'teaser_text' => $p->teaser_text,
                'has_purchases' => $p->has_purchases,
                'published_at_utc' => $p->published_at_utc?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Posts', [
            'posts' => $posts,
        ]);
    }

    public function moderatePost(Request $request, Post $post): RedirectResponse
    {
        $validated = $request->validate([
            'action_taken' => ['required', 'string', 'in:approve,quarantine,remove,restore'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'expected_version' => ['nullable', 'integer'],
        ]);

        /** @var User $admin */
        $admin = $request->user();

        try {
            $this->moderationService->executeAction(
                admin: $admin,
                targetType: 'post',
                targetPublicId: $post->public_id,
                actionTaken: $validated['action_taken'],
                reason: $validated['reason'],
                expectedVersion: isset($validated['expected_version']) ? (int) $validated['expected_version'] : null,
            );
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['expected_version' => [$e->getMessage()]]);
        }

        return back()->with('success', "Post action [{$validated['action_taken']}] recorded.");
    }

    public function stories(): Response
    {
        $stories = Story::query()
            ->with('creator')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Story $s) => [
                'public_id' => $s->public_id,
                'creator_username' => $s->creator->username,
                'access_mode' => $s->access_mode,
                'state' => $s->state,
                'is_active' => $s->isActiveNow(),
                'retained_for_moderation' => $s->retained_for_moderation,
                'expires_at_utc' => $s->expires_at_utc?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Stories', [
            'stories' => $stories,
        ]);
    }

    public function moderateStory(Request $request, Story $story): RedirectResponse
    {
        $validated = $request->validate([
            'action_taken' => ['required', 'string', 'in:quarantine,remove,restore'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->moderationService->executeAction($admin, 'story', $story->public_id, $validated['action_taken'], $validated['reason']);

        return back()->with('success', "Story action [{$validated['action_taken']}] recorded.");
    }

    public function categories(): Response
    {
        $categories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return Inertia::render('Admin/Categories', [
            'categories' => $categories,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slug = Str::slug($validated['name']);
        Category::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'is_active' => true,
            ]
        );

        return back()->with('success', "Category [{$validated['name']}] saved.");
    }

    public function toggleCategory(Category $category): RedirectResponse
    {
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('success', "Category [{$category->name}] status updated.");
    }

    public function moderationQueue(): Response
    {
        $reports = Report::query()
            ->with('reporter')
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'urgent' THEN 2 ELSE 3 END")
            ->orderBy('sla_due_at_utc')
            ->limit(50)
            ->get()
            ->map(fn (Report $r) => [
                'public_id' => $r->public_id,
                'reporter_username' => $r->reporter->username,
                'target_type' => $r->target_type,
                'target_public_id' => $r->target_public_id,
                'target_version' => $r->target_version,
                'reason_code' => $r->reason_code,
                'details' => $r->details,
                'priority' => $r->priority,
                'status' => $r->status,
                'sla_due_at_utc' => $r->sla_due_at_utc?->toIso8601String(),
                'resolution_outcome' => $r->resolution_outcome,
            ]);

        $appeals = ModerationAppeal::query()
            ->with(['appellant', 'moderationAction'])
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (ModerationAppeal $ap) => [
                'public_id' => $ap->public_id,
                'appellant_username' => $ap->appellant->username,
                'target_type' => $ap->moderationAction->target_type,
                'target_public_id' => $ap->moderationAction->target_public_id,
                'original_action' => $ap->moderationAction->action_taken,
                'appeal_statement' => $ap->appeal_statement,
                'status' => $ap->status,
            ]);

        return Inertia::render('Admin/Moderation', [
            'reports' => $reports,
            'appeals' => $appeals,
        ]);
    }

    public function resolveReport(Request $request, Report $report): RedirectResponse
    {
        $validated = $request->validate([
            'action_taken' => ['required', 'string', 'in:quarantine,remove,dismiss,restore'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->moderationService->executeAction(
            admin: $admin,
            targetType: $report->target_type,
            targetPublicId: $report->target_public_id,
            actionTaken: $validated['action_taken'],
            reason: $validated['reason'],
            report: $report,
        );

        return back()->with('success', "Report [{$report->public_id}] resolved.");
    }

    public function resolveAppeal(Request $request, ModerationAppeal $appeal): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:upheld,overturned'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->moderationService->resolveAppeal($admin, $appeal, $validated['decision'], $validated['reason']);

        return back()->with('success', "Appeal [{$appeal->public_id}] marked [{$validated['decision']}].");
    }

    public function bulkModerate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action_taken' => ['required', 'string', 'in:approve,quarantine,remove,restore'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.target_type' => ['required', 'string', 'in:post,story,comment,message,live_session'],
            'items.*.target_public_id' => ['required', 'string'],
            'items.*.expected_version' => ['nullable', 'integer'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $results = $this->moderationService->executeBulkAction(
            admin: $admin,
            items: $validated['items'],
            actionTaken: $validated['action_taken'],
            reason: $validated['reason'],
        );

        $succeeded = count(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = count($results) - $succeeded;

        return back()
            ->with('bulkModerationResults', $results)
            ->with('success', "Bulk moderation complete: {$succeeded} succeeded, {$failed} failed/stale.");
    }
}
