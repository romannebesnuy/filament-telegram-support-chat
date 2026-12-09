<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\AddNote;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationTags;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat as SupportChatFacade;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages\SupportChatReports;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Resources\SavedReplies\Pages\ManageSavedReplies;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Resources\SavedReplies\SavedReplyResource;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationList;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationThread;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\SavedReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Tag;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConversationListQuery;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\SupportChatStats;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\TypingPresence;
use RomanNebesnuy\FilamentTelegramSupportChat\Transports\TelegramBotSdkTransport;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->staff = $this->makeUser();
    $this->actingAs($this->staff);

    $this->olena = $this->participants->add('1', 'Olena Petrenko', '+380 67 111 2233');
    $this->bots->addChat($this->olena->key(), 'news', '501');
    $this->conversation = SupportChatFacade::conversationFor($this->olena, 'news', '501');
});

describe('replies to a message', function (): void {
    it('sends a reply to a Telegram message and stores the link', function (): void {
        $inbound = SupportChatFacade::recordInbound($this->olena, 'news', '501', 'When does it start?', 'inbound:1', telegramMessageId: '345');
        $this->transport->willReturn(DeliveryResult::sent('346'));

        $reply = resolve(SendReply::class)->handle($this->conversation, 'At 10:00', $this->staff, replyTo: $inbound)->fresh();

        expect($reply->reply_to_id)->toBe($inbound->id)
            ->and($reply->telegram_message_id)->toBe('346')
            ->and($this->transport->sent[0]['replyTo'])->toBe('345');
    });

    it('ignores a reply target from another conversation or a note', function (): void {
        Queue::fake();
        $other = Message::factory()->create();
        $note = resolve(AddNote::class)->handle($this->conversation, 'Internal', $this->staff);

        expect(resolve(SendReply::class)->handle($this->conversation, 'A', $this->staff, replyTo: $other)->reply_to_id)->toBeNull()
            ->and(resolve(SendReply::class)->handle($this->conversation, 'B', $this->staff, replyTo: $note)->reply_to_id)->toBeNull();
    });

    it('links an inbound reply to the staff message it answers', function (): void {
        $this->transport->willReturn(DeliveryResult::sent('900'));
        $reply = resolve(SendReply::class)->handle($this->conversation, 'Are you coming?', $this->staff);

        $answer = SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Yes', 'inbound:2', telegramMessageId: '901', replyToTelegramMessageId: '900');

        expect($answer->reply_to_id)->toBe($reply->id)
            ->and($answer->telegram_message_id)->toBe('901');
    });

    it('asks Telegram to reply without failing when the message is gone', function (): void {
        expect(json_decode(TelegramBotSdkTransport::replyParameters('42'), true))
            ->toBe(['message_id' => 42, 'allow_sending_without_reply' => true]);
    });

    it('replies from the thread with the reply button', function (): void {
        Queue::fake();
        $inbound = SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Question here');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('data-ftsc-reply="'.$inbound->id.'"')
            ->call('replyTo', $inbound->id)
            ->assertSet('replyToId', $inbound->id)
            ->assertSee('Reply to Olena Petrenko')
            ->set('body', 'Answer')
            ->call('send')
            ->assertSet('replyToId', null)
            ->assertSeeHtml('data-ftsc-quote="'.$inbound->id.'"');

        expect(Message::query()->where('body', 'Answer')->value('reply_to_id'))->toBe($inbound->id);
    });
});

describe('internal notes', function (): void {
    it('stores a note without touching the preview or delivery', function (): void {
        Queue::fake();
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hi');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('setMode', 'note')
            ->set('body', 'She paid in cash')
            ->call('send')
            ->assertSee('Internal note')
            ->assertSee('Note by Staff')
            ->assertSee('She paid in cash');

        $note = Message::query()->where('body', 'She paid in cash')->sole();

        expect($note->direction)->toBe(Direction::Note)
            ->and($note->status)->toBe(DeliveryStatus::Internal)
            ->and($this->conversation->fresh()->last_message_preview)->toBe('Hi');

        Queue::assertNothingPushed();
    });

    it('lets staff write notes in a chat whose bot is blocked', function (): void {
        $this->bots->chats = [];
        $this->bots->addChat($this->olena->key(), 'news', '501', blocked: true);

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSee('This person blocked the bot')
            ->call('setMode', 'note')
            ->assertSeeHtml('<textarea');
    });
});

