<?php

namespace App\Domains\Realtime\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class LiveChatBroadcast implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array{public_id: string, username: string, body: string, created_at_utc: string}  $message
     */
    public function __construct(
        public readonly string $livePublicId,
        public readonly array $message,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("live.{$this->livePublicId}")];
    }

    public function broadcastAs(): string
    {
        return 'live.chat_message';
    }
}
