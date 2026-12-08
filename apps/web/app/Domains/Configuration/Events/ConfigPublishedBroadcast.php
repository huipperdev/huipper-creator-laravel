<?php

namespace App\Domains\Configuration\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConfigPublishedBroadcast implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    /**
     * @param  array<string, mixed>  $branding
     */
    public function __construct(
        public readonly int $configVersion,
        public readonly array $branding,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel('platform.config')];
    }

    public function broadcastAs(): string
    {
        return 'ConfigPublished';
    }
}
