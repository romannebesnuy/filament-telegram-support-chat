<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Compact times for the conversation list: clock time today, "Yesterday",
 * weekday within a week, day and month this year, full date otherwise.
 */
final class RelativeTime
{
    public static function short(CarbonInterface $time, ?CarbonInterface $now = null, ?string $timezone = null): string
    {
        $timezone ??= (string) config('app.timezone', 'UTC');
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $time = CarbonImmutable::instance($time)->setTimezone($timezone)->settings(['locale' => app()->getLocale()]);

        if ($time->isSameDay($now)) {
            return $time->format('H:i');
        }

        if ($time->isSameDay($now->subDay())) {
            return __('filament-telegram-support-chat::support-chat.time.yesterday');
        }

        if ($time->greaterThan($now->startOfDay()->subDays(6))) {
            return $time->isoFormat('dd');
        }

        if ($time->year === $now->year) {
            return $time->isoFormat('D MMM');
        }

        return $time->format('d.m.Y');
    }

    /**
     * Day separator label: "Today", "Yesterday" or a full date.
     */
    public static function day(CarbonInterface $time, ?CarbonInterface $now = null, ?string $timezone = null): string
    {
        $timezone ??= (string) config('app.timezone', 'UTC');
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $time = CarbonImmutable::instance($time)->setTimezone($timezone)->settings(['locale' => app()->getLocale()]);

        if ($time->isSameDay($now)) {
            return __('filament-telegram-support-chat::support-chat.time.today');
        }

        if ($time->isSameDay($now->subDay())) {
            return __('filament-telegram-support-chat::support-chat.time.yesterday');
        }

        return $time->year === $now->year ? $time->isoFormat('D MMMM') : $time->isoFormat('D MMMM YYYY');
    }
}
