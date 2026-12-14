<?php

namespace App\Console\Commands;

use App\Domains\Operations\Models\ExportJob;
use App\Domains\Realtime\Models\CallSession;
use App\Domains\Realtime\Models\LiveSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * PRD Sections 17, 18, 21 & 29: Cleans expired 7-day export artifacts, ends live streams past
 * their 60s host reconnect deadline, and marks unanswered ringing calls past 30s as missed.
 */
class CleanupOperationalArtifactsCommand extends Command
{
    protected $signature = 'ops:cleanup-expired';

    protected $description = 'Prunes expired export files (7d), stale reconnecting live sessions (60s), and missed calls (30s)';

    public function handle(): int
    {
        $now = now()->utc();

        $expiredExports = ExportJob::query()
            ->where('status', 'completed')
            ->whereNotNull('file_disk_path')
            ->where(function ($q) use ($now): void {
                $q->where('expires_at_utc', '<=', $now)
                    ->orWhere('created_at', '<=', $now->copy()->subDays(7));
            })
            ->get();

        $exportsCleaned = 0;
        foreach ($expiredExports as $job) {
            if (! empty($job->file_disk_path)) {
                Storage::disk('local')->delete($job->file_disk_path);
            }
            $job->update(['file_disk_path' => null]);
            $exportsCleaned++;
        }

        $livesEnded = LiveSession::query()
            ->where('status', 'reconnecting')
            ->whereNotNull('reconnect_deadline_utc')
            ->where('reconnect_deadline_utc', '<', $now)
            ->update([
                'status' => 'ended',
                'ended_at_utc' => $now,
                'viewer_count_current' => 0,
            ]);

        $callsMissed = CallSession::query()
            ->where('status', 'ringing')
            ->whereNotNull('ring_expires_at_utc')
            ->where('ring_expires_at_utc', '<', $now)
            ->update([
                'status' => 'missed',
                'ended_at_utc' => $now,
            ]);

        $this->info("Cleaned {$exportsCleaned} expired export(s), ended {$livesEnded} timed-out live(s), missed {$callsMissed} stale call(s).");

        return self::SUCCESS;
    }
}
