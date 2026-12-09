<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Data;

use Carbon\CarbonImmutable;

/**
 * One participant's chat with one bot.
 */
final readonly class BotChatData
{
    public function __construct(
        public string $botKey,
        public string $botLabel,
        public string $chatId,
        public bool $isBlocked = false,
        public ?CarbonImmutable $lastSeenAt = null,
    ) {}
}
