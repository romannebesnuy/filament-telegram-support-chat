<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Data;

/**
 * Display data for a person staff can chat with, supplied by the host app.
 */
final readonly class ParticipantData
{
    public function __construct(
        public string $type,
        public string $id,
        public string $name,
        public ?string $subtitle = null,
        public ?string $url = null,
        public ?string $avatarUrl = null,
    ) {}

    public function key(): ParticipantKey
    {
        return new ParticipantKey($this->type, $this->id);
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = '';

        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }
}
