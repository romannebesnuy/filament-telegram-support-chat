<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\CountsParticipants;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;

final readonly class FakeCountingParticipantProvider implements CountsParticipants, ParticipantProvider
{
    public function __construct(
        private FakeParticipantProvider $participants,
        private int $total,
    ) {}

    public function count(): int
    {
        return $this->total;
    }

    public function search(string $term, int $limit = 20): array
    {
        return $this->participants->search($term, $limit);
    }

    public function find(ParticipantKey $key): ?ParticipantData
    {
        return $this->participants->find($key);
    }

    public function findMany(array $keys): array
    {
        return $this->participants->findMany($keys);
    }
}
