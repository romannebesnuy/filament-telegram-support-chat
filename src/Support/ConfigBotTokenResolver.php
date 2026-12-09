<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotTokenResolver;
use RuntimeException;

/**
 * Reads bot tokens from `support-chat.telegram.bots`, keyed by bot key.
 */
final class ConfigBotTokenResolver implements BotTokenResolver
{
    public function resolve(string $botKey): string
    {
        $token = config('support-chat.telegram.bots.'.$botKey);

        if (! is_string($token) || $token === '') {
            throw new RuntimeException("No Telegram token is configured for bot [{$botKey}].");
        }

        return $token;
    }
}