describe('assignment, status and tags', function (): void {
    it('assigns a conversation only to assignable staff', function (): void {
        $colleague = $this->makeUser('colleague@example.com');

        $component = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('assign', (string) $colleague->getKey());

        expect((string) $this->conversation->fresh()->assigned_to_id)->toBe((string) $colleague->getKey());

        $component->call('assign', '999999');

        expect((string) $this->conversation->fresh()->assigned_to_id)->toBe((string) $colleague->getKey());

        $component->call('assignToMe');

        expect((string) $this->conversation->fresh()->assigned_to_id)->toBe((string) $this->staff->getKey());
    });

    it('resolves, snoozes and reopens on a new message', function (): void {
        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('setStatus', 'snoozed', 'tomorrow');

        $conversation = $this->conversation->fresh();
        expect($conversation->effectiveStatus())->toBe(ConversationStatus::Snoozed)
            ->and($conversation->snoozed_until->isFuture())->toBeTrue();

        resolve(SetConversationStatus::class)->handle($conversation, ConversationStatus::Resolved);
        expect($conversation->fresh()->status)->toBe(ConversationStatus::Resolved)
            ->and($conversation->fresh()->resolved_at)->not->toBeNull();

        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'One more thing');
        expect($conversation->fresh()->status)->toBe(ConversationStatus::Open);
    });

    it('treats a snooze that ran out as open', function (): void {
        resolve(SetConversationStatus::class)->handle($this->conversation, ConversationStatus::Snoozed, now()->addHour());
        $this->travel(2)->hours();

        expect($this->conversation->fresh()->effectiveStatus())->toBe(ConversationStatus::Open)
            ->and(Conversation::query()->whereEffectiveStatus(ConversationStatus::Open)->count())->toBe(1)
            ->and(Conversation::query()->whereEffectiveStatus(ConversationStatus::Snoozed)->count())->toBe(0);
    });

    it('rejects a snooze in the past', function (): void {
        resolve(SetConversationStatus::class)->handle($this->conversation, ConversationStatus::Snoozed, now()->subMinute());
    })->throws(InvalidArgumentException::class);

    it('computes snooze presets', function (): void {
        $now = CarbonImmutable::parse('2026-12-09 15:30'); // Wednesday

        expect(ConversationThread::snoozeUntil('1h', $now)->format('Y-m-d H:i'))->toBe('2026-12-09 16:30')
            ->and(ConversationThread::snoozeUntil('tomorrow', $now)->format('Y-m-d H:i'))->toBe('2026-12-10 09:00')
            ->and(ConversationThread::snoozeUntil('next_week', $now)->format('Y-m-d H:i'))->toBe('2026-12-14 09:00')
            ->and(ConversationThread::snoozeUntil('bogus', $now))->toBeNull();
    });

    it('creates and syncs tags', function (): void {
        $existing = Tag::query()->create(['name' => 'payment']);

        resolve(SetConversationTags::class)->handle($this->conversation, [$existing->id, '  New   tag ', '', (string) $existing->id]);

        expect($this->conversation->tags()->pluck('name')->sort()->values()->all())->toBe(['1', 'New tag', 'payment']);

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('setTags', [$existing->id, null, ['x'], true])
            ->assertSeeHtml('data-ftsc-tag="'.$existing->id.'"');

        expect($this->conversation->tags()->pluck('name')->all())->toBe(['payment']);
    });

    it('filters the list by status, assignee and tag, hiding snoozed chats by default', function (): void {
        $ivan = $this->participants->add('2', 'Ivan Shevchenko', '@ivan');
        $this->bots->addChat($ivan->key(), 'news', '502');
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Olena message');
        $ivanConversation = SupportChatFacade::conversationFor($ivan, 'news', '502');
        SupportChatFacade::recordInbound($ivan, 'news', '502', 'Ivan message');

        resolve(SetConversationStatus::class)->handle($ivanConversation, ConversationStatus::Snoozed, now()->addDay());
        $tag = Tag::query()->create(['name' => 'vip']);
        resolve(SetConversationTags::class)->handle($this->conversation, [$tag->id]);
        $this->conversation->forceFill(['assigned_to_id' => $this->staff->getKey()])->save();

        Livewire::test(ConversationList::class)
            ->assertSee('Olena Petrenko')
            ->assertDontSee('Ivan Shevchenko')
            ->set('status', 'snoozed')
            ->assertSee('Ivan Shevchenko')
            ->assertDontSee('Olena Petrenko')
            ->set('status', '')
            ->set('assignee', 'me')
            ->assertSee('Olena Petrenko')
            ->set('assignee', 'unassigned')
            ->assertDontSee('Olena Petrenko')
            ->set('assignee', '')
            ->set('tagId', (string) $tag->id)
            ->assertSee('Olena Petrenko')
            ->assertSeeHtml('data-ftsc-row-assignee');
    });

    it('resolves and assigns from the list context menu', function (): void {
        Livewire::test(ConversationList::class)
            ->call('toggleResolved', $this->conversation->id)
            ->call('assignToMe', $this->conversation->id);

        $conversation = $this->conversation->fresh();

        expect($conversation->status)->toBe(ConversationStatus::Resolved)
            ->and((string) $conversation->assigned_to_id)->toBe((string) $this->staff->getKey());
    });
});

