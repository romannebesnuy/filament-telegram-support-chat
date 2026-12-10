<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Jobs\DeliverReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ImageStore;
use Throwable;

/**
 * Stores a staff reply, optionally with an image, as pending and queues its
 * delivery. The image is optimized before it is stored.
 */
final class SendReply
{
    public const int MAX_LENGTH = 4096;

    /** Telegram allows shorter captions under images than messages. */
    public const int MAX_CAPTION_LENGTH = 1024;

    public function __construct(
        private readonly BotProvider $bots,
        private readonly ImageStore $images,
    ) {}

    /**
     * @param  string|null  $image  the bytes of an image to send, with the body as its caption
     *
     * @throws ValidationException
     */
    public function handle(Conversation $conversation, string $body, ?Authenticatable $sender = null, string $field = 'body', ?Message $replyTo = null, ?string $image = null): Message
    {
        $body = trim($body);
        $hasImage = $image !== null && $image !== '';
        $maxLength = $hasImage ? self::MAX_CAPTION_LENGTH : self::MAX_LENGTH;

        if ($body === '' && ! $hasImage) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.empty')]);
        }

        if (mb_strlen($body) > $maxLength) {
            throw ValidationException::withMessages([$field => __($hasImage ? 'filament-telegram-support-chat::support-chat.validation.caption_too_long' : 'filament-telegram-support-chat::support-chat.validation.too_long', ['max' => $maxLength])]);
        }

        if ($hasImage && ! ImageStore::mediaTransport() instanceof MediaTransport) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.images_unsupported')]);
        }

        $chat = $this->usableChat($conversation);

        if (! $chat instanceof BotChatData) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.chat_unavailable')]);
        }

        if ($replyTo instanceof Message && ($replyTo->conversation_id !== $conversation->id || $replyTo->isNote())) {
            $replyTo = null;
        }

        $attachment = [];

        if ($hasImage) {
            $attachment = $this->images->store($image);

            if ($attachment === null) {
                throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.image_invalid')]);
            }
        }

        $now = CarbonImmutable::now();

        try {
            $message = DB::transaction(function () use ($conversation, $body, $sender, $chat, $now, $replyTo, $attachment): Message {
                $message = $conversation->messages()->create([
                    'direction' => Direction::Outbound,
                    'body' => $body,
                    ...$attachment,
                    'status' => DeliveryStatus::Pending,
                    'sent_by_id' => $sender?->getAuthIdentifier(),
                    'reply_to_id' => $replyTo?->id,
                ]);

                $conversation->forceFill([
                    'chat_id' => $chat->chatId,
                    'last_message_at' => $now,
                    'last_reply_at' => $now,
                    'last_message_preview' => Conversation::previewOf($body, $attachment !== []),
                    'last_message_direction' => Direction::Outbound,
                ])->save();

                return $message;
            });
        } catch (Throwable $exception) {
            $this->images->discard($attachment);

            throw $exception;
        }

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
