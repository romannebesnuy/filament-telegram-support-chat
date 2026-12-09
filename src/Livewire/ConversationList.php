<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\AssignConversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationUnread;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationFavorite;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationHidden;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Tag;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConversationListQuery;

/**
 * Left pane: Active and Previous conversations with search and unread badges.
 */
class ConversationList extends Component
{
    public const int PAGE_SIZE = 50;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'unread', except: false)]
    public bool $unreadOnly = false;

    #[Url(as: 'bot', except: '')]
    public string $botKey = '';

    #[Url(as: 'hidden', except: false)]
    public bool $showHidden = false;

    /** '' (everything but snoozed), 'open', 'snoozed' or 'resolved'. */
    #[Url(as: 'status', except: '')]
    public string $status = '';

    /** '', 'me' or 'unassigned'. */
    #[Url(as: 'assignee', except: '')]
    public string $assignee = '';

    #[Url(as: 'tag', except: '')]
    public string $tagId = '';

    /** Newest inbound message id already alerted about. */
    #[Locked]
    public int $alertAfterId = 0;

    public ?int $selectedId = null;

    public int $favoritesLimit = self::PAGE_SIZE;

    public int $activeLimit = self::PAGE_SIZE;

    public int $previousLimit = self::PAGE_SIZE;

    public string $fingerprint = '';

    public function mount(?int $selectedId = null): void
    {
        $this->authorizeAccess();
        $this->selectedId = $selectedId;
        $this->alertAfterId = resolve(ConversationListQuery::class)->latestInboundId();
    }

    public function select(int $conversationId): void
    {
        $this->authorizeAccess();

        if (! Conversation::query()->whereKey($conversationId)->exists()) {
            return;
        }

        $this->selectedId = $conversationId;
        $this->dispatch('ftsc-open-conversation', conversationId: $conversationId);
    }

    #[On('ftsc-conversation-opened')]
    public function markSelected(int $conversationId): void
    {
        $this->selectedId = $conversationId;
    }

    #[On('ftsc-conversation-closed')]
    public function clearSelection(): void
    {
        $this->selectedId = null;
    }

    #[On('ftsc-conversation-updated')]
    public function refreshList(): void
    {
        $this->fingerprint = '';
    }

    public function poll(): void
    {
        $this->authorizeAccess();
        $this->dispatchAlerts();
        $fingerprint = resolve(ConversationListQuery::class)->fingerprint();

        if ($fingerprint === $this->fingerprint) {
            $this->skipRender();

            return;
        }

        $this->fingerprint = $fingerprint;
    }

    public function toggleFavorite(int $conversationId): void
    {
        $this->authorizeAccess();
        $conversation = Conversation::query()->find($conversationId);

        if ($conversation instanceof Conversation) {
            resolve(SetConversationFavorite::class)->handle($conversation, $conversation->pinned_at === null);
        }
    }

    public function toggleHidden(int $conversationId): void
    {
        $this->authorizeAccess();
        $conversation = Conversation::query()->find($conversationId);

        if ($conversation instanceof Conversation) {
            resolve(SetConversationHidden::class)->handle($conversation, $conversation->hidden_at === null);
        }
    }

    public function markUnread(int $conversationId): void
    {
        $this->authorizeAccess();
        $conversation = Conversation::query()->find($conversationId);

        if (! $conversation instanceof Conversation) {
            return;
        }

        resolve(MarkConversationUnread::class)->handle($conversation);
        Cache::forget(SupportChat::BADGE_CACHE_KEY);

        // An open conversation would mark itself read again, so close it, as Telegram does.
        if ($this->selectedId === $conversationId) {
            $this->selectedId = null;
            $this->dispatch('ftsc-close-conversation');
        }
    }

    public function markRead(int $conversationId): void
    {
        $this->authorizeAccess();
        $conversation = Conversation::query()->find($conversationId);

        if ($conversation instanceof Conversation && resolve(MarkConversationRead::class)->handle($conversation, auth()->user())) {
            Cache::forget(SupportChat::BADGE_CACHE_KEY);
        }
    }

    public function assignToMe(int $conversationId): void
    {
        $this->authorizeAccess();
        $conversation = Conversation::query()->find($conversationId);
        $userId = auth()->user()?->getAuthIdentifier();

        if ($conversation instanceof Conversation && $userId !== null && array_key_exists((string) $userId, FilamentTelegramSupportChatPlugin::get()->getAssignableUsers())) {
            resolve(AssignConversation::class)->handle($conversation, (string) $conversation->assigned_to_id === (string) $userId ? null : $userId);
            $this->dispatch('ftsc-conversation-updated');
        }
    }

    public function toggleResolved(int $conversationId): void
    {
        $this->authorizeAccess();
        $conversation = Conversation::query()->find($conversationId);

        if ($conversation instanceof Conversation) {
            $status = $conversation->effectiveStatus() === ConversationStatus::Resolved ? ConversationStatus::Open : ConversationStatus::Resolved;
            resolve(SetConversationStatus::class)->handle($conversation, $status);
            $this->dispatch('ftsc-conversation-updated');
        }
    }

    public function loadMore(string $section): void
    {
        if ($section === 'favorites') {
            $this->favoritesLimit += self::PAGE_SIZE;
        } elseif ($section === 'active') {
            $this->activeLimit += self::PAGE_SIZE;
        } else {
            $this->previousLimit += self::PAGE_SIZE;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetLimits();
    }

    public function updatedBotKey(): void
    {
        $this->resetLimits();
    }

    public function render(): View
    {
        $plugin = FilamentTelegramSupportChatPlugin::get();
        $query = resolve(ConversationListQuery::class);
        $this->fingerprint = $query->fingerprint();

        $botKeys = $query->botKeys();
        $botKey = in_array($this->botKey, $botKeys, true) ? $this->botKey : null;

        $status = ConversationStatus::tryFrom($this->status);
        $assignee = in_array($this->assignee, ['me', 'unassigned'], true) ? $this->assignee : null;
        $tags = Tag::query()->orderBy('name')->get(['id', 'name', 'color']);
        $tagId = ctype_digit($this->tagId) && $tags->contains('id', (int) $this->tagId) ? (int) $this->tagId : null;
        $userId = auth()->user()?->getAuthIdentifier();
        $filters = [$botKey, $this->showHidden, $status, $assignee, $userId, $tagId];

        $favorites = $query->section('favorites', $this->search, $this->unreadOnly, $plugin->getActiveWindowDays(), $this->favoritesLimit, ...$filters);
        $active = $query->section('active', $this->search, $this->unreadOnly, $plugin->getActiveWindowDays(), $this->activeLimit, ...$filters);
        $previous = $query->section('previous', $this->search, $this->unreadOnly, $plugin->getActiveWindowDays(), $this->previousLimit, ...$filters);

        $hasMoreFavorites = $favorites->count() > $this->favoritesLimit;
        $favorites = $favorites->take($this->favoritesLimit);
        $hasMoreActive = $active->count() > $this->activeLimit;
        $hasMorePrevious = $previous->count() > $this->previousLimit;
        $active = $active->take($this->activeLimit);
        $previous = $previous->take($this->previousLimit);

        $participants = resolve(ParticipantProvider::class)->findMany(
            array_values($favorites->concat($active)->concat($previous)->map(fn (Conversation $conversation) => $conversation->participantKey())->all()),
        );

        $bots = resolve(BotProvider::class);
        $botLabels = [];

        foreach ($favorites->concat($active)->concat($previous)->pluck('bot_key')->concat($botKeys)->unique() as $key) {
            $botLabels[$key] = $bots->label($key);
        }

        $botFilterOptions = [];

        foreach ($botKeys as $key) {
            $botFilterOptions[$key] = $botLabels[$key];
        }

        asort($botFilterOptions, SORT_NATURAL | SORT_FLAG_CASE);

        /** @var view-string $view */
        $view = 'filament-telegram-support-chat::livewire.conversation-list';

        return view($view, [
            'sections' => [
                'favorites' => ['conversations' => $favorites, 'hasMore' => $hasMoreFavorites],
                'active' => ['conversations' => $active, 'hasMore' => $hasMoreActive],
                'previous' => ['conversations' => $previous, 'hasMore' => $hasMorePrevious],
            ],
            'participants' => $participants,
            'botLabels' => $botLabels,
            'botFilterOptions' => count($botFilterOptions) > 1 ? $botFilterOptions : [],
            'isFiltered' => filled($this->search) || $this->unreadOnly || $botKey !== null || $status !== null || $assignee !== null || $tagId !== null,
            'activeFilterCount' => (int) $this->unreadOnly + (int) $this->showHidden + (int) ($botKey !== null) + (int) ($status !== null) + (int) ($assignee !== null) + (int) ($tagId !== null),
            'tags' => $tags,
            'currentUserId' => $userId === null ? null : (string) $userId,
            'totalUnread' => $query->totalUnreadConversations(),
            'pollSeconds' => $plugin->getListPollSeconds(),
        ]);
    }

    public function resetFilters(): void
    {
        $this->unreadOnly = false;
        $this->showHidden = false;
        $this->botKey = '';
        $this->status = '';
        $this->assignee = '';
        $this->tagId = '';
        $this->resetLimits();
    }

    public function updatedShowHidden(): void
    {
        $this->resetLimits();
    }

    public function updatedStatus(): void
    {
        $this->resetLimits();
    }

    public function updatedAssignee(): void
    {
        $this->resetLimits();
    }

    public function updatedTagId(): void
    {
        $this->resetLimits();
    }

    /**
     * Tells the browser about new inbound messages this staff member should
     * hear about; the browser decides whether to chime or notify.
     */
    protected function dispatchAlerts(): void
    {
        $query = resolve(ConversationListQuery::class);
        $messages = $query->alertableInbound($this->alertAfterId, auth()->user()?->getAuthIdentifier());

        if ($messages->isEmpty()) {
            $latest = $query->latestInboundId();
            $this->alertAfterId = max($this->alertAfterId, $latest);

            return;
        }

        $this->alertAfterId = (int) $messages->max('id');
        /** @var Message $newest */
        $newest = $messages->first();
        $participant = resolve(ParticipantProvider::class)->find($newest->conversation->participantKey());

        $this->dispatch(
            'ftsc-alert',
            count: $messages->count(),
            conversationId: $newest->conversation_id,
            title: $participant->name ?? __('filament-telegram-support-chat::support-chat.list.unknown_participant'),
            body: Conversation::previewOf($newest->body),
        );
    }

    protected function resetLimits(): void
    {
        $this->favoritesLimit = self::PAGE_SIZE;
        $this->activeLimit = self::PAGE_SIZE;
        $this->previousLimit = self::PAGE_SIZE;
    }

    protected function authorizeAccess(): void
    {
        abort_unless(FilamentTelegramSupportChatPlugin::get()->isAuthorized(), 403);
    }
}
