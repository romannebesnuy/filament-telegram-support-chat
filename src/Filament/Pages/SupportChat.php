<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\OpenConversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\ResolveDefaultBot;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\CountsParticipants;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConversationListQuery;
use UnitEnum;

class SupportChat extends Page
{
    public const string BADGE_CACHE_KEY = 'filament-telegram-support-chat.unread-conversations';

    /** How many participants the New chat select lists and searches at once. */
    public const int NEW_CHAT_PARTICIPANT_LIMIT = 50;

    protected string $view = 'filament-telegram-support-chat::pages.support-chat';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    #[Url(as: 'c')]
    public ?int $conversationId = null;

    /** Deep link: `type:id`; opens that participant with the default bot. */
    #[Url(as: 'participant', except: null)]
    public ?string $participant = null;

    public function mount(): void
    {
        if ($this->conversationId !== null && ! Conversation::query()->whereKey($this->conversationId)->exists()) {
            $this->conversationId = null;
        }

        if ($this->conversationId === null && $this->participant !== null) {
            $key = ParticipantKey::parse($this->participant);
            $this->conversationId = $key instanceof ParticipantKey ? $this->openDefaultConversation($key)?->id : null;
        }

        $this->participant = null;
    }

    #[On('ftsc-open-conversation')]
    public function openConversation(int $conversationId): void
    {
        abort_unless(static::canAccess(), 403);

        if (! Conversation::query()->whereKey($conversationId)->exists()) {
            return;
        }

        $this->conversationId = $conversationId;
        $this->dispatch('ftsc-conversation-opened', conversationId: $conversationId);
    }

    #[On('ftsc-close-conversation')]
    public function closeConversation(): void
    {
        $this->conversationId = null;
        $this->dispatch('ftsc-conversation-closed');
    }

    public function newChatAction(): Action
    {
        return Action::make('newChat')
            ->label(__('filament-telegram-support-chat::support-chat.new_chat.label'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->size('sm')
            ->modalHeading(__('filament-telegram-support-chat::support-chat.new_chat.heading'))
            ->modalDescription(__('filament-telegram-support-chat::support-chat.new_chat.description'))
            ->modalSubmitActionLabel(__('filament-telegram-support-chat::support-chat.new_chat.submit'))
            ->modalWidth(Width::Medium)
            ->authorize(fn (): bool => static::canAccess())
            ->schema([
                Select::make('participant')
                    ->label(__('filament-telegram-support-chat::support-chat.new_chat.participant'))
                    ->placeholder(__('filament-telegram-support-chat::support-chat.new_chat.participant_placeholder'))
                    ->helperText(fn (): string => $this->newChatHelperText())
                    ->searchable()
                    ->required()
                    ->live()
                    ->optionsLimit(self::NEW_CHAT_PARTICIPANT_LIMIT)
                    ->options(fn (): array => $this->participantOptions(''))
                    ->getSearchResultsUsing(fn (string $search): array => $this->participantOptions($search))
                    ->getOptionLabelUsing(function (mixed $value): ?string {
                        $key = is_string($value) ? ParticipantKey::parse($value) : null;

                        $participant = $key instanceof ParticipantKey ? resolve(ParticipantProvider::class)->find($key) : null;

                        return $participant instanceof ParticipantData ? $this->participantOptionLabel($participant) : null;
                    })
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        $key = is_string($state) ? ParticipantKey::parse($state) : null;
                        $set('bot', $key instanceof ParticipantKey ? resolve(ResolveDefaultBot::class)->handle($key)?->botKey : null);
                    }),
                Select::make('bot')
                    ->label(__('filament-telegram-support-chat::support-chat.new_chat.bot'))
                    ->required()
                    ->native(false)
                    ->options(fn (Get $get): array => $this->openBotOptions($get('participant')))
                    ->hidden(fn (Get $get): bool => blank($get('participant'))),
            ])
            ->action(function (array $data): void {
                $key = is_string($data['participant'] ?? null) ? ParticipantKey::parse($data['participant']) : null;
                $chat = $key instanceof ParticipantKey ? $this->findOpenChat($key, (string) ($data['bot'] ?? '')) : null;

                if (! $key instanceof ParticipantKey || ! $chat instanceof BotChatData) {
                    return;
                }

                $conversation = resolve(OpenConversation::class)->handle($key, $chat->botKey, $chat->chatId);
                $this->openConversation($conversation->id);
                $this->dispatch('ftsc-conversation-updated');
            });
    }

