<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

/**
 * Resolves a Telegram bot token for the bundled Telegram transport.
 */
interface BotTokenResolver
{
    public function resolve(string $botKey): string;
}
