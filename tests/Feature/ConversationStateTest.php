<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\ResolveDefaultBot;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

beforeEach(function (): void {
    $this->participant = new ParticipantKey('contact', '7');
});

describe('default bot', function (): void {
    it('prefers the bot the participant last wrote to', function (): void {
        $this->bots->addChat($this->participant, 'registration', '1', lastSeenAt: CarbonImmutable::now());
        $this->bots->addChat($this->participant, 'news', '2', lastSeenAt: CarbonImmutable::now()->subMonth());

        SupportChat::recordInbound($this->participant, 'registration', '1', 'old', at: CarbonImmutable::now()->subWeek());
        SupportChat::recordInbound($this->participant, 'news', '2', 'latest', at: CarbonImmutable::now()->subDay());

        expect(resolve(ResolveDefaultBot::class)->handle($this->participant)?->botKey)->toBe('news');
    });

    it('falls back to the most recently seen chat when the participant never wrote', function (): void {
        $this->bots->addChat($this->participant, 'a', '1', lastSeenAt: CarbonImmutable::now()->subDay());
        $this->bots->addChat($this->participant, 'b', '2', lastSeenAt: CarbonImmutable::now()->subMonth());

        expect(resolve(ResolveDefaultBot::class)->handle($this->participant)?->botKey)->toBe('a');
    });

    it('skips a blocked chat even if the participant last wrote there', function (): void {
        $this->bots->addChat($this->participant, 'news', '2', blocked: true);
        $this->bots->addChat($this->participant, 'events', '3', lastSeenAt: CarbonImmutable::now()->subYear());

        SupportChat::recordInbound($this->participant, 'news', '2', 'hi');

        expect(resolve(ResolveDefaultBot::class)->handle($this->participant)?->botKey)->toBe('events');
    });

    it('returns null when every chat is blocked', function (): void {
        $this->bots->addChat($this->participant, 'news', '2', blocked: true);

        expect(resolve(ResolveDefaultBot::class)->handle($this->participant))->toBeNull();
    });
});

describe('read pointer', function (): void {
    it('marks the conversation read and reports what was read', function (): void {
        Event::fake([ConversationRead::class]);
        $staff = $this->makeUser();

        SupportChat::recordInbound($this->participant, 'news', '2', 'one');
        $last = SupportChat::recordInbound($this->participant, 'news', '2', 'two');
        $conversation = Conversation::query()->sole();

        expect($conversation->unreadCount())->toBe(2)
            ->and(resolve(MarkConversationRead::class)->handle($conversation, $staff))->toBeTrue();

        $conversation = Conversation::query()->withUnreadCount()->sole();

        expect($conversation->unread_count)->toBe(0)
            ->and($conversation->staff_read_message_id)->toBe($last->id)
            ->and((string) $conversation->staff_read_by_id)->toBe((string) $staff->getKey());

        Event::assertDispatched(ConversationRead::class, fn (ConversationRead $event): bool => $event->readUpToMessageId === $last->id
            && $event->previousReadMessageId === null);
    });

    it('does nothing when there is nothing new to read', function (): void {
        Event::fake([ConversationRead::class]);
        SupportChat::recordInbound($this->participant, 'news', '2', 'one');
        $conversation = Conversation::query()->sole();

        resolve(MarkConversationRead::class)->handle($conversation);

        expect(resolve(MarkConversationRead::class)->handle($conversation->fresh()))->toBeFalse();
        Event::assertDispatchedTimes(ConversationRead::class, 1);
    });

    it('never moves the pointer backwards', function (): void {
        SupportChat::recordInbound($this->participant, 'news', '2', 'one');
        $conversation = Conversation::query()->sole();
        $conversation->forceFill(['staff_read_message_id' => 999])->save();

        expect(resolve(MarkConversationRead::class)->handle($conversation))->toBeFalse()
            ->and($conversation->fresh()->staff_read_message_id)->toBe(999);
    });

    it('counts unread per conversation in one query', function (): void {
        SupportChat::recordInbound($this->participant, 'news', '2', 'one');
        SupportChat::recordInbound($this->participant, 'news', '2', 'two');
        SupportChat::recordInbound(new ParticipantKey('contact', '8'), 'news', '3', 'three');

        $counts = Conversation::query()->withUnreadCount()->pluck('unread_count', 'participant_id')->all();

        expect($counts)->toBe(['7' => 2, '8' => 1]);
    });
});

describe('active conversation window', function (): void {
    beforeEach(function (): void {
        Queue::fake();
        $this->bots->addChat($this->participant, 'news', '2');
        $this->bots->addChat($this->participant, 'events', '3');
        $this->conversation = SupportChat::conversationFor($this->participant, 'news', '2');
    });

    it('is active right after a staff reply', function (): void {
        resolve(SendReply::class)->handle($this->conversation, 'Hello');

        expect(SupportChat::isConversationActive($this->participant, 'news', 24))->toBeTrue();
    });

    it('is not active once the window has passed', function (): void {
        resolve(SendReply::class)->handle($this->conversation, 'Hello');
        $this->travel(25)->hours();

        expect(SupportChat::isConversationActive($this->participant, 'news', 24))->toBeFalse();
    });

    it('does not silence another bot', function (): void {
        resolve(SendReply::class)->handle($this->conversation, 'Hello');

        expect(SupportChat::isConversationActive($this->participant, 'events', 24))->toBeFalse();
    });

    it('is never active with a zero window', function (): void {
        resolve(SendReply::class)->handle($this->conversation, 'Hello');

        expect(SupportChat::isConversationActive($this->participant, 'news', 0))->toBeFalse();
    });

    it('is not active when only the participant wrote', function (): void {
        SupportChat::recordInbound($this->participant, 'news', '2', 'hi');

        expect(SupportChat::isConversationActive($this->participant, 'news', 24))->toBeFalse();
    });
});
