<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;

/**
 * Delivers one plain-text reply to a chat through a bot, optionally as a
 * reply to an earlier message in that chat.
 */
interface MessageTransport
{
    /**
     * @param  string|null  $replyToMessageId  Telegram message id to reply to; send normally when it no longer exists
     */
    public function send(string $botKey, string $chatId, string $text, ?string $replyToMessageId = null): DeliveryResult;
}
