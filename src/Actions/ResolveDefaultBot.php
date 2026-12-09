<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Picks the bot to reply through when staff did not choose one: the bot the
 * participant last wrote to, else the most recently seen open chat.
 */
final class ResolveDefaultBot
{
    public function __construct(private readonly BotProvider $bots) {}

    public function handle(ParticipantKey $participant): ?BotChatData
    {
        $usable = array_values(array_filter(
            $this->bots->chatsFor($participant),
            fn (BotChatData $chat): bool => ! $chat->isBlocked,
        ));

        if ($usable === []) {
            return null;
        }

        $byKey = [];

        foreach ($usable as $chat) {
            $byKey[$chat->botKey] = $chat;
        }

        $lastWrittenBotKey = Conversation::query()
            ->forParticipant($participant)
            ->whereIn('bot_key', array_keys($byKey))
            ->whereNotNull('last_inbound_at')
            ->orderByDesc('last_inbound_at')
            ->value('bot_key');

        if (is_string($lastWrittenBotKey) && isset($byKey[$lastWrittenBotKey])) {
            return $byKey[$lastWrittenBotKey];
        }

        usort($usable, fn (BotChatData $a, BotChatData $b): int => ($b->lastSeenAt?->getTimestamp() ?? 0) <=> ($a->lastSeenAt?->getTimestamp() ?? 0));

        return $usable[0];
    }
}
