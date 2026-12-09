<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Stores a staff-only note in a conversation. Notes are never sent, and do not
 * change the conversation's preview or unread state.
 */
final class AddNote
{
    /**
     * @throws ValidationException
     */
    public function handle(Conversation $conversation, string $body, ?Authenticatable $author = null, string $field = 'body'): Message
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.empty')]);
        }

        if (mb_strlen($body) > SendReply::MAX_LENGTH) {
            throw ValidationException::withMessages([$field => __('filament-telegram-support-chat::support-chat.validation.too_long', ['max' => SendReply::MAX_LENGTH])]);
        }

        return $conversation->messages()->create([
            'direction' => Direction::Note,
            'body' => $body,
            'status' => DeliveryStatus::Internal,
            'sent_by_id' => $author?->getAuthIdentifier(),
        ]);
    }
}
