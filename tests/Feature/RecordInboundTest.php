<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\InboundRecorded;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->participant = new ParticipantKey('contact', '7');
});

it('creates a conversation and stores the message', function (): void {
    Event::fake([InboundRecorded::class]);

    $message = SupportChat::recordInbound($this->participant, 'news', '555', "Hello\nthere", '101');

    $conversation = Conversation::query()->sole();

    expect($message->direction)->toBe(Direction::Inbound)
        ->and($message->status)->toBe(DeliveryStatus::Received)
        ->and($conversation->participant_type)->toBe('contact')
        ->and($conversation->participant_id)->toBe('7')
        ->and($conversation->bot_key)->toBe('news')
        ->and($conversation->chat_id)->toBe('555')
        ->and($conversation->last_message_preview)->toBe('Hello there')
        ->and($conversation->last_message_direction)->toBe(Direction::Inbound)
        ->and($conversation->last_inbound_at)->not->toBeNull()
        ->and($conversation->unreadCount())->toBe(1);

    Event::assertDispatched(InboundRecorded::class);
});

it('keeps one conversation per participant and bot', function (): void {
    SupportChat::recordInbound($this->participant, 'news', '555', 'one');
    SupportChat::recordInbound($this->participant, 'news', '555', 'two');
    SupportChat::recordInbound($this->participant, 'events', '556', 'three');

    expect(Conversation::query()->count())->toBe(2)
        ->and(Conversation::query()->where('bot_key', 'news')->sole()->messages()->count())->toBe(2);
});

it('ignores a re-delivered message with the same external id', function (): void {
    Event::fake([InboundRecorded::class]);

    $first = SupportChat::recordInbound($this->participant, 'news', '555', 'hi', '42');
    $second = SupportChat::recordInbound($this->participant, 'news', '555', 'hi', '42');

    expect($second->is($first))->toBeTrue()
        ->and(Conversation::query()->sole()->messages()->count())->toBe(1);

    Event::assertDispatchedTimes(InboundRecorded::class, 1);
});

it('accepts an Eloquent model as the participant', function (): void {
    $user = User::query()->forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'x']);

    SupportChat::recordInbound($user, 'news', '555', 'hi');

    expect(Conversation::query()->sole()->participantKey()->equals(ParticipantKey::fromModel($user)))->toBeTrue();
});

it('does not move the summary backwards when backfilling an older message', function (): void {
    SupportChat::recordInbound($this->participant, 'news', '555', 'newer', at: CarbonImmutable::parse('2026-12-01 10:00'));
    SupportChat::recordInbound($this->participant, 'news', '555', 'older', at: CarbonImmutable::parse('2026-11-01 10:00'));

    $conversation = Conversation::query()->sole();

    expect($conversation->last_message_preview)->toBe('newer')
        ->and($conversation->last_message_at->toDateString())->toBe('2026-12-01')
        ->and($conversation->messages()->orderBy('created_at')->first()->body)->toBe('older');
});

it('updates the chat id when the participant writes from a new chat', function (): void {
    SupportChat::recordInbound($this->participant, 'news', '555', 'hi');
    SupportChat::recordInbound($this->participant, 'news', '999', 'again');

    expect(Conversation::query()->sole()->chat_id)->toBe('999');
});
