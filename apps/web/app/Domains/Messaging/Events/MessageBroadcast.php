<?php

namespace App\Domains\Messaging\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class MessageBroadcast implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $messagePayload
     */
    public function __construct(
        public readonly string $recipientUserPublicId,
        public readonly string $conversationPublicId,
        public readonly array $messagePayload,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->recipientUserPublicId}")];
    }

    public function broadcastAs(): string
    {
        return 'messaging.message_received';
    }
}
