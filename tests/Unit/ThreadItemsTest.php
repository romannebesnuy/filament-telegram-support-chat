<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\RelativeTime;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ThreadItems;

function threadMessage(int $id, string $at, Direction $direction = Direction::Inbound, ?int $sentBy = null): Message
{
    $message = new Message;
    $message->forceFill([
        'id' => $id,
        'direction' => $direction,
        'status' => $direction === Direction::Inbound ? DeliveryStatus::Received : DeliveryStatus::Sent,
        'body' => 'm'.$id,
        'sent_by_id' => $sentBy,
        'created_at' => CarbonImmutable::parse($at, 'UTC'),
    ]);

    return $message;
}

function itemTypes(array $items): array
{
    return array_map(fn (array $item): string => $item['type'] === 'message' ? $item['key'] : $item['type'].':'.($item['label'] ?? ''), $items);
}

beforeEach(function (): void {
    config()->set('app.timezone', 'UTC');
    $this->now = CarbonImmutable::parse('2026-12-09 12:00', 'UTC');
});

it('adds day separators labelled Yesterday and Today', function (): void {
    $items = ThreadItems::build([
        threadMessage(1, '2026-12-08 10:00'),
        threadMessage(2, '2026-12-09 09:00'),
    ], readPointer: 2, now: $this->now);

    expect(itemTypes($items))->toBe(['day:Yesterday', 'msg-1', 'day:Today', 'msg-2']);
});

it('groups messages from the same side within five minutes', function (): void {
    $items = ThreadItems::build([
        threadMessage(1, '2026-12-09 09:00'),
        threadMessage(2, '2026-12-09 09:04'),
        threadMessage(3, '2026-12-09 09:20'),
        threadMessage(4, '2026-12-09 09:21', Direction::Outbound, 5),
        threadMessage(5, '2026-12-09 09:22', Direction::Outbound, 6),
    ], readPointer: 5, now: $this->now);

    $groups = array_map(
        fn (array $item): array => [$item['key'], $item['firstInGroup'], $item['lastInGroup']],
        array_values(array_filter($items, fn (array $item): bool => $item['type'] === 'message')),
    );

    expect($groups)->toBe([
        ['msg-1', true, false],
        ['msg-2', false, true],
        ['msg-3', true, true],
        ['msg-4', true, true],
        ['msg-5', true, true],
    ]);
});

it('places a New messages divider before the first unread inbound message', function (): void {
    $items = ThreadItems::build([
        threadMessage(1, '2026-12-09 09:00'),
        threadMessage(2, '2026-12-09 09:01', Direction::Outbound, 1),
        threadMessage(3, '2026-12-09 09:02'),
        threadMessage(4, '2026-12-09 09:03'),
    ], readPointer: 1, now: $this->now);

    expect(itemTypes($items))->toBe(['day:Today', 'msg-1', 'msg-2', 'unread:', 'msg-3', 'msg-4']);
});

it('formats list times compactly', function (string $at, string $expected): void {
    expect(RelativeTime::short(CarbonImmutable::parse($at, 'UTC'), $this->now, 'UTC'))->toBe($expected);
})->with([
    'today' => ['2026-12-09 08:05', '08:05'],
    'yesterday' => ['2026-12-08 23:00', 'Yesterday'],
    'this week' => ['2026-12-05 10:00', 'Sa'],
    'this year' => ['2026-03-01 10:00', '1 Mar'],
    'older' => ['2025-03-01 10:00', '01.03.2025'],
]);
