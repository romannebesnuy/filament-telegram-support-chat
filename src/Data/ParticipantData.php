<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Data;

/**
 * Display data for a person staff can chat with, supplied by the host app.
 */
final readonly class ParticipantData
{
    /**
     * @param  ?string  $username  Telegram username, stored without the leading `@`.
     * @param  array<string, string>  $details  Extra label => value pairs for the participant preview.
     */
    public function __construct(
        public string $type,
        public string $id,
        public string $name,
        public ?string $subtitle = null,
        public ?string $url = null,
        public ?string $avatarUrl = null,
        public ?string $phone = null,
        public ?string $username = null,
        public array $details = [],
    ) {}

    public function key(): ParticipantKey
    {
        return new ParticipantKey($this->type, $this->id);
    }

    /**
     * A `https://t.me/` link for a valid Telegram username (5-32 letters,
     * digits or underscores), otherwise null.
     */
    public function telegramUrl(): ?string
    {
        $username = ltrim((string) $this->username, '@');

        return preg_match('/^[A-Za-z0-9_]{5,32}$/', $username) === 1 ? 'https://t.me/'.$username : null;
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
