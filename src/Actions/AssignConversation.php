<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Makes one staff member responsible for a conversation, or nobody.
 */
final class AssignConversation
{
    public function handle(Conversation $conversation, int|string|null $userId): Conversation
    {
        $userId = $userId === '' ? null : $userId;

        if ((string) $conversation->assigned_to_id === (string) $userId) {
            return $conversation;
        }

        $conversation->forceFill(['assigned_to_id' => $userId])->save();

        return $conversation;
    }
}
