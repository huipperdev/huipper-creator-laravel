<?php

namespace App\Console\Commands;

use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use Illuminate\Console\Command;

class ReleaseMaturedSettlementsCommand extends Command
{
    protected $signature = 'settlements:release-matured';

    protected $description = 'Releases matured paid orders from creator pending liability to available balance';

    public function handle(CreatorEarningsAndPayoutService $payoutService): int
    {
        $count = $payoutService->releaseMaturedSettlements();
        $this->info("Released {$count} matured order settlement(s).");

        return self::SUCCESS;
    }
}
