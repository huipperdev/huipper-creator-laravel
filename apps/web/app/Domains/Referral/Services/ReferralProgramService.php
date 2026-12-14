<?php

namespace App\Domains\Referral\Services;

use App\Domains\Commerce\Models\Order;
use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Referral\Models\ReferralAttribution;
use App\Domains\Referral\Models\ReferralCode;
use App\Domains\Referral\Models\ReferralProgram;
use App\Domains\Referral\Models\ReferralReward;
use App\Domains\Subscription\Models\Entitlement;
use App\Domains\Subscription\Models\Subscription;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 18: P0 Referral Program (30-day attribution, first-settled-purchase qualification,
 * self-referral/fraud rejection, refund reversal, non-cash reward caps).
 */
final readonly class ReferralProgramService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function ensureDefaultProgram(): ReferralProgram
    {
        return ReferralProgram::query()->firstOrCreate(
            ['code' => 'REF_P0_LAUNCH'],
            [
                'name' => 'Creator Community Referral Program',
                'status' => 'active',
                'attribution_window_days' => 30,
                'min_qualifying_order_minor' => 500,
                'reward_type' => 'bonus_access_days',
                'reward_value' => 7,
                'max_rewards_per_referrer' => 25,
            ]
        );
    }

    public function getOrCreateCode(User $user): ReferralCode
    {
        $program = $this->ensureDefaultProgram();

        return ReferralCode::query()->firstOrCreate(
            ['owner_user_id' => $user->id],
            [
                'program_id' => $program->id,
                'code' => strtoupper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', $user->username) ?: 'USER', 0, 6).Str::random(4)),
                'clicks_count' => 0,
                'is_active' => true,
            ]
        );
    }

    /**
     * Attributes an invitee to a referral code within the program's 30-day window.
     * Rejects self-referrals and flags suspicious same-device/IP fraud signals.
     *
     * @param  array{same_device?: bool, same_ip?: bool}  $fraudContext
     */
    public function attributeInvitee(User $invitee, string $rawCode, array $fraudContext = []): ReferralAttribution
    {
        $code = ReferralCode::query()
            ->where('code', strtoupper(trim($rawCode)))
            ->where('is_active', true)
            ->first();

        if ($code === null) {
            throw ValidationException::withMessages(['referral_code' => ['Referral code is invalid or inactive.']]);
        }

        $program = $code->program()->firstOrFail();
        if ($program->status !== 'active') {
            throw ValidationException::withMessages(['referral_code' => ['Referral program is currently paused.']]);
        }

        if ($code->owner_user_id === $invitee->id) {
            throw new AuthorizationException('Self-referrals are not permitted.');
        }

        $existing = ReferralAttribution::query()->where('invitee_user_id', $invitee->id)->first();
        if ($existing !== null) {
            throw ValidationException::withMessages(['referral_code' => ['This account already has a referral attribution.']]);
        }

        $fraudFlags = [];
        if (! empty($fraudContext['same_device'])) {
            $fraudFlags[] = 'shared_device_fingerprint';
        }
        if (! empty($fraudContext['same_ip'])) {
            $fraudFlags[] = 'shared_signup_ip';
        }

        $now = now()->utc();

        return ReferralAttribution::query()->create([
            'program_id' => $program->id,
            'referral_code_id' => $code->id,
            'referrer_user_id' => $code->owner_user_id,
            'invitee_user_id' => $invitee->id,
            'attributed_at_utc' => $now,
            'expires_at_utc' => $now->copy()->addDays($program->attribution_window_days),
            'status' => count($fraudFlags) > 0 ? 'rejected_fraud' : 'attributed',
            'fraud_flags' => $fraudFlags,
        ]);
    }

    /**
     * Evaluates whether a newly paid order qualifies a pending referral attribution.
     */
    public function evaluateQualifyingPurchase(Order $order): ?ReferralReward
    {
        if ($order->status !== 'paid') {
            return null;
        }

        $attribution = ReferralAttribution::query()
            ->where('invitee_user_id', $order->buyer_user_id)
            ->where('status', 'attributed')
            ->first();

        if ($attribution === null || $attribution->expires_at_utc->isPast()) {
            return null;
        }

        $program = $attribution->program()->first();
        if ($program === null || $program->status !== 'active') {
            return null;
        }

        if ($order->gross_amount_minor < $program->min_qualifying_order_minor) {
            return null;
        }

        // Enforce per-referrer reward cap
        $grantedCount = ReferralReward::query()
            ->where('recipient_user_id', $attribution->referrer_user_id)
            ->where('status', 'granted')
            ->count();

        if ($grantedCount >= $program->max_rewards_per_referrer) {
            return null;
        }

        return DB::transaction(function () use ($attribution, $order, $program): ReferralReward {
            $now = now()->utc();

            DB::table('referral_qualifying_events')->insertOrIgnore([
                'public_id' => (string) Str::ulid(),
                'attribution_id' => $attribution->id,
                'order_id' => $order->id,
                'amount_minor' => $order->gross_amount_minor,
                'currency' => $order->currency,
                'status' => 'qualified',
                'qualified_at_utc' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $reward = ReferralReward::query()->create([
                'attribution_id' => $attribution->id,
                'recipient_user_id' => $attribution->referrer_user_id,
                'reward_type' => $program->reward_type,
                'reward_value' => $program->reward_value,
                'status' => 'granted',
                'granted_at_utc' => $now,
            ]);

            $attribution->update(['status' => 'rewarded']);

            NotificationRecord::query()->create([
                'user_id' => $attribution->referrer_user_id,
                'category' => 'system',
                'title' => 'Referral reward unlocked!',
                'body' => "Your invitee completed a qualifying purchase. You earned {$program->reward_value} ({$program->reward_type}).",
                'action_url' => '/referrals',
                'payload' => ['reward_public_id' => $reward->public_id],
            ]);

            return $reward;
        });
    }

    /**
     * PRD Section 18: Automatically redeems earned non-cash `bonus_access_days` rewards onto a user's
     * active subscription period and entitlement expiry, returning total bonus days applied.
     */
    public function redeemBonusAccessDays(User $user, Subscription $subscription): int
    {
        return DB::transaction(function () use ($user, $subscription): int {
            $rewards = ReferralReward::query()
                ->where('recipient_user_id', $user->id)
                ->where('reward_type', 'bonus_access_days')
                ->where('status', 'granted')
                ->lockForUpdate()
                ->get();

            if ($rewards->isEmpty()) {
                return 0;
            }

            $totalBonusDays = (int) $rewards->sum('reward_value');
            if ($totalBonusDays <= 0) {
                return 0;
            }

            $now = now()->utc();
            $newPeriodEnd = ($subscription->current_period_end_utc ?? $now)->copy()->addDays($totalBonusDays);

            $subscription->update([
                'current_period_end_utc' => $newPeriodEnd,
                'paid_through_at_utc' => $newPeriodEnd,
            ]);

            Entitlement::query()
                ->where('user_id', $user->id)
                ->where('creator_user_id', $subscription->creator_user_id)
                ->where('grant_type', 'subscription')
                ->where('status', 'active')
                ->update(['expires_at_utc' => $newPeriodEnd]);

            ReferralReward::query()
                ->whereIn('id', $rewards->pluck('id'))
                ->update([
                    'status' => 'redeemed',
                    'redeemed_at_utc' => $now,
                    'redeemed_subscription_id' => $subscription->id,
                ]);

            $this->auditLogger->record(
                actor: $user,
                action: 'referral.bonus_days_redeemed',
                targetType: 'subscription',
                targetPublicId: $subscription->public_id,
                reason: "Applied {$totalBonusDays} referral bonus access day(s) to subscription",
                afterState: ['bonus_days' => $totalBonusDays, 'new_period_end_utc' => $newPeriodEnd->toIso8601String()],
            );

            return $totalBonusDays;
        });
    }

    /**
     * Reverses referral qualification & revokes granted non-cash reward if the qualifying order is refunded.
     */
    public function reverseForRefundedOrder(Order $order, string $reason): void
    {
        $event = DB::table('referral_qualifying_events')
            ->where('order_id', $order->id)
            ->where('status', 'qualified')
            ->first();

        if ($event === null) {
            return;
        }

        DB::transaction(function () use ($event, $reason): void {
            $now = now()->utc();

            DB::table('referral_qualifying_events')
                ->where('id', $event->id)
                ->update(['status' => 'reversed', 'reversed_at_utc' => $now, 'updated_at' => $now]);

            ReferralReward::query()
                ->where('attribution_id', $event->attribution_id)
                ->where('status', 'granted')
                ->update([
                    'status' => 'revoked',
                    'revoked_at_utc' => $now,
                    'revoke_reason' => Str::limit($reason, 250),
                ]);

            $attribution = ReferralAttribution::query()->find($event->attribution_id);
            if ($attribution !== null) {
                $attribution->update(['status' => 'reversed']);
            }
        });
    }

    public function updateProgramStatus(User $admin, ReferralProgram $program, string $status, string $reason): ReferralProgram
    {
        if (! $admin->hasStaffCapability('settings')) {
            throw new AuthorizationException('Settings capability required to manage referral programs.');
        }

        if (! in_array($status, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['status' => ['Status must be active or paused.']]);
        }

        $before = ['status' => $program->status];
        $program->update(['status' => $status]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'referral_program.status_updated',
            targetType: 'referral_program',
            targetPublicId: $program->public_id,
            reason: $reason,
            beforeState: $before,
            afterState: ['status' => $status],
        );

        return $program->fresh() ?? $program;
    }
}
