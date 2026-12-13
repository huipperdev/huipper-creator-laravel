<?php

namespace App\Console\Commands;

use App\Domains\Subscription\Models\Entitlement;
use App\Domains\Subscription\Models\Subscription;
use Illuminate\Console\Command;

class ExpireLapsedSubscriptionsCommand extends Command
{
    protected $signature = 'subscriptions:expire-lapsed';

    protected $description = 'Marks subscriptions and entitlements past their UTC paid_through/expires timestamp as expired';

    public function handle(): int
    {
        $now = now()->utc();

        $expiredSubs = Subscription::query()
            ->whereIn('status', ['active', 'grace', 'past_due', 'canceled_at_period_end'])
            ->where('paid_through_at_utc', '<', $now)
            ->update(['status' => 'expired']);

        $expiredEntitlements = Entitlement::query()
            ->whereIn('status', ['active', 'grace'])
            ->whereNotNull('expires_at_utc')
            ->where('expires_at_utc', '<', $now)
            ->update(['status' => 'expired']);

        $this->info("Expired {$expiredSubs} subscription(s) and {$expiredEntitlements} entitlement(s).");

        return self::SUCCESS;
    }
}