    #[Override]
    public static function getSlug(?Panel $panel = null): string
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        if ($panel?->hasPlugin(FilamentTelegramSupportChatPlugin::ID)) {
            /** @var FilamentTelegramSupportChatPlugin $plugin */
            $plugin = $panel->getPlugin(FilamentTelegramSupportChatPlugin::ID);

            return $plugin->getSlug();
        }

        return 'support-chat';
    }

    #[Override]
    public static function canAccess(): bool
    {
        return static::plugin()->isAuthorized();
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return static::plugin()->shouldRegisterNavigation();
    }

    #[Override]
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::plugin()->getNavigationGroup();
    }

    #[Override]
    public static function getNavigationSort(): ?int
    {
        return static::plugin()->getNavigationSort();
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.navigation_label');
    }

    /**
     * The number of conversations with unread messages, cached briefly so the
     * sidebar does not query on every page load.
     */
    #[Override]
    public static function getNavigationBadge(): ?string
    {
        $count = Cache::remember(self::BADGE_CACHE_KEY, 15, fn (): int => resolve(ConversationListQuery::class)->totalUnreadConversations());

        return $count > 0 ? (string) $count : null;
    }

    #[Override]
    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return __('filament-telegram-support-chat::support-chat.title');
    }

    #[Override]
    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    #[Override]
    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /**
     * @return array<string>
     */
    #[Override]
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'ftsc-page'];
    }

    protected static function plugin(): FilamentTelegramSupportChatPlugin
    {
        return FilamentTelegramSupportChatPlugin::get();
    }

    protected function openDefaultConversation(ParticipantKey $key): ?Conversation
    {
        $chat = resolve(ResolveDefaultBot::class)->handle($key);

        return $chat instanceof BotChatData ? resolve(OpenConversation::class)->handle($key, $chat->botKey, $chat->chatId) : null;
    }

    /**
     * Participants for the New chat select, keyed by `type:id`, labelled
     * "Name · subtitle".
     *
     * @return array<string, string>
     */
    protected function participantOptions(string $search): array
    {
        $options = [];

        foreach (resolve(ParticipantProvider::class)->search($search, self::NEW_CHAT_PARTICIPANT_LIMIT) as $participant) {
            $options[$participant->key()->toString()] = $this->participantOptionLabel($participant);
        }

        return $options;
    }

    protected function participantOptionLabel(ParticipantData $participant): string
    {
        $subtitle = $participant->subtitle;

        if ($subtitle === null || $subtitle === '') {
            $subtitle = $participant->phone ?? ($participant->username !== null && $participant->username !== '' ? '@'.ltrim($participant->username, '@') : null);
        }

        return $subtitle !== null && $subtitle !== '' ? $participant->name.' · '.$subtitle : $participant->name;
    }

    protected function newChatHelperText(): string
    {
        $text = __('filament-telegram-support-chat::support-chat.new_chat.helper');
        $participants = $this->participantProvider();

        if (! $participants instanceof CountsParticipants) {
            return $text;
        }

        $count = $participants->count();
        $text .= ' '.trans_choice('filament-telegram-support-chat::support-chat.new_chat.available', $count, ['count' => $count]);

        if ($count > self::NEW_CHAT_PARTICIPANT_LIMIT) {
            $text .= ' '.__('filament-telegram-support-chat::support-chat.new_chat.first_listed', ['limit' => self::NEW_CHAT_PARTICIPANT_LIMIT]);
        }

        return $text;
    }

    /**
     * Typed as the contract on purpose: the bound class may or may not also
     * implement CountsParticipants.
     */
    protected function participantProvider(): ParticipantProvider
    {
        return resolve(ParticipantProvider::class);
    }

    /**
     * @return array<string, string>
     */
    protected function openBotOptions(mixed $participant): array
    {
        $key = is_string($participant) ? ParticipantKey::parse($participant) : null;

        if (! $key instanceof ParticipantKey) {
            return [];
        }

        $options = [];

        foreach (resolve(BotProvider::class)->chatsFor($key) as $chat) {
            if (! $chat->isBlocked) {
                $options[$chat->botKey] = $chat->botLabel;
            }
        }

        return $options;
    }

    protected function findOpenChat(ParticipantKey $key, string $botKey): ?BotChatData
    {
        foreach (resolve(BotProvider::class)->chatsFor($key) as $chat) {
            if ($chat->botKey === $botKey && ! $chat->isBlocked) {
                return $chat;
            }
        }

        return null;
    }
}
