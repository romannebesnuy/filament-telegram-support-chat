<?php

declare(strict_types=1);

use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;

it('round-trips participant keys through their URL form', function (): void {
    $key = new ParticipantKey('App\\Models\\Contact', '42');

    expect(ParticipantKey::parse($key->toString())?->equals($key))->toBeTrue()
        ->and(ParticipantKey::parse('contact'))->toBeNull()
        ->and(ParticipantKey::parse('contact:'))->toBeNull()
        ->and(ParticipantKey::parse(':1'))->toBeNull();
});

it('builds initials for avatars', function (string $name, string $initials): void {
    expect((new ParticipantData('contact', '1', $name))->initials())->toBe($initials);
})->with([
    ['Олена Петренко', 'ОП'],
    ['madonna', 'M'],
    ['  ', '?'],
]);

it('redacts tokens in delivery results', function (): void {
    $result = DeliveryResult::blocked('bot123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw blocked');

    expect($result->status)->toBe(DeliveryStatus::Blocked)
        ->and($result->reason)->toBe('[redacted-token] blocked');
});

it('keeps the contact fields optional', function (): void {
    $participant = new ParticipantData('contact', '1', 'Olena');

    expect($participant->phone)->toBeNull()
        ->and($participant->username)->toBeNull()
        ->and($participant->details)->toBe([])
        ->and($participant->telegramUrl())->toBeNull();
});

it('links valid Telegram usernames only', function (?string $username, ?string $url): void {
    expect((new ParticipantData('contact', '1', 'Olena', username: $username))->telegramUrl())->toBe($url);
})->with([
    'plain' => ['ivan_sh', 'https://t.me/ivan_sh'],
    'leading at' => ['@ivan_sh', 'https://t.me/ivan_sh'],
    'too short' => ['abcd', null],
    'too long' => [str_repeat('a', 33), null],
    'invalid characters' => ['ivan-sh', null],
    'empty' => ['', null],
]);