describe('typing, search and alerts', function (): void {
    it('shows who else is typing', function (): void {
        $colleague = $this->makeUser('colleague@example.com');
        TypingPresence::touch($this->conversation->id, $colleague->getKey(), 'Maria');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSee('Maria is typing');

        TypingPresence::touch($this->conversation->id, $this->staff->getKey(), 'Staff');

        expect(TypingPresence::others($this->conversation->id, $this->staff->getKey()))->toBe(['Maria']);
    });

    it('searches messages in the open chat and loads history back to a result', function (): void {
        $old = SupportChatFacade::recordInbound($this->olena, 'news', '501', 'The invoice number is 4471');

        foreach (range(1, 60) as $i) {
            Message::factory()->for($this->conversation)->create(['body' => 'filler '.$i]);
        }

        $component = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertDontSeeHtml('4471');

        $results = $component->instance()->searchMessages('invoice');

        expect($results)->toHaveCount(1)
            ->and($results[0]['id'])->toBe($old->id)
            ->and($component->instance()->searchMessages('i'))->toBe([]);

        $component->call('jumpTo', $old->id)
            ->assertSee('The invoice number is 4471')
            ->assertDispatched('ftsc-scroll-to-message', messageId: $old->id);
    });

    it('shows a window around a far jump target instead of the whole history', function (): void {
        $old = SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Very first question');

        foreach (range(1, ConversationThread::MAX_WINDOW + 20) as $i) {
            Message::factory()->for($this->conversation)->create(['body' => 'filler '.$i]);
        }

        $component = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('jumpTo', $old->id)
            ->assertSee('Very first question')
            ->assertSee('Show the latest messages')
            ->assertSeeHtml('>filler 40</div>')
            ->assertDontSeeHtml('>filler 41</div>');

        $component->call('showLatest')
            ->assertDontSee('Very first question')
            ->assertSeeHtml('>filler '.(ConversationThread::MAX_WINDOW + 20).'</div>')
            ->assertDontSee('Show the latest messages');
    });

    it('alerts about new messages in unassigned chats and in mine, not in others', function (): void {
        $colleague = $this->makeUser('colleague@example.com');
        $component = Livewire::test(ConversationList::class);

        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Need help');
        $component->call('poll')->assertDispatched('ftsc-alert', count: 1, title: 'Olena Petrenko', body: 'Need help');

        $this->conversation->forceFill(['assigned_to_id' => $colleague->getKey()])->save();
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Still there?');

        expect(resolve(ConversationListQuery::class)->alertableInbound(0, $this->staff->getKey()))->toHaveCount(0)
            ->and(resolve(ConversationListQuery::class)->alertableInbound(0, $colleague->getKey()))->toHaveCount(2);
    });
});

