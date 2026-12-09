<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Who is typing in a conversation right now, kept briefly in the cache so two
 * staff members do not answer the same person at once.
 */
final class TypingPresence
{
    public const int TTL_SECONDS = 8;

    public static function touch(int $conversationId, int|string $userId, string $name): void
    {
        $key = self::key($conversationId);
        $now = time();
        $typing = self::fresh(Cache::get($key), $now);
        $typing[(string) $userId] = ['name' => mb_substr($name, 0, 80), 'at' => $now];

        Cache::put($key, $typing, self::TTL_SECONDS * 2);
    }

    public static function stop(int $conversationId, int|string $userId): void
    {
        $key = self::key($conversationId);
        $typing = self::fresh(Cache::get($key), time());
        unset($typing[(string) $userId]);

        $typing === [] ? Cache::forget($key) : Cache::put($key, $typing, self::TTL_SECONDS * 2);
    }

    /**
     * @return list<string> names of other staff typing now, sorted
     */
    public static function others(int $conversationId, int|string|null $userId): array
    {
        $typing = self::fresh(Cache::get(self::key($conversationId)), time());
        unset($typing[(string) $userId]);

        $names = array_values(array_map(fn (array $entry): string => $entry['name'], $typing));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * @return array<string, array{name: string, at: int}>
     */
    private static function fresh(mixed $typing, int $now): array
    {
        if (! is_array($typing)) {
            return [];
        }

        $fresh = [];

        foreach ($typing as $userId => $entry) {
            if (is_array($entry) && is_string($entry['name'] ?? null) && is_int($entry['at'] ?? null) && $now - $entry['at'] <= self::TTL_SECONDS) {
                $fresh[(string) $userId] = ['name' => $entry['name'], 'at' => $entry['at']];
            }
        }

        return $fresh;
    }

    private static function key(int $conversationId): string
    {
        return 'filament-telegram-support-chat.typing.'.$conversationId;
    }
}
