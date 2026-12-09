<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Finds or creates the conversation for a participant and bot.
 */
final class OpenConversation
{
    public function handle(ParticipantKey $participant, string $botKey, string $chatId): Conversation
    {
        $attributes = [
            'participant_type' => $participant->type,
            'participant_id' => $participant->id,
            'bot_key' => $botKey,
        ];

        try {
            $conversation = Conversation::query()->firstOrCreate($attributes, ['chat_id' => $chatId]);
        } catch (UniqueConstraintViolationException) {
            $conversation = Conversation::query()->where($attributes)->firstOrFail();
        }

        if ($conversation->chat_id !== $chatId) {
            $conversation->forceFill(['chat_id' => $chatId])->save();
        }

        return $conversation;
    }
}
