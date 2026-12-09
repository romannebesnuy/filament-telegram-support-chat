<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Jobs\DeliverReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Stores a staff reply as pending and queues its delivery.
 */
final class SendReply
{
    public const int MAX_LENGTH = 4096;

    public function __construct(private readonly BotProvider $bots) {}

    /**
     * @throws ValidationException
     */
    public function handle(Conversation $conversation, string $body, ?Authenticatable $sender = null, string $field = 'body', ?Message $replyTo = null): Message
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.empty')]);
        }

        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.too_long', ['max' => self::MAX_LENGTH])]);
        }

        $chat = $this->usableChat($conversation);

        if (! $chat instanceof BotChatData) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.chat_unavailable')]);
        }

        if ($replyTo instanceof Message && ($replyTo->conversation_id !== $conversation->id || $replyTo->isNote())) {
            $replyTo = null;
        }

        $now = CarbonImmutable::now();

        $message = DB::transaction(function () use ($conversation, $body, $sender, $chat, $now, $replyTo): Message {
            $message = $conversation->messages()->create([
                'direction' => Direction::Outbound,
                'body' => $body,
                'status' => DeliveryStatus::Pending,
                'sent_by_id' => $sender?->getAuthIdentifier(),
                'reply_to_id' => $replyTo?->id,
            ]);

            $conversation->forceFill([
                'chat_id' => $chat->chatId,
                'last_message_at' => $now,
                'last_reply_at' => $now,
                'last_message_preview' => Conversation::previewOf($body),
                'last_message_direction' => Direction::Outbound,
            ])->save();

            return $message;
        });

        DeliverReply::dispatch($message->id);

        return $message;
    }

    private function usableChat(Conversation $conversation): ?BotChatData
    {
        foreach ($this->bots->chatsFor($conversation->participantKey()) as $chat) {
            if ($chat->botKey === $conversation->bot_key) {
                return $chat->isBlocked ? null : $chat;
            }
        }

        return null;
    }
}
