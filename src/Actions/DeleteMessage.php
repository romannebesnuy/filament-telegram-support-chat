<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\EditableTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Deletes a delivered reply from the person's Telegram chat, or a note or an
 * undelivered reply. The message stays in the thread for staff, marked deleted.
 */
final class DeleteMessage
{
    /**
     * @throws ValidationException when the message cannot be deleted, or Telegram refuses
     */
    public function handle(Message $message, ?Authenticatable $deleter = null, string $field = 'message'): Message
    {
        if (! $message->canBeDeleted()) {
            throw ValidationException::withMessages([$field => __(
                $message->isOutbound() && $message->status === DeliveryStatus::Sent
                    ? 'filament-telegram-support-chat::support-chat.validation.delete_too_old'
                    : 'filament-telegram-support-chat::support-chat.validation.cannot_delete',
                ['hours' => Message::DELETE_WINDOW_HOURS],
            )]);
        }

        if ($message->isOutbound() && $message->status === DeliveryStatus::Sent) {
            $this->deleteInTelegram($message, $field);
        }

        $message->forceFill([
            'deleted_at' => now(),
            'deleted_by_id' => $deleter?->getAuthIdentifier(),
        ])->save();

        $message->conversation->touch();

        return $message;
    }

    private function deleteInTelegram(Message $message, string $field): void
    {
        /** @var object $transport */
        $transport = app()->make(MessageTransport::class);

        if (! $transport instanceof EditableTransport) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.delete_not_supported')]);
        }

        $conversation = $message->conversation;
        $result = $transport->delete($conversation->bot_key, $conversation->chat_id, (string) $message->telegramMessageId());

        if ($result->status !== DeliveryStatus::Sent) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.delete_failed', ['reason' => (string) $result->reason])]);
        }
    }
}
