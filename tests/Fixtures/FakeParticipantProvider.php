<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;

final class FakeParticipantProvider implements ParticipantProvider
{
    /** @var array<string, ParticipantData> */
    public array $participants = [];

    /**
     * @param  array<string, string>  $details
     */
    public function add(
        string $id,
        string $name,
        ?string $subtitle = null,
        string $type = 'participant',
        ?string $phone = null,
        ?string $username = null,
        array $details = [],
    ): ParticipantData {
        $participant = new ParticipantData(
            $type,
            $id,
            $name,
            $subtitle,
            'https://example.test/participants/'.$id,
            phone: $phone,
            username: $username,
            details: $details,
        );

        return $this->participants[$participant->key()->toString()] = $participant;
    }

    public function search(string $term, int $limit = 20): array
    {
        $term = mb_strtolower($term);

        return array_slice(array_values(array_filter(
            $this->participants,
            fn (ParticipantData $participant): bool => str_contains(mb_strtolower($participant->name.' '.$participant->subtitle), $term),
        )), 0, $limit);
    }

    public function find(ParticipantKey $key): ?ParticipantData
    {
        return $this->participants[$key->toString()] ?? null;
    }

    public function findMany(array $keys): array
    {
        $found = [];

        foreach ($keys as $key) {
            if (isset($this->participants[$key->toString()])) {
                $found[$key->toString()] = $this->participants[$key->toString()];
            }
        }

        return $found;
    }
}
