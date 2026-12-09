<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;

/**
 * Delivers one plain-text reply to a chat through a bot.
 */
interface MessageTransport
{
    public function send(string $botKey, string $chatId, string $text): DeliveryResult;
}