describe('saved replies', function (): void {
    it('fills placeholders', function (): void {
        $reply = new SavedReply(['body' => 'Hi {first_name}! {name}, this is {staff_name}.']);

        expect($reply->renderFor('Olena  Petrenko', 'Maria'))->toBe('Hi Olena! Olena  Petrenko, this is Maria.')
            ->and($reply->renderFor(null, null))->toBe('Hi ! , this is .');
    });

    it('offers saved replies in the composer with the contact name filled in', function (): void {
        SavedReply::factory()->create(['title' => 'Opening hours', 'shortcut' => 'hours', 'body' => 'Hello {first_name}, we are open 9-18.']);

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('data-ftsc-saved-replies-toggle')
            ->assertSee('Type / for saved replies')
            ->assertSee('Hello Olena, we are open 9-18.', false);
    });

    it('manages saved replies on their own page', function (): void {
        $this->get(SavedReplyResource::getUrl())
            ->assertOk()
            ->assertSee('How to use saved replies');

        Livewire::test(ManageSavedReplies::class)
            ->callAction('create', ['title' => 'Address', 'shortcut' => '/Addr', 'body' => 'Kyiv, Main st. 1'])
            ->assertHasNoActionErrors();

        $reply = SavedReply::query()->sole();

        expect($reply->shortcut)->toBe('addr')
            ->and((string) $reply->created_by_id)->toBe((string) $this->staff->getKey());
    });

    it('hides saved replies and reports from staff the plugin does not authorize', function (): void {
        $this->actingAs($this->makeUser('blocked@example.com'));

        $this->get(SavedReplyResource::getUrl())->assertForbidden();
        $this->get(SupportChatReports::getUrl())->assertForbidden();
    });
});

describe('reports', function (): void {
    it('measures response times per staff member', function (): void {
        $start = CarbonImmutable::parse('2026-12-01 10:00');
        $make = fn (Direction $direction, int $minutes, ?int $sender = null): Message => Message::factory()->for($this->conversation)->create([
            'direction' => $direction,
            'status' => match ($direction) {
                Direction::Inbound => DeliveryStatus::Received,
                Direction::Note => DeliveryStatus::Internal,
                default => DeliveryStatus::Sent,
            },
            'sent_by_id' => $sender,
            'created_at' => $start->addMinutes($minutes),
        ]);

        $make(Direction::Inbound, 0);
        $make(Direction::Inbound, 5);
        $make(Direction::Note, 6, $this->staff->getKey());
        $make(Direction::Outbound, 10, $this->staff->getKey());
        $make(Direction::Inbound, 60);
        $make(Direction::Outbound, 180, $this->staff->getKey());

        $report = resolve(SupportChatStats::class)->build($start->subDay(), $start->addDay(), 'UTC');

        expect($report['inbound'])->toBe(3)
            ->and($report['replies'])->toBe(2)
            ->and($report['notes'])->toBe(1)
            ->and($report['responses'])->toBe(2)
            ->and($report['median_response'])->toBe(3900)
            ->and($report['within_hour_percent'])->toBe(50)
            ->and($report['staff'][0]['name'])->toBe('Staff')
            ->and($report['staff'][0]['replies'])->toBe(2)
            ->and($report['bots'][0]['key'])->toBe('news')
            ->and(SupportChatStats::duration(4500))->toBe('1 h 15 min');
    });

    it('renders the reports page for every period', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hi');

        Livewire::test(SupportChatReports::class)
            ->assertOk()
            ->assertSee('Messages received')
            ->call('setPeriod', 7)
            ->assertSet('days', 7)
            ->call('setPeriod', 999)
            ->assertSet('days', 30);
    });
});

it('adds the team inbox schema and removes it on rollback', function (): void {
    expect(Schema::hasColumns('support_chat_messages', ['telegram_message_id', 'reply_to_id']))->toBeTrue()
        ->and(Schema::hasColumns('support_chat_conversations', ['status', 'snoozed_until', 'resolved_at', 'assigned_to_id']))->toBeTrue()
        ->and(Schema::hasTable('support_chat_saved_replies'))->toBeTrue();

    (include __DIR__.'/../../database/migrations/add_team_inbox_to_support_chat_tables.php.stub')->down();

    expect(Schema::hasColumn('support_chat_messages', 'reply_to_id'))->toBeFalse()
        ->and(Schema::hasColumn('support_chat_conversations', 'status'))->toBeFalse()
        ->and(Schema::hasTable('support_chat_tags'))->toBeFalse()
        ->and(Schema::hasTable('support_chat_saved_replies'))->toBeFalse();
});

it('rejects a saved reply shortcut that is already taken', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    SavedReply::factory()->create(['shortcut' => 'hours']);

    Livewire::test(ManageSavedReplies::class)
        ->callAction('create', ['title' => 'Copy', 'shortcut' => '/Hours', 'body' => 'Text'])
        ->assertHasActionErrors(['shortcut']);
});
