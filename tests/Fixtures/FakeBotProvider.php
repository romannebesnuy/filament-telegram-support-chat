<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures;

use Carbon\CarbonImmutable;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;

final class FakeBotProvider implements BotProvider
{
    /** @var array<string, list<BotChatData>> */
    public array $chats = [];

    public function addChat(ParticipantKey $participant, string $botKey, string $chatId, bool $blocked = false, ?CarbonImmutable $lastSeenAt = null): BotChatData
    {
        $chat = new BotChatData($botKey, ucfirst($botKey).' bot', $chatId, $blocked, $lastSeenAt);
        $this->chats[$participant->toString()][] = $chat;

        return $chat;
    }

    public function chatsFor(ParticipantKey $participant): array
    {
        return $this->chats[$participant->toString()] ?? [];
    }

    public function label(string $botKey): string
    {
        return ucfirst($botKey).' bot';
    }
}
