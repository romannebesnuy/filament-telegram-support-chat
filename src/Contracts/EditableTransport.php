<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;

/**
 * A transport that can also change and remove replies it already sent.
 * Implement it next to MessageTransport to let staff edit and delete them.
 */
interface EditableTransport
{
    public function editText(string $botKey, string $chatId, string $messageId, string $text): DeliveryResult;

    /**
     * @param  string  $caption  text under an image; empty removes it
     */
    public function editCaption(string $botKey, string $chatId, string $messageId, string $caption): DeliveryResult;

    public function delete(string $botKey, string $chatId, string $messageId): DeliveryResult;
}
