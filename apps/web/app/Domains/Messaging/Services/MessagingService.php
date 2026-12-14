<?php

namespace App\Domains\Messaging\Services;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Messaging\Events\MessageBroadcast;
use App\Domains\Messaging\Models\Conversation;
use App\Domains\Messaging\Models\Message;
use App\Domains\Messaging\Models\MessagePurchaseLink;
use App\Domains\Subscription\Models\Entitlement;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 16: Persistent 1:1 Messaging, Paid Mode A (Locked Creator Message Unlock),
 * Paid Mode B (Fan Pay-to-Send with explicit non-guaranteed reply disclosure & INT-04 compensation).
 */
final readonly class MessagingService
{
    public function __construct(
        private ContentEntitlementService $entitlements,
        private CommerceCheckoutAndBillingService $commerce,
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    public function openOrGetConversation(User $actor, User $counterparty): Conversation
    {
        if (! $actor->isOperational() || $actor->isRestrictedFor('messaging')) {
            throw new AuthorizationException('Account is not permitted to use messaging.');
        }

        if ($actor->id === $counterparty->id) {
            throw ValidationException::withMessages(['counterparty' => ['Cannot start a conversation with yourself.']]);
        }

        if (! $counterparty->isOperational() || $this->entitlements->isBlockedBetween($actor, $counterparty->id)) {
            throw new AuthorizationException('Messaging is unavailable between these accounts.');
        }

        // Determine creator vs fan roles (at least one participant must be an approved creator)
        if ($counterparty->isApprovedCreator()) {
            $creatorId = $counterparty->id;
            $fanId = $actor->id;
        } elseif ($actor->isApprovedCreator()) {
            $creatorId = $actor->id;
            $fanId = $counterparty->id;
        } else {
            throw new AuthorizationException('1:1 conversations require an approved creator participant.');
        }

        return Conversation::query()->firstOrCreate(
            ['fan_user_id' => $fanId, 'creator_user_id' => $creatorId],
            ['last_message_at_utc' => now()->utc()]
        );
    }

    /**
     * Sends a standard text/media message or a Mode A locked creator message.
     * Deduplicates retries cleanly via (sender_user_id, client_message_uuid).
     *
     * @param  array<string, mixed>  $payload
     */
    public function sendMessage(User $sender, Conversation $conversation, array $payload): Message
    {
        $this->assertCanParticipate($sender, $conversation);

        $clientUuid = (string) ($payload['client_message_uuid'] ?? Str::uuid());
        $existing = Message::query()
            ->where('sender_user_id', $sender->id)
            ->where('client_message_uuid', $clientUuid)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $isCreatorSender = $sender->id === $conversation->creator_user_id;
        $isLocked = (bool) ($payload['is_locked'] ?? false);
        $unlockPriceMinor = isset($payload['unlock_price_minor']) ? (int) $payload['unlock_price_minor'] : null;
        $body = trim((string) ($payload['body'] ?? ''));
        $mediaIds = array_values(array_filter(
            is_array($payload['media_public_ids'] ?? null) ? $payload['media_public_ids'] : [],
            static fn ($id): bool => is_string($id) && trim($id) !== ''
        ));

        if ($body === '' && $mediaIds === []) {
            throw ValidationException::withMessages(['body' => ['Message body or at least one media attachment is required.']]);
        }

        if ($isLocked) {
            if (! $isCreatorSender) {
                throw new AuthorizationException('Only the creator can send locked paid messages.');
            }
            if ($unlockPriceMinor === null || $unlockPriceMinor < 100) {
                throw ValidationException::withMessages(['unlock_price_minor' => ['Locked message price must be at least 100 minor units ($1.00).']]);
            }
        }

        // Enforce creator messaging policy when a fan sends a standard message (PRD Sec 16)
        if (! $isCreatorSender) {
            $profile = CreatorProfile::query()->where('user_id', $conversation->creator_user_id)->first();
            if ($profile !== null) {
                $policy = $profile->message_policy ?: ($profile->allow_free_fan_messages ? 'free_eligible' : 'paid_sending');

                if ($policy === 'off') {
                    throw new AuthorizationException('This creator has disabled direct messages.');
                }

                if ($policy === 'subscribers_only' && ! $this->entitlements->hasActiveSubscription($sender, $conversation->creator_user_id)) {
                    throw new AuthorizationException('An active subscription is required to message this creator.');
                }

                $requiresPaidSend = (! $profile->allow_free_fan_messages || $policy === 'paid_sending')
                    && ($profile->paid_message_send_price_minor ?? 0) > 0;
                $subscriberExempt = (bool) ($profile->paid_send_subscriber_exempt ?? true)
                    && $this->entitlements->hasActiveSubscription($sender, $conversation->creator_user_id);

                if ($requiresPaidSend && ! $subscriberExempt) {
                    throw ValidationException::withMessages([
                        'payment_required' => ['This creator requires paid pay-to-send checkout for fan messages.'],
                    ]);
                }
            }
        }

        $attachmentIds = $this->resolveValidatedAttachmentIds($sender, (array) ($payload['media_public_ids'] ?? []));

        return DB::transaction(function () use ($sender, $conversation, $clientUuid, $isLocked, $unlockPriceMinor, $body, $isCreatorSender, $attachmentIds): Message {
            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $sender->id,
                'client_message_uuid' => $clientUuid,
                'message_type' => $isLocked ? 'locked_creator_message' : 'text',
                'body' => $body,
                'is_locked' => $isLocked,
                'unlock_price_minor' => $isLocked ? $unlockPriceMinor : null,
                'unlock_currency' => 'USD',
                'delivery_status' => 'delivered',
            ]);

            foreach ($attachmentIds as $idx => $assetId) {
                DB::table('message_attachments')->insert([
                    'message_id' => $message->id,
                    'media_asset_id' => $assetId,
                    'sort_order' => $idx,
                    'created_at' => now()->utc(),
                ]);
            }

            $this->finalizeDeliverySideEffects($conversation, $sender, $message, $isCreatorSender);

            return $message;
        });
    }

    /**
     * PRD Section 16 Mode B: Fan pay-to-send checkout.
     * Requires explicit non-guaranteed reply disclosure acknowledgement.
     *
     * @param  array<string, mixed>  $payload
     * @return array{order: Order, message: Message, purchase_link: MessagePurchaseLink}
     */
    public function createPaidFanMessageCheckout(
        User $fan,
        Conversation $conversation,
        array $payload,
        string $provider = 'sandbox_web',
        string $channel = 'web',
    ): array {
        $this->assertCanParticipate($fan, $conversation);

        if ($fan->id !== $conversation->fan_user_id) {
            throw new AuthorizationException('Only the fan participant can initiate pay-to-send checkout.');
        }

        if (! (bool) ($payload['non_guaranteed_reply_acknowledged'] ?? false)) {
            throw ValidationException::withMessages([
                'non_guaranteed_reply_acknowledged' => [
                    'You must acknowledge that paying to send a message does not guarantee a creator reply.',
                ],
            ]);
        }

        $body = trim((string) ($payload['body'] ?? ''));
        if ($body === '') {
            throw ValidationException::withMessages(['body' => ['Message body cannot be empty.']]);
        }

        $profile = CreatorProfile::query()->where('user_id', $conversation->creator_user_id)->firstOrFail();
        $priceMinor = (int) ($profile->paid_message_send_price_minor ?? 0);
        if ($priceMinor < 100) {
            throw ValidationException::withMessages(['conversation' => ['Creator has not configured a pay-to-send price.']]);
        }

        $clientUuid = (string) ($payload['client_message_uuid'] ?? Str::uuid());

        return DB::transaction(function () use ($fan, $conversation, $body, $priceMinor, $profile, $clientUuid, $provider, $channel): array {
            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $fan->id,
                'client_message_uuid' => $clientUuid,
                'message_type' => 'paid_fan_message',
                'body' => $body,
                'is_locked' => false,
                'unlock_price_minor' => $priceMinor,
                'unlock_currency' => $profile->paid_message_currency ?: 'USD',
                'delivery_status' => 'pending_payment',
            ]);

            $quote = $this->commerce->createQuote($fan, [
                'product_type' => 'paid_send',
                'message_public_id' => $message->public_id,
                'provider' => $provider,
            ]);
            $order = $this->commerce->createOrderFromQuote($fan, $quote->public_id, $channel);

            $link = MessagePurchaseLink::query()->create([
                'order_id' => $order->id,
                'message_id' => $message->id,
                'conversation_id' => $conversation->id,
                'buyer_user_id' => $fan->id,
                'mode' => 'pay_to_send_fan_message',
                'non_guaranteed_reply_acknowledged' => true,
                'status' => 'pending',
            ]);

            return ['order' => $order, 'message' => $message, 'purchase_link' => $link];
        });
    }

    /**
     * PRD Section 16 Mode A: Fan unlocks a locked creator message.
     *
     * @return array{order: Order, purchase_link: MessagePurchaseLink}
     */
    public function createLockedMessageUnlockCheckout(
        User $fan,
        Message $message,
        string $provider = 'sandbox_web',
        string $channel = 'web',
    ): array {
        $conversation = $message->conversation()->firstOrFail();
        $this->assertCanParticipate($fan, $conversation);

        if ($fan->id !== $conversation->fan_user_id) {
            throw new AuthorizationException('Only the fan recipient can unlock a locked creator message.');
        }

        if (! $message->is_locked || $message->message_type !== 'locked_creator_message') {
            throw ValidationException::withMessages(['message' => ['This message is not a locked paid message.']]);
        }

        if ($this->hasUnlockedMessage($fan, $message)) {
            throw ValidationException::withMessages(['message' => ['You have already unlocked this message.']]);
        }

        return DB::transaction(function () use ($fan, $message, $conversation, $provider, $channel): array {
            $quote = $this->commerce->createQuote($fan, [
                'product_type' => 'locked_message',
                'message_public_id' => $message->public_id,
                'provider' => $provider,
            ]);
            $order = $this->commerce->createOrderFromQuote($fan, $quote->public_id, $channel);

            $link = MessagePurchaseLink::query()->create([
                'order_id' => $order->id,
                'message_id' => $message->id,
                'conversation_id' => $conversation->id,
                'buyer_user_id' => $fan->id,
                'mode' => 'unlock_creator_message',
                'non_guaranteed_reply_acknowledged' => false,
                'status' => 'pending',
            ]);

            return ['order' => $order, 'purchase_link' => $link];
        });
    }

    /**
     * Fulfils a verified paid message order (Mode A or Mode B).
     * PRD INT-04: If delivery fails after payment (e.g., creator blocked fan or conversation locked),
     * automatically compensates via refund/reversal and logs a support ticket + audit event.
     */
    public function fulfillPaidMessageOrder(Order $order, ?User $systemRefundActor = null): MessagePurchaseLink
    {
        $link = MessagePurchaseLink::query()->where('order_id', $order->id)->firstOrFail();
        if ($link->status === 'fulfilled' || $link->status === 'failed_compensated') {
            return $link;
        }

        $conversation = Conversation::query()->findOrFail($link->conversation_id);
        $message = Message::query()->findOrFail($link->message_id);
        $buyer = User::query()->findOrFail($link->buyer_user_id);
        $creator = User::query()->findOrFail($conversation->creator_user_id);

        $blockedOrLocked = $conversation->is_locked_by_moderation
            || ! $creator->isOperational()
            || ! $buyer->isOperational()
            || $this->entitlements->isBlockedBetween($buyer, $creator->id);

        if ($blockedOrLocked) {
            return DB::transaction(function () use ($link, $message, $order, $buyer, $systemRefundActor): MessagePurchaseLink {
                $message->update(['delivery_status' => 'failed_refunded']);
                $link->update(['status' => 'failed_compensated']);

                $financeActor = $systemRefundActor ?? User::query()->where('is_owner_admin', true)->first();
                if ($financeActor !== null && $order->status === 'paid') {
                    $this->commerce->processConfirmedRefund(
                        admin: $financeActor,
                        order: $order,
                        refundAmountMinor: $order->gross_amount_minor,
                        reason: 'INT-04 automatic compensation: paid message delivery failed due to block/lock',
                        revokeEntitlement: true,
                    );
                }

                SupportTicket::query()->create([
                    'user_id' => $buyer->id,
                    'category' => 'messaging_refund',
                    'subject' => "Automatic refund for undelivered paid message ({$order->public_id})",
                    'status' => $financeActor !== null ? 'resolved' : 'open',
                    'priority' => 'high',
                    'related_order_public_id' => $order->public_id,
                    'resolved_at_utc' => $financeActor !== null ? now()->utc() : null,
                ]);

                NotificationRecord::query()->create([
                    'user_id' => $buyer->id,
                    'category' => 'commerce',
                    'title' => 'Paid message could not be delivered',
                    'body' => "Your paid message order {$order->public_id} could not be delivered and has been compensated/refunded.",
                    'action_url' => '/support-center',
                ]);

                $this->outboxRecorder->record(
                    eventType: 'PaidMessageDeliveryCompensated',
                    aggregateType: 'order',
                    aggregatePublicId: $order->public_id,
                    payload: ['message_public_id' => $message->public_id, 'mode' => $link->mode],
                );

                return $link->fresh() ?? $link;
            });
        }

        return DB::transaction(function () use ($link, $message, $conversation, $buyer, $order): MessagePurchaseLink {
            if ($link->mode === 'pay_to_send_fan_message') {
                $message->update(['delivery_status' => 'delivered']);
                $this->finalizeDeliverySideEffects($conversation, $buyer, $message, false);
            } else {
                // Mode A: grant entitlement for this specific locked message
                Entitlement::query()->firstOrCreate(
                    [
                        'source_provider' => $order->provider,
                        'source_transaction_ref' => $order->provider_transaction_id ?? $order->public_id,
                        'scope_type' => 'message',
                        'scope_id' => $message->id,
                    ],
                    [
                        'user_id' => $buyer->id,
                        'creator_user_id' => $conversation->creator_user_id,
                        'grant_type' => 'locked_message',
                        'status' => 'active',
                        'starts_at_utc' => now()->utc(),
                    ]
                );
            }

            $link->update(['status' => 'fulfilled']);

            return $link->fresh() ?? $link;
        });
    }

    public function markConversationRead(User $viewer, Conversation $conversation): void
    {
        if (! $conversation->involves($viewer)) {
            throw new AuthorizationException('You are not a participant in this conversation.');
        }

        if ($viewer->id === $conversation->fan_user_id) {
            $conversation->update(['fan_unread_count' => 0]);
        } else {
            $conversation->update(['creator_unread_count' => 0]);
        }
    }

    public function hasUnlockedMessage(User $viewer, Message $message): bool
    {
        if (! $message->is_locked || $viewer->id === $message->sender_user_id) {
            return true;
        }

        return Entitlement::query()
            ->where('user_id', $viewer->id)
            ->where('scope_type', 'message')
            ->where('scope_id', $message->id)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Serializes a message safely for a viewer (redacts locked body unless unlocked).
     *
     * @return array<string, mixed>
     */
    public function serializeMessageForViewer(Message $message, User $viewer): array
    {
        $unlocked = $this->hasUnlockedMessage($viewer, $message);

        $attachments = [];
        if ($unlocked) {
            $mediaIds = DB::table('message_attachments')
                ->where('message_id', $message->id)
                ->orderBy('sort_order')
                ->pluck('media_asset_id')
                ->all();

            if ($mediaIds !== []) {
                $pipeline = app(\App\Domains\Content\Services\MediaPipelineService::class);
                $assets = \App\Domains\Content\Models\MediaAsset::query()->whereIn('id', $mediaIds)->get()->keyBy('id');
                foreach ($mediaIds as $mid) {
                    $asset = $assets->get($mid);
                    if ($asset !== null) {
                        $signed = $pipeline->issueSignedPlaybackUrl($asset, $viewer, 'message', $message->public_id);
                        $attachments[] = [
                            'public_id' => $asset->public_id,
                            'media_kind' => $asset->media_kind,
                            'playback_url' => $signed['url'],
                            'expires_at_utc' => $signed['expires_at_utc'],
                        ];
                    }
                }
            }
        }

        return [
            'public_id' => $message->public_id,
            'client_message_uuid' => $message->client_message_uuid,
            'sender_public_id' => $message->sender?->public_id,
            'sender_username' => $message->sender?->username,
            'message_type' => $message->message_type,
            'is_locked' => $message->is_locked,
            'is_unlocked' => $unlocked,
            'unlock_price_minor' => $message->unlock_price_minor,
            'unlock_currency' => $message->unlock_currency,
            'body' => $unlocked ? $message->body : null,
            'attachments' => $attachments,
            'delivery_status' => $message->delivery_status,
            'created_at_utc' => $message->created_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * PRD MSG-01: Broadcasts ephemeral typing indicator over authenticated private channel.
     */
    public function sendTypingIndicator(User $actor, Conversation $conversation): void
    {
        $this->assertCanParticipate($actor, $conversation);
        $recipientId = $actor->id === $conversation->fan_user_id
            ? $conversation->creator_user_id
            : $conversation->fan_user_id;
        $recipient = User::query()->find($recipientId);
        if ($recipient === null) {
            return;
        }

        try {
            event(new \App\Domains\Realtime\Events\RealtimeSessionBroadcast(
                targetUserPublicId: $recipient->public_id,
                eventType: 'messaging_typing',
                payload: [
                    'conversation_public_id' => $conversation->public_id,
                    'sender_username' => $actor->username,
                ],
            ));
        } catch (\Throwable) {
        }
    }

    /**
     * PRD Section 11: Story reply respecting creator's messaging policy & pricing.
     *
     * @return array{mode: 'delivered'|'payment_required', conversation_public_id: string, message?: Message, price_minor?: int, currency?: string}
     */
    public function replyToStory(User $fan, \App\Domains\Content\Models\Story $story, string $body): array
    {
        $access = $this->entitlements->evaluateStoryAccess($story, $fan);
        if (! $access['allowed']) {
            throw new AuthorizationException("Cannot reply to story: {$access['reason']}");
        }

        $creator = User::query()->findOrFail($story->creator_user_id);
        $conversation = $this->openOrGetConversation($fan, $creator);
        $profile = CreatorProfile::query()->where('user_id', $creator->id)->first();
        $policy = $profile?->message_policy ?: (($profile?->allow_free_fan_messages ?? true) ? 'free_eligible' : 'paid_sending');

        $requiresPaid = $profile !== null
            && (! $profile->allow_free_fan_messages || $policy === 'paid_sending')
            && ($profile->paid_message_send_price_minor ?? 0) > 0
            && ! ((bool) ($profile->paid_send_subscriber_exempt ?? true) && $this->entitlements->hasActiveSubscription($fan, $creator->id));

        if ($requiresPaid) {
            return [
                'mode' => 'payment_required',
                'conversation_public_id' => $conversation->public_id,
                'price_minor' => (int) $profile->paid_message_send_price_minor,
                'currency' => $profile->paid_message_currency ?: 'USD',
            ];
        }

        $msg = $this->sendMessage($fan, $conversation, [
            'body' => "[Story reply] ".trim($body),
        ]);

        return [
            'mode' => 'delivered',
            'conversation_public_id' => $conversation->public_id,
            'message' => $msg,
        ];
    }

    /**
     * @param  array<int, mixed>  $mediaPublicIds
     * @return list<int>
     */
    private function resolveValidatedAttachmentIds(User $sender, array $mediaPublicIds): array
    {
        $ids = [];
        foreach (array_slice($mediaPublicIds, 0, 5) as $pubId) {
            $pubIdStr = trim((string) $pubId);
            if ($pubIdStr === '') {
                continue;
            }
            $asset = \App\Domains\Content\Models\MediaAsset::query()->where('public_id', $pubIdStr)->firstOrFail();
            if ($asset->owner_user_id !== $sender->id || ! $asset->isPublishable()) {
                throw new AuthorizationException('Message attachments must be processed media owned by the sender.');
            }
            $ids[] = $asset->id;
        }

        return $ids;
    }

    public function lockConversationByModerator(User $moderator, Conversation $conversation, string $reason): Conversation
    {
        if (! $moderator->hasStaffCapability('moderation')) {
            throw new AuthorizationException('Moderation capability required.');
        }

        $conversation->update(['is_locked_by_moderation' => true]);

        $this->auditLogger->record(
            actor: $moderator,
            action: 'messaging.conversation_locked',
            targetType: 'conversation',
            targetPublicId: $conversation->public_id,
            reason: $reason,
        );

        return $conversation->fresh() ?? $conversation;
    }

    private function assertCanParticipate(User $actor, Conversation $conversation): void
    {
        if (! $conversation->involves($actor)) {
            throw new AuthorizationException('You are not a participant in this conversation.');
        }

        if (! $actor->isOperational() || $actor->isRestrictedFor('messaging')) {
            throw new AuthorizationException('Account is restricted from messaging.');
        }

        if ($conversation->is_locked_by_moderation) {
            throw new AuthorizationException('This conversation has been locked by moderation.');
        }

        $otherUserId = $actor->id === $conversation->fan_user_id
            ? $conversation->creator_user_id
            : $conversation->fan_user_id;

        if ($this->entitlements->isBlockedBetween($actor, $otherUserId)) {
            throw new AuthorizationException('Messaging is blocked between these accounts.');
        }
    }

    private function finalizeDeliverySideEffects(
        Conversation $conversation,
        User $sender,
        Message $message,
        bool $isCreatorSender,
    ): void {
        $recipientId = $isCreatorSender ? $conversation->fan_user_id : $conversation->creator_user_id;
        $recipient = User::query()->find($recipientId);

        $conversation->update([
            'last_message_at_utc' => now()->utc(),
            'fan_unread_count' => $isCreatorSender
                ? ((int) ($conversation->fan_unread_count ?? 0)) + 1
                : (int) ($conversation->fan_unread_count ?? 0),
            'creator_unread_count' => $isCreatorSender
                ? (int) ($conversation->creator_unread_count ?? 0)
                : ((int) ($conversation->creator_unread_count ?? 0)) + 1,
        ]);

        if ($recipient !== null) {
            NotificationRecord::query()->create([
                'user_id' => $recipient->id,
                'category' => 'messaging',
                'title' => "New message from @{$sender->username}",
                'body' => $message->is_locked ? 'Sent you a locked message' : Str::limit((string) $message->body, 120),
                'action_url' => "/messages?c={$conversation->public_id}",
                'payload' => ['conversation_public_id' => $conversation->public_id, 'message_public_id' => $message->public_id],
            ]);

            \App\Domains\Engagement\Jobs\DispatchPushNotificationJob::dispatch(
                userId: $recipient->id,
                category: 'messaging',
                title: "New message from @{$sender->username}",
                body: $message->is_locked ? 'Locked message' : (string) $message->body,
                containsPrivateOrLockedContent: true,
                data: ['conversation_public_id' => $conversation->public_id],
            );

            try {
                event(new MessageBroadcast(
                    recipientUserPublicId: $recipient->public_id,
                    conversationPublicId: $conversation->public_id,
                    messagePayload: $this->serializeMessageForViewer($message->loadMissing('sender'), $recipient),
                ));
            } catch (\Throwable) {
                // Reverb broadcast failures must never roll back persisted messages
            }
        }
    }
}
