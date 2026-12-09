<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationUnread;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationHidden;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat as SupportChatFacade;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Jobs\DeliverReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationList;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationThread;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConversationListQuery;
use RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures\FakeCountingParticipantProvider;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->staff = $this->makeUser();
    $this->actingAs($this->staff);

    $this->olena = $this->participants->add('1', 'Olena Petrenko', '+380 67 111 2233');
    $this->bots->addChat($this->olena->key(), 'news', '501', lastSeenAt: CarbonImmutable::now());
    $this->ivan = $this->participants->add('2', 'Ivan Shevchenko', '@ivan');
    $this->bots->addChat($this->ivan->key(), 'news', '502');
});

describe('page', function (): void {
    it('shows the empty state when no conversation is selected', function (): void {
        $this->get(SupportChat::getUrl())
            ->assertOk()
            ->assertSee('Select a conversation');
    });

    it('lets staff collapse the conversation list to a rail', function (): void {
        $this->get(SupportChat::getUrl())
            ->assertOk()
            ->assertSee('data-ftsc-collapse-toggle', false)
            ->assertSee('Collapse list')
            ->assertSee("mountAction('newChat')", false);
    });

    it('opens a participant deep link with their default bot', function (): void {
        Livewire::withQueryParams(['participant' => $this->olena->key()->toString()])
            ->test(SupportChat::class)
            ->assertSet('conversationId', Conversation::query()->where('participant_id', '1')->value('id'))
            ->assertSet('participant', null);
    });

    it('ignores an unknown conversation id in the URL', function (): void {
        Livewire::withQueryParams(['c' => 999])
            ->test(SupportChat::class)
            ->assertSet('conversationId', null);
    });

    it('lists the first participants before anything is typed', function (): void {
        Livewire::test(SupportChat::class)
            ->mountAction('newChat')
            ->assertFormFieldExists('participant', fn (Select $field): bool => $field->getOptions() === [
                'participant:1' => 'Olena Petrenko · +380 67 111 2233',
                'participant:2' => 'Ivan Shevchenko · @ivan',
            ]);
    });

    it('explains the new chat list without a total when the provider cannot count', function (): void {
        Livewire::test(SupportChat::class)
            ->mountAction('newChat')
            ->assertMountedActionModalSee('The list shows people who have written to one of your bots.')
            ->assertMountedActionModalSee('Search by name, phone or @username.')
            ->assertMountedActionModalDontSee('contacts available');
    });

    it('shows how many participants are available when the provider counts them', function (): void {
        $this->app->instance(ParticipantProvider::class, new FakeCountingParticipantProvider($this->participants, 120));

        Livewire::test(SupportChat::class)
            ->mountAction('newChat')
            ->assertMountedActionModalSee('120 contacts available. The first 50 are listed.');
    });

    it('uses Ukrainian plural forms for the participant total', function (): void {
        app()->setLocale('uk');
        $this->app->instance(ParticipantProvider::class, new FakeCountingParticipantProvider($this->participants, 22));

        Livewire::test(SupportChat::class)
            ->mountAction('newChat')
            ->assertMountedActionModalSee('Доступно 22 контакти.')
            ->assertMountedActionModalDontSee('У списку перші');
    });

    it('starts a new chat with the default bot preselected', function (): void {
        Livewire::test(SupportChat::class)
            ->mountAction('newChat')
            ->fillForm(['participant' => $this->olena->key()->toString()])
            ->assertSchemaStateSet(['bot' => 'news'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSet('conversationId', Conversation::query()->where('participant_id', '1')->value('id'));
    });

    it('clears the selection when going back to the list', function (): void {
        Livewire::withQueryParams(['participant' => $this->olena->key()->toString()])
            ->test(SupportChat::class)
            ->call('closeConversation')
            ->assertSet('conversationId', null)
            ->assertDispatched('ftsc-conversation-closed');
    });

    it('shows conversations with unread messages in the navigation badge', function (): void {
        Cache::forget(SupportChat::BADGE_CACHE_KEY);
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'hi');

        expect(SupportChat::getNavigationBadge())->toBe('1');
    });
});

describe('conversation list', function (): void {
    it('opens a right-click menu with unread, favorite and hide actions', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hello');

        Livewire::test(ConversationList::class)
            ->assertSeeHtml('x-on:contextmenu.prevent="openMenu($event, $el)"')
            ->assertSeeHtml('data-ftsc-context-menu')
            ->assertSeeHtml('data-ftsc-menu-unread')
            ->assertSeeHtml('data-ftsc-menu-favorite')
            ->assertSeeHtml('data-ftsc-menu-hide')
            ->assertSeeHtml('data-ftsc-unread="1"');
    });

    it('marks a read conversation as unread for everyone until it is read again', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hello');
        $conversation = Conversation::query()->sole();
        resolve(MarkConversationRead::class)->handle($conversation, $this->staff);
        $query = resolve(ConversationListQuery::class);

        expect($query->totalUnreadConversations())->toBe(0);

        Livewire::test(ConversationList::class)
            ->call('markUnread', $conversation->id)
            ->assertSeeHtml('data-ftsc-marked-unread')
            ->set('unreadOnly', true)
            ->assertSee('Olena Petrenko');

        expect($conversation->refresh()->marked_unread_at)->not->toBeNull()
            ->and($query->totalUnreadConversations())->toBe(1);

        Livewire::test(ConversationList::class)
            ->call('markRead', $conversation->id)
            ->assertDontSeeHtml('data-ftsc-marked-unread');

        expect($conversation->refresh()->marked_unread_at)->toBeNull()
            ->and($query->totalUnreadConversations())->toBe(0);
    });

    it('clears the unread mark when someone opens the conversation', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hello');
        $conversation = Conversation::query()->sole();
        resolve(MarkConversationRead::class)->handle($conversation, $this->staff);
        resolve(MarkConversationUnread::class)->handle($conversation->refresh());

        Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
            ->call('markRead')
            ->assertDispatched('ftsc-conversation-updated');

        expect($conversation->refresh()->marked_unread_at)->toBeNull();
    });

    it('closes the open conversation when it is marked unread', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hello');
        $conversation = Conversation::query()->sole();

        Livewire::test(ConversationList::class, ['selectedId' => $conversation->id])
            ->call('markUnread', $conversation->id)
            ->assertSet('selectedId', null)
            ->assertDispatched('ftsc-close-conversation');
    });

    it('shows filters as a panel of list items behind a filter button', function (): void {
        $this->bots->addChat($this->olena->key(), 'events', '601');
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'News');
        SupportChatFacade::recordInbound($this->olena, 'events', '601', 'Events');

        Livewire::test(ConversationList::class)
            ->assertSeeHtml('data-ftsc-filter-toggle')
            ->assertSeeHtml('data-ftsc-filter-panel')
            ->assertSeeHtml('data-ftsc-unread-only')
            ->assertSeeHtml('data-ftsc-show-hidden')
            ->assertSeeHtml('data-ftsc-bot-filter=""')
            ->assertDontSeeHtml('data-ftsc-filter-count')
            ->set('unreadOnly', true)
            ->set('botKey', 'events')
            ->assertSeeHtml('data-ftsc-filter-count>2</span>')
            ->assertSeeHtml('data-ftsc-filter-clear')
            ->call('resetFilters')
            ->assertSet('unreadOnly', false)
            ->assertSet('botKey', '')
            ->assertDontSeeHtml('data-ftsc-filter-count');
    });

    it('moves a favorite conversation into its own section for everyone', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Olena writes');
        SupportChatFacade::recordInbound($this->ivan, 'news', '502', 'Ivan writes');
        $ivanConversation = Conversation::query()->where('participant_id', '2')->sole();

        Livewire::test(ConversationList::class)
            ->assertDontSee('Favorites')
            ->call('toggleFavorite', $ivanConversation->id)
            ->assertSeeInOrder(['Favorites', 'Ivan Shevchenko', 'Active', 'Olena Petrenko'])
            ->assertSeeHtml('aria-pressed="true"');

        expect($ivanConversation->refresh()->pinned_at)->not->toBeNull();

        $this->actingAs($this->makeUser('colleague@example.com'));

        Livewire::test(ConversationList::class)->assertSeeInOrder(['Favorites', 'Ivan Shevchenko']);

        Livewire::test(ConversationList::class)->call('toggleFavorite', $ivanConversation->id);

        expect($ivanConversation->refresh()->pinned_at)->toBeNull();
    });

    it('hides a conversation until staff ask to see hidden ones', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Olena writes');
        $conversation = Conversation::query()->sole();

        Livewire::test(ConversationList::class)
            ->assertSee('Olena Petrenko')
            ->call('toggleHidden', $conversation->id)
            ->assertDontSee('Olena Petrenko')
            ->set('showHidden', true)
            ->assertSee('Olena Petrenko')
            ->assertSee('Hidden')
            ->assertSee('Show chat in the list again');

        expect(resolve(ConversationListQuery::class)->totalUnreadConversations())->toBe(0);
    });

    it('shows a hidden conversation again when the person writes', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'First');
        $conversation = Conversation::query()->sole();
        resolve(SetConversationHidden::class)->handle($conversation, true);

        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Are you there?');

        expect($conversation->refresh()->hidden_at)->toBeNull();
    });

    it('shows unread counts on the avatars for the collapsed rail', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Hello');

        Livewire::test(ConversationList::class)
            ->assertSeeHtml('ftsc-row-avatar-badge')
            ->assertSeeHtml('title="'.$this->olena->name.'"');
    });

    it('offers a way back to hidden filters from the collapsed rail', function (): void {
        Livewire::test(ConversationList::class)
            ->assertDontSeeHtml('ftsc-collapsed-filter')
            ->set('unreadOnly', true)
            ->assertSeeHtml('ftsc-collapsed-filter')
            ->assertSeeHtml("\$dispatch('ftsc-expand-list')");
    });

    it('splits conversations into Active and Previous', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Recent question');
        SupportChatFacade::recordInbound($this->ivan, 'news', '502', 'Old message', at: CarbonImmutable::now()->subDays(30));
        $old = Conversation::query()->where('participant_id', '2')->sole();
        $old->forceFill(['staff_read_message_id' => $old->messages()->max('id')])->save();

        Livewire::test(ConversationList::class)
            ->assertSeeInOrder(['Active', 'Olena Petrenko', 'Recent question', 'Previous', 'Ivan Shevchenko', 'Old message']);
    });

    it('keeps an old unread conversation in Active', function (): void {
        SupportChatFacade::recordInbound($this->ivan, 'news', '502', 'Still waiting', at: CarbonImmutable::now()->subDays(30));

        Livewire::test(ConversationList::class)
            ->assertSeeInOrder(['Active', 'Ivan Shevchenko'])
            ->assertDontSee('Previous');
    });

    it('searches by phone through the participant provider', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');
        SupportChatFacade::recordInbound($this->ivan, 'news', '502', 'two');

        Livewire::test(ConversationList::class)
            ->set('search', '111 2233')
            ->assertSee('Olena Petrenko')
            ->assertDontSee('Ivan Shevchenko');
    });

    it('shows a nothing-found state', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');

        Livewire::test(ConversationList::class)
            ->set('search', 'zzz')
            ->assertSee('Nothing found.');
    });

    it('filters conversations by bot', function (): void {
        $this->bots->addChat($this->ivan->key(), 'events', '602');
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'news question');
        SupportChatFacade::recordInbound($this->ivan, 'events', '602', 'events question');

        Livewire::test(ConversationList::class)
            ->assertSeeHtml('data-ftsc-bot-filter')
            ->assertSeeInOrder(['All bots', 'Events bot', 'News bot'])
            ->set('botKey', 'events')
            ->assertSee('events question')
            ->assertDontSee('news question');
    });

    it('hides the bot filter when every conversation uses one bot', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');

        Livewire::test(ConversationList::class)
            ->assertDontSeeHtml('data-ftsc-bot-filter')
            ->set('botKey', 'news')
            ->assertSee('one');
    });

    it('ignores an unknown bot filter', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');

        Livewire::withQueryParams(['bot' => 'gone'])
            ->test(ConversationList::class)
            ->assertSee('one');
    });

    it('shows a nothing-found state when the bot filter matches nothing', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');
        SupportChatFacade::recordInbound($this->ivan, 'events', '602', 'two');

        Livewire::test(ConversationList::class)
            ->set('botKey', 'events')
            ->set('search', 'one')
            ->assertSee('Nothing found.');
    });

    it('prefixes our own last message with You', function (): void {
        Queue::fake();
        $conversation = SupportChatFacade::conversationFor($this->olena, 'news', '501');

        Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
            ->set('body', 'See you Sunday')
            ->call('send');

        Livewire::test(ConversationList::class)->assertSeeInOrder(['You:', 'See you Sunday']);
    });

    it('skips rendering when nothing changed', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');

        $component = Livewire::test(ConversationList::class);
        $component->call('loadMore', 'active');
        expect($component->effects['html'] ?? null)->not->toBeNull();

        $component->call('poll');
        expect($component->effects['html'] ?? null)->toBeNull();
    });

    it('re-renders when a new message arrives', function (): void {
        $component = Livewire::test(ConversationList::class);
        $this->travel(2)->seconds();
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Brand new');

        $component->call('poll')->assertSee('Brand new');
    });

    it('announces the selected conversation', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'one');
        $id = Conversation::query()->value('id');

        Livewire::test(ConversationList::class)
            ->call('select', $id)
            ->assertSet('selectedId', $id)
            ->assertDispatched('ftsc-open-conversation', conversationId: $id);
    });
});

