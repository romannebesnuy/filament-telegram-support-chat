<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\EditableTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Changes the text of a note, or of a reply in Telegram as well. The earlier
 * text is kept in the message's edit history, and the message is marked edited.
 */
final class EditMessage
{
    /**
     * @throws ValidationException when the text is not allowed, or Telegram refuses the change
     */
    public function handle(Message $message, string $body, ?Authenticatable $editor = null, string $field = 'body'): Message
    {
        $body = trim($body);

        if (! $message->canBeEdited()) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.cannot_edit')]);
        }

        $maxLength = $message->hasImage() ? SendReply::MAX_CAPTION_LENGTH : SendReply::MAX_LENGTH;

        if ($body === '' && ! $message->hasImage()) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.empty')]);
        }

        if (mb_strlen($body) > $maxLength) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.too_long', ['max' => $maxLength])]);
        }

        if ($body === trim($message->body)) {
            return $message;
        }

        if ($message->isOutbound()) {
            $this->editInTelegram($message, $body, $field);
        }

        DB::transaction(function () use ($message, $body, $editor): void {
            $message->forceFill([
                'edit_history' => [...$message->editHistory(), [
                    'body' => $message->body,
                    'edited_at' => now()->toIso8601String(),
                    'edited_by_id' => $message->edited_by_id ?? $message->sent_by_id,
                ]],
                'body' => $body,
                'edited_at' => now(),
                'edited_by_id' => $editor?->getAuthIdentifier(),
            ])->save();

            $conversation = $message->conversation;

            if (! $message->isNote() && (int) $conversation->messages()->where('direction', '!=', Direction::Note->value)->max('id') === $message->id) {
                $conversation->forceFill(['last_message_preview' => Conversation::previewOf($body, $message->hasImage())]);
            }

            $conversation->touch();
        });

        return $message;
    }

    private function editInTelegram(Message $message, string $body, string $field): void
    {
        /** @var object $transport */
        $transport = app()->make(MessageTransport::class);

        if (! $transport instanceof EditableTransport) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.edit_not_supported')]);
        }

        $conversation = $message->conversation;
        $messageId = (string) $message->telegramMessageId();

        $result = $message->hasImage()
            ? $transport->editCaption($conversation->bot_key, $conversation->chat_id, $messageId, $body)
            : $transport->editText($conversation->bot_key, $conversation->chat_id, $messageId, $body);

        if ($result->status !== DeliveryStatus::Sent) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.edit_failed', ['reason' => (string) $result->reason])]);
        }
    }
}
