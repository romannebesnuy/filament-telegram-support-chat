<?php

declare(strict_types=1);

namespace Workbench\App\SupportChat;

use Carbon\CarbonImmutable;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\CountsParticipants;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;

/**
 * In-memory people and bots for the workbench demo app. Not used by tests.
 */
final class DemoDirectory implements BotProvider, CountsParticipants, MessageTransport, ParticipantProvider
{
    /** @var array<string, array{0: string, 1: string, 2: list<string>}> */
    public const array PEOPLE = [
        '1' => ['Олена Петренко', '+380 67 111 22 33', ['news', 'events']],
        '2' => ['Ivan Shevchenko', '@ivan_sh', ['news']],
        '3' => ['Miriam Cohen', '+972 52 555 0101', ['events']],
        '4' => ['Андрій Коваль', '@koval', ['news']],
        '5' => ['Sara Levi', '+380 50 765 43 21', ['news', 'events']],
        '6' => ['Давид Гольдман', '@david_g', ['events']],
    ];

    public const array BOTS = ['news' => 'News bot', 'events' => 'Events bot'];

    public function count(): int
    {
        return count(self::PEOPLE);
    }

    public function search(string $term, int $limit = 20): array
    {
        $term = mb_strtolower($term);
        $results = [];

        foreach (array_keys(self::PEOPLE) as $id) {
            $participant = $this->participant((string) $id);

            if (str_contains(mb_strtolower($participant->name.' '.$participant->subtitle), $term)) {
                $results[] = $participant;
            }
        }

        return array_slice($results, 0, $limit);
    }

    public function find(ParticipantKey $key): ?ParticipantData
    {
        return isset(self::PEOPLE[$key->id]) ? $this->participant($key->id) : null;
    }

    public function findMany(array $keys): array
    {
        $found = [];

        foreach ($keys as $key) {
            if (isset(self::PEOPLE[$key->id])) {
                $found[$key->toString()] = $this->participant($key->id);
            }
        }

        return $found;
    }

    public function chatsFor(ParticipantKey $participant): array
    {
        $chats = [];

        foreach (self::PEOPLE[$participant->id][2] ?? [] as $index => $botKey) {
            $chats[] = new BotChatData(
                $botKey,
                self::BOTS[$botKey],
                '10'.$participant->id.$index,
                isBlocked: $participant->id === '6',
                lastSeenAt: CarbonImmutable::now()->subDays($index),
            );
        }

        return $chats;
    }

    public function label(string $botKey): string
    {
        return self::BOTS[$botKey] ?? $botKey;
    }

    public function send(string $botKey, string $chatId, string $text, ?string $replyToMessageId = null): DeliveryResult
    {
        return str_contains($text, 'fail') ? DeliveryResult::failed('Bad Request: chat not found') : DeliveryResult::sent((string) random_int(1000, 9999));
    }

    private function participant(string $id): ParticipantData
    {
        [$name, $subtitle] = self::PEOPLE[$id];
        $isUsername = str_starts_with($subtitle, '@');

        return new ParticipantData(
            'person',
            $id,
            $name,
            $subtitle,
            '/admin',
            phone: $isUsername ? null : $subtitle,
            username: $isUsername ? substr($subtitle, 1) : null,
            details: ['Member since' => '20'.(20 + (int) $id)],
        );
    }
}
