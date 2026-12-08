<?php

namespace App\Console\Commands;

use App\Domains\Content\Services\PostPublishingService;
use Illuminate\Console\Command;

class PublishScheduledPostsCommand extends Command
{
    protected $signature = 'posts:publish-scheduled';

    protected $description = 'Publishes due scheduled creator posts in UTC safely without duplicates';

    public function handle(PostPublishingService $publishingService): int
    {
        $count = $publishingService->publishDueScheduledPosts();
        $this->info("Published {$count} due scheduled post(s).");

        return self::SUCCESS;
    }
}
