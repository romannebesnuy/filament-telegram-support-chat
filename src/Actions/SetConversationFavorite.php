<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Marks a conversation as a favorite for all staff, or removes the mark.
 */
final class SetConversationFavorite
{
    public function handle(Conversation $conversation, bool $value): Conversation
    {
        if (($conversation->pinned_at !== null) === $value) {
            return $conversation;
        }

        $conversation->forceFill(['pinned_at' => $value ? CarbonImmutable::now() : null])->save();

        return $conversation;
    }
}
