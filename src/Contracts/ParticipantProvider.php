<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;

/**
 * Tells the plugin who staff can chat with. Implemented by the host app.
 */
interface ParticipantProvider
{
    /**
     * Participants matching a name, phone or username, limited to those who
     * have at least one bot chat staff could write to.
     *
     * @return list<ParticipantData>
     */
    public function search(string $term, int $limit = 20): array;

    public function find(ParticipantKey $key): ?ParticipantData;

    /**
     * @param  list<ParticipantKey>  $keys
     * @return array<string, ParticipantData> keyed by ParticipantKey::toString()
     */
    public function findMany(array $keys): array;
}
