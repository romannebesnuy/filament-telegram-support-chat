<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

/**
 * The timezone times are shown in. Times are stored in the application timezone
 * (usually UTC); staff read them in `support-chat.display_timezone`, when set.
 */
final class DisplayTimezone
{
    public static function name(): string
    {
        $timezone = config('support-chat.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }
}