describe('conversation thread', function (): void {
    beforeEach(function (): void {
        $this->conversation = SupportChatFacade::conversationFor($this->olena, 'news', '501');
    });

    it('shows messages escaped, grouped by day and with a New messages divider', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', '<b>hi</b> https://example.com');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('&lt;b&gt;hi&lt;/b&gt;')
            ->assertSeeHtml('href="https://example.com"')
            ->assertSee('Today')
            ->assertSee('New messages');
    });

    it('marks the conversation read when asked by a visible tab', function (): void {
        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'hello');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('markRead')
            ->assertDispatched('ftsc-conversation-updated');

        expect($this->conversation->fresh()->unreadCount())->toBe(0)
            ->and((string) $this->conversation->fresh()->staff_read_by_id)->toBe((string) $this->staff->getKey());
    });

    it('sends a reply and queues its delivery', function (): void {
        Queue::fake();

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->set('body', 'Thanks, see you on Sunday')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('body', '')
            ->assertDispatched('ftsc-sent')
            ->assertSee('Thanks, see you on Sunday')
            ->assertSee('Staff');

        Queue::assertPushed(DeliverReply::class);
    });

    it('keeps showing the subtitle when no contact fields are given', function (): void {
        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('class="ftsc-thread-subtitle"')
            ->assertSee('+380 67 111 2233')
            ->assertDontSeeHtml('href="tel:');
    });

    it('shows the phone and Telegram username with copy buttons', function (): void {
        $this->participants->add('1', 'Olena Petrenko', '+380 67 111 2233', phone: '+380 67 111 2233', username: 'olena_p');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('href="tel:+380671112233"')
            ->assertSeeHtml('href="https://t.me/olena_p"')
            ->assertSee('@olena_p')
            ->assertSeeHtml('aria-label="Copy name"')
            ->assertSeeHtml('aria-label="Copy phone number"')
            ->assertSeeHtml('aria-label="Copy username"')
            ->assertDontSeeHtml('class="ftsc-thread-subtitle"');
    });

    it('does not link an invalid Telegram username', function (): void {
        $this->participants->add('1', 'Olena Petrenko', username: 'bad-name');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSee('@bad-name')
            ->assertDontSeeHtml('https://t.me/');
    });

    it('previews the participant with their bot chats and details', function (): void {
        $this->participants->add('1', 'Olena Petrenko', phone: '+380 67 111 2233', username: 'olena_p', details: ['City' => 'Kyiv', 'Member since' => '2021']);
        $this->bots->addChat($this->olena->key(), 'events', '601', blocked: true);

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('aria-label="Quick view"')
            ->assertSeeInOrder(['Bot chats', 'News bot', 'Last seen', 'Events bot', 'Blocked'])
            ->assertSeeInOrder(['City', 'Kyiv', 'Member since', '2021'])
            ->assertSee('Open full profile')
            ->assertSeeHtml('href="https://example.test/participants/1"');
    });

    it('shows a validation error for an empty reply', function (): void {
        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->set('body', '   ')
            ->call('send')
            ->assertHasErrors('body');

        expect(Message::query()->count())->toBe(0);
    });

    it('appends only new messages when polling', function (): void {
        $component = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id]);

        $component->call('poll');
        expect($component->effects['html'] ?? null)->toBeNull();

        SupportChatFacade::recordInbound($this->olena, 'news', '501', 'Are you there?');

        $component->call('poll')
            ->assertSee('Are you there?')
            ->assertDispatched('ftsc-new-inbound', count: 1);
    });

    it('updates a pending reply when its delivery status changes', function (): void {
        Queue::fake();
        $component = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->set('body', 'Hello')
            ->call('send');

        Message::query()->update(['status' => DeliveryStatus::Failed->value, 'failure_reason' => 'Bad Request: chat not found']);

        $component->call('poll')
            ->assertSee('Bad Request: chat not found')
            ->assertSee('Retry');
    });

    it('shows which staff member sent a reply below the group', function (): void {
        $colleague = $this->makeUser('colleague@example.com');
        $colleague->forceFill(['name' => 'Maria Colleague'])->save();

        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'first', 'sent_by_id' => $colleague->getKey()]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'second', 'sent_by_id' => $colleague->getKey()]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'third', 'sent_by_id' => $this->staff->getKey()]);

        $html = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeInOrder(['first', 'second', 'Sent by Maria Colleague', 'third', 'Sent by Staff'])
            ->html();

        expect(substr_count($html, 'Sent by Maria Colleague'))->toBe(1);
    });

    it('retries a failed reply', function (): void {
        $failed = Message::factory()->for($this->conversation)->outbound(DeliveryStatus::Failed)->create();
        $this->transport->willReturn(DeliveryResult::sent('1'));

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('retry', $failed->id);

        expect($failed->fresh()->status)->toBe(DeliveryStatus::Sent);
    });

    it('disables the composer for a blocked chat', function (): void {
        $this->bots->chats = [];
        $this->bots->addChat($this->olena->key(), 'news', '501', blocked: true);

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSee('This person blocked the bot')
            ->assertDontSeeHtml('<textarea');
    });

    it('loads older messages page by page', function (): void {
        foreach (range(1, 55) as $i) {
            Message::factory()->for($this->conversation)->create(['body' => 'msg-'.$i]);
        }

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertDontSeeHtml('>msg-5</div>')
            ->assertSeeHtml('>msg-6</div>')
            ->assertSee('Load older messages')
            ->call('loadOlder')
            ->assertSeeHtml('>msg-1</div>')
            ->assertSeeHtml('>msg-55</div>')
            ->assertDontSee('Load older messages');
    });

    it('shows a bot select even when the participant uses one bot', function (): void {
        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('data-ftsc-bot-select')
            ->assertSee('Send via')
            ->assertSee('News bot');
    });

    it('lists a blocked bot as disabled and refuses to switch to it', function (): void {
        $this->bots->addChat($this->olena->key(), 'events', '601', blocked: true);

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtmlInOrder(['value="events"', 'disabled', 'Events bot (blocked)'])
            ->call('switchBot', 'events')
            ->assertNotDispatched('ftsc-open-conversation');

        expect(Conversation::query()->where('bot_key', 'events')->exists())->toBeFalse();
    });

    it('switches to another bot chat of the same participant', function (): void {
        $this->bots->addChat($this->olena->key(), 'events', '601');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSee('Events bot')
            ->call('switchBot', 'events')
            ->assertDispatched('ftsc-open-conversation');

        expect(Conversation::query()->where('bot_key', 'events')->where('participant_id', '1')->exists())->toBeTrue();
    });

    it('forbids users the authorize callback rejects', function (): void {
        $this->actingAs($this->makeUser('blocked@example.com'));

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])->assertForbidden();
    });
});
