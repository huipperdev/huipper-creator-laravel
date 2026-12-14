<?php

namespace App\Console\Commands;

use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PRD Sections 14, 26 & 28: Transactional Outbox consumer worker with bounded retries,
 * exponential backoff, and idempotent post-commit event handling.
 */
class ProcessOutboxEventsCommand extends Command
{
    protected $signature = 'outbox:process {--limit=100 : Maximum events to process per run}';

    protected $description = 'Consumes pending transactional outbox events safely with exponential backoff';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $now = now()->utc();

        $events = DB::table('outbox_events')
            ->where('status', 'pending')
            ->where('available_at', '<=', $now)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $published = 0;
        $failed = 0;

        foreach ($events as $event) {
            $claimed = DB::table('outbox_events')
                ->where('id', $event->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'processing',
                    'attempts' => ((int) $event->attempts) + 1,
                ]);

            if ($claimed === 0) {
                continue;
            }

            try {
                $payload = is_string($event->payload)
                    ? (json_decode($event->payload, true) ?? [])
                    : (array) $event->payload;

                $this->dispatchSideEffect((string) $event->event_type, $payload);

                DB::table('outbox_events')
                    ->where('id', $event->id)
                    ->update([
                        'status' => 'published',
                        'published_at' => now()->utc(),
                        'last_error' => null,
                    ]);
                $published++;
            } catch (\Throwable $e) {
                $attempts = ((int) $event->attempts) + 1;
                $exhausted = $attempts >= 5;
                DB::table('outbox_events')
                    ->where('id', $event->id)
                    ->update([
                        'status' => $exhausted ? 'failed' : 'pending',
                        'available_at' => now()->utc()->addSeconds(min(3600, (int) (30 * (2 ** $attempts)))),
                        'last_error' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                $failed++;
                Log::warning('Outbox event processing error', [
                    'event_id' => $event->event_id,
                    'event_type' => $event->event_type,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Processed outbox batch: {$published} published, {$failed} failed/retried.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function dispatchSideEffect(string $eventType, array $payload): void
    {
        $engagement = app(NotificationAndSupportService::class);

        if ($eventType === 'UserRegistered' && ! empty($payload['user_public_id'])) {
            $user = User::query()->where('public_id', (string) $payload['user_public_id'])->first();
            if ($user !== null) {
                if (! empty($payload['referral_code'])) {
                    try {
                        app(ReferralProgramService::class)->attributeInvitee(
                            invitee: $user,
                            rawCode: (string) $payload['referral_code'],
                        );
                    } catch (\Throwable $e) {
                        Log::info('Web signup referral attribution skipped', [
                            'user' => $user->public_id,
                            'reason' => $e->getMessage(),
                        ]);
                    }
                }

                $engagement->sendBrandedEmail($user->email, 'welcome_fan', [
                    'display_name' => $user->display_name,
                ]);
            }
        } elseif ($eventType === 'ModerationActionRecorded' && ! empty($payload['affected_owner_public_id'])) {
            $owner = User::query()->where('public_id', (string) $payload['affected_owner_public_id'])->first();
            if ($owner !== null) {
                NotificationRecord::query()->create([
                    'user_id' => $owner->id,
                    'category' => 'moderation',
                    'title' => 'Content moderation update',
                    'body' => 'Action ['.($payload['action_taken'] ?? 'reviewed').'] applied. You may appeal in Support Center.',
                    'action_url' => '/support-center',
                    'payload' => ['moderation_action_public_id' => $payload['moderation_action_public_id'] ?? null],
                ]);
                $engagement->sendBrandedEmail($owner->email, 'moderation_action', [
                    'display_name' => $owner->display_name,
                    'action_taken' => (string) ($payload['action_taken'] ?? 'reviewed'),
                    'reason' => (string) ($payload['reason'] ?? 'Policy enforcement'),
                ]);
            }
        } elseif ($eventType === 'PayoutSettled' && ! empty($payload['payout_public_id'])) {
            $payout = DB::table('payout_requests')->where('public_id', (string) $payload['payout_public_id'])->first();
            if ($payout !== null) {
                NotificationRecord::query()->create([
                    'user_id' => (int) $payout->creator_user_id,
                    'category' => 'commerce',
                    'title' => 'Payout settled',
                    'body' => "Your withdrawal ({$payload['payout_public_id']}) has been marked paid.",
                    'action_url' => '/studio/earnings',
                ]);
                $creator = User::query()->find((int) $payout->creator_user_id);
                if ($creator !== null) {
                    $engagement->sendBrandedEmail($creator->email, 'payout_settled', [
                        'display_name' => $creator->display_name,
                        'payout_public_id' => (string) $payload['payout_public_id'],
                        'amount_formatted' => sprintf('%s %.2f', (string) ($payout->currency ?? 'USD'), ((int) $payout->amount_minor) / 100),
                    ]);
                }
            }
        } elseif ($eventType === 'PaymentVerified' && ! empty($payload['order_public_id'])) {
            $order = DB::table('orders')->where('public_id', (string) $payload['order_public_id'])->first();
            if ($order !== null) {
                NotificationRecord::query()->create([
                    'user_id' => (int) $order->buyer_user_id,
                    'category' => 'commerce',
                    'title' => 'Purchase confirmed',
                    'body' => "Receipt ready for order {$payload['order_public_id']}.",
                    'action_url' => '/purchases',
                ]);
                $buyer = User::query()->find((int) $order->buyer_user_id);
                $creator = User::query()->find((int) $order->creator_user_id);
                if ($buyer !== null) {
                    $engagement->sendBrandedEmail($buyer->email, 'subscription_receipt', [
                        'display_name' => $buyer->display_name,
                        'creator_username' => $creator?->username ?? 'creator',
                        'order_public_id' => (string) $payload['order_public_id'],
                        'amount_formatted' => sprintf('%s %.2f', (string) ($order->currency ?? 'USD'), ((int) $order->gross_amount_minor) / 100),
                    ]);
                }
            }
        } elseif ($eventType === 'CreatorApplicationReviewed' && ! empty($payload['user_public_id'])) {
            $applicant = User::query()->where('public_id', (string) $payload['user_public_id'])->first();
            if ($applicant !== null) {
                $decision = (string) ($payload['decision'] ?? 'reviewed');
                NotificationRecord::query()->create([
                    'user_id' => $applicant->id,
                    'category' => 'system',
                    'title' => 'Creator application update',
                    'body' => "Your creator application status is now: {$decision}.",
                    'action_url' => $decision === 'approved' ? '/studio' : '/creator/apply',
                ]);
            }
        }
    }
}
