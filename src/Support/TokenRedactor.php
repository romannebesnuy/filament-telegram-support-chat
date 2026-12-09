<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

/**
 * Strips Telegram bot tokens from text that may be stored, logged or shown.
 */
final class TokenRedactor
{
    public static function redact(string $text): string
    {
        return (string) preg_replace('/(bot)?\d{5,}:[A-Za-z0-9_-]{20,}/', '[redacted-token]', $text);
    }
}
