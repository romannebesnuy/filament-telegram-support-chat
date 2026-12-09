<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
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

    public ?int $selectedId = null;

    public int $activeLimit = self::PAGE_SIZE;

    public int $previousLimit = self::PAGE_SIZE;

    public string $fingerprint = '';

    public function mount(?int $selectedId = null): void
    {
        $this->authorizeAccess();
        $this->selectedId = $selectedId;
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
        $fingerprint = resolve(ConversationListQuery::class)->fingerprint();

        if ($fingerprint === $this->fingerprint) {
            $this->skipRender();

            return;
        }

        $this->fingerprint = $fingerprint;
    }

    public function loadMore(string $section): void
    {
        if ($section === 'active') {
            $this->activeLimit += self::PAGE_SIZE;
        } else {
            $this->previousLimit += self::PAGE_SIZE;
        }
    }

    public function updatedSearch(): void
    {
        $this->activeLimit = self::PAGE_SIZE;
        $this->previousLimit = self::PAGE_SIZE;
    }

    public function render(): View
    {
        $plugin = FilamentTelegramSupportChatPlugin::get();
        $query = resolve(ConversationListQuery::class);
        $this->fingerprint = $query->fingerprint();

        $active = $query->section('active', $this->search, $this->unreadOnly, $plugin->getActiveWindowDays(), $this->activeLimit);
        $previous = $query->section('previous', $this->search, $this->unreadOnly, $plugin->getActiveWindowDays(), $this->previousLimit);

        $hasMoreActive = $active->count() > $this->activeLimit;
        $hasMorePrevious = $previous->count() > $this->previousLimit;
        $active = $active->take($this->activeLimit);
        $previous = $previous->take($this->previousLimit);

        $participants = resolve(ParticipantProvider::class)->findMany(
            array_values($active->concat($previous)->map(fn (Conversation $conversation) => $conversation->participantKey())->all()),
        );

        $bots = resolve(BotProvider::class);
        $botLabels = [];

        foreach ($active->concat($previous)->pluck('bot_key')->unique() as $botKey) {
            $botLabels[$botKey] = $bots->label($botKey);
        }

        /** @var view-string $view */
        $view = 'filament-telegram-support-chat::livewire.conversation-list';

        return view($view, [
            'sections' => [
                'active' => ['conversations' => $active, 'hasMore' => $hasMoreActive],
                'previous' => ['conversations' => $previous, 'hasMore' => $hasMorePrevious],
            ],
            'participants' => $participants,
            'botLabels' => $botLabels,
            'totalUnread' => $query->totalUnreadConversations(),
            'pollSeconds' => $plugin->getListPollSeconds(),
        ]);
    }

    protected function authorizeAccess(): void
    {
        abort_unless(FilamentTelegramSupportChatPlugin::get()->isAuthorized(), 403);
    }
}
