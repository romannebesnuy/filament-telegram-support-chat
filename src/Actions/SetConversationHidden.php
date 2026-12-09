<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Hides a conversation from the inbox for all staff, or shows it again. A new inbound message shows it again by itself.
 */
final class SetConversationHidden
{
    public function handle(Conversation $conversation, bool $value): Conversation
    {
        if (($conversation->hidden_at !== null) === $value) {
            return $conversation;
        }

        $conversation->forceFill(['hidden_at' => $value ? CarbonImmutable::now() : null])->save();

        return $conversation;
    }
}
