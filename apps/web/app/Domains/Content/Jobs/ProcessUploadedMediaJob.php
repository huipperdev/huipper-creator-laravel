<?php

namespace App\Domains\Content\Jobs;

use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Services\MediaPipelineService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessUploadedMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 15, 45];

    public function __construct(
        public readonly int $mediaAssetId,
    ) {}

    public function handle(MediaPipelineService $pipeline): void
    {
        $asset = MediaAsset::query()->find($this->mediaAssetId);
        if ($asset === null) {
            return;
        }

        $pipeline->processQuarantinedAsset($asset);
    }
}
