<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;

/**
 * A transport that also sends and receives images. Implement it next to
 * MessageTransport to let staff send images and to store images people send.
 */
interface MediaTransport
{
    /**
     * @param  string  $contents  the image file's bytes
     * @param  string|null  $caption  text shown under the image
     * @param  string|null  $replyToMessageId  Telegram message id to reply to; send normally when it no longer exists
     */
    public function sendPhoto(string $botKey, string $chatId, string $contents, string $filename, ?string $caption = null, ?string $replyToMessageId = null): DeliveryResult;

    /**
     * The bytes of a file a person sent to the bot.
     *
     * @throws \Throwable when the file cannot be downloaded
     */
    public function downloadFile(string $botKey, string $fileId): string;
}
