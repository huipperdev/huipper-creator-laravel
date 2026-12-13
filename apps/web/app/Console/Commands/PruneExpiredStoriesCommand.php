<?php

namespace App\Console\Commands;

use App\Domains\Content\Models\Story;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneExpiredStoriesCommand extends Command
{
    protected $signature = 'stories:prune-expired';

    protected $description = 'Marks >24h stories expired, prunes >30d unflagged story archives, and cleans stale upload sessions';

    public function handle(): int
    {
        $now = now()->utc();

        $expiredCount = Story::query()
            ->where('state', 'published')
            ->where('expires_at_utc', '<', $now)
            ->update(['state' => 'expired']);

        $prunedArchives = Story::query()
            ->where('retained_for_moderation', false)
            ->whereNotIn('state', ['deleted', 'removed', 'quarantined'])
            ->whereNotNull('archive_until_utc')
            ->where('archive_until_utc', '<', $now)
            ->update(['state' => 'deleted']);

        $prunedUploads = DB::table('upload_sessions')
            ->where('state', '!=', 'completed')
            ->where('created_at', '<', $now->copy()->subHours(24))
            ->delete();

        $this->info("Expired {$expiredCount} story(ies), pruned {$prunedArchives} story archive(s) and {$prunedUploads} stale upload session(s).");

        return self::SUCCESS;
    }
}
