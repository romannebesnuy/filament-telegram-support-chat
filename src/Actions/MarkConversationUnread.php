<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Flags a conversation as unread for all staff, as a reminder that it still
 * needs an answer. Reading the conversation clears the flag.
 */
final class MarkConversationUnread
{
    public function handle(Conversation $conversation): Conversation
    {
        if ($conversation->marked_unread_at === null) {
            $conversation->forceFill(['marked_unread_at' => CarbonImmutable::now()])->save();
        }

        return $conversation;
    }
}
