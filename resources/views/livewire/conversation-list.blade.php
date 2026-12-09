@php
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\SupportChatRenderHook;
    use RomanNebesnuy\FilamentTelegramSupportChat\Support\RelativeTime;
    use Filament\Support\Facades\FilamentView;
@endphp

<div class="ftsc-component">
<div
    class="ftsc-list"
    x-data="{ timer: null }"
    x-init="timer = setInterval(() => { if (! document.hidden) $wire.poll() }, {{ $pollSeconds * 1000 }})"
    x-on:remove="clearInterval(timer)"
>
    <span
        hidden
        wire:key="ftsc-title-{{ $totalUnread }}"
        x-init="document.title = ({{ $totalUnread }} > 0 ? '({{ $totalUnread }}) ' : '') + document.title.replace(/^\(\d+\)\s/, '')"
    ></span>

    <div class="ftsc-list-toolbar">
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="ftsc-search">
            <x-filament::input
                type="search"
                wire:model.live.debounce.350ms="search"
                :placeholder="__('filament-telegram-support-chat::support-chat.list.search')"
                autocomplete="off"
            />
        </x-filament::input.wrapper>

        <div class="ftsc-filters">
            <label class="ftsc-filter">
                <x-filament::input.checkbox wire:model.live="unreadOnly" />
                <span>{{ __('filament-telegram-support-chat::support-chat.list.unread_only') }}</span>
            </label>

            <label class="ftsc-filter">
                <x-filament::input.checkbox wire:model.live="showHidden" data-ftsc-show-hidden />
                <span>{{ __('filament-telegram-support-chat::support-chat.list.show_hidden') }}</span>
            </label>

            @if ($botFilterOptions !== [])
                <x-filament::input.wrapper class="ftsc-bot-filter">
                    <x-filament::input.select
                        wire:model.live="botKey"
                        data-ftsc-bot-filter
                        aria-label="{{ __('filament-telegram-support-chat::support-chat.list.bot_filter') }}"
                        title="{{ __('filament-telegram-support-chat::support-chat.list.bot_filter') }}"
                    >
                        <option value="">{{ __('filament-telegram-support-chat::support-chat.list.all_bots') }}</option>
                        @foreach ($botFilterOptions as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            @endif
        </div>
    </div>

    @if ($isFiltered)
        <button
            type="button"
            class="ftsc-icon-button ftsc-collapsed-filter"
            x-on:click="$dispatch('ftsc-expand-list')"
            title="{{ __('filament-telegram-support-chat::support-chat.list.filters_on') }}"
            aria-label="{{ __('filament-telegram-support-chat::support-chat.list.filters_on') }}"
        >
            <x-filament::icon icon="heroicon-m-funnel" class="ftsc-icon" />
        </button>
    @endif

    <div class="ftsc-list-scroll">
        @if ($sections['active']['conversations']->isEmpty() && $sections['previous']['conversations']->isEmpty())
            <div class="ftsc-empty ftsc-empty-compact">
                <p class="ftsc-empty-text">
                    {{ $isFiltered
                        ? __('filament-telegram-support-chat::support-chat.empty.nothing_found')
                        : __('filament-telegram-support-chat::support-chat.empty.no_conversations') }}
                </p>
            </div>
        @endif

        @foreach ($sections as $sectionKey => $section)
            @continue($section['conversations']->isEmpty())

            <h2 class="ftsc-section-title">{{ __('filament-telegram-support-chat::support-chat.list.'.$sectionKey) }}</h2>

            <ul class="ftsc-rows" role="list">
                @foreach ($section['conversations'] as $conversation)
                    @php
                        $participant = $participants[$conversation->participantKey()->toString()] ?? null;
                        $unread = (int) $conversation->unread_count;
                    @endphp

                    @php
                        $isFavorite = $conversation->pinned_at !== null;
                        $isHidden = $conversation->hidden_at !== null;
                    @endphp

                    <li
                        wire:key="ftsc-row-{{ $conversation->id }}-{{ $conversation->updated_at?->getTimestamp() }}-{{ $unread }}"
                        @class(['ftsc-row-item', 'is-favorite' => $isFavorite, 'is-hidden' => $isHidden])
                    >
                        <button
                            type="button"
                            wire:click="select({{ $conversation->id }})"
                            @class(['ftsc-row', 'is-selected' => $selectedId === $conversation->id, 'is-unread' => $unread > 0])
                            title="{{ $participant?->name ?? __('filament-telegram-support-chat::support-chat.list.unknown_participant') }}"
                        >
                            <span class="ftsc-row-avatar">
                                <x-filament-telegram-support-chat::avatar :participant="$participant" />
                                @if ($unread > 0)
                                    <span class="ftsc-row-avatar-badge" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
                                @endif
                            </span>

                            <span class="ftsc-row-main">
                                <span class="ftsc-row-line">
                                    <span class="ftsc-row-name" dir="auto">{{ $participant?->name ?? __('filament-telegram-support-chat::support-chat.list.unknown_participant') }}</span>
                                    {{ FilamentView::renderHook(SupportChatRenderHook::ListRowAfterName, scopes: ['conversation' => $conversation]) }}
                                    @if ($conversation->last_message_at)
                                        <time class="ftsc-row-time" datetime="{{ $conversation->last_message_at->toIso8601String() }}" title="{{ $conversation->last_message_at->setTimezone(config('app.timezone'))->format('d.m.Y H:i') }}">
                                            {{ RelativeTime::short($conversation->last_message_at) }}
                                        </time>
                                    @endif
                                </span>
                                <span class="ftsc-row-line">
                                    <span class="ftsc-row-preview" dir="auto">
                                        @if ($conversation->last_message_direction === Direction::Outbound)
                                            <span class="ftsc-you">{{ __('filament-telegram-support-chat::support-chat.list.you') }}</span>
                                        @endif
                                        {{ $conversation->last_message_preview ?? __('filament-telegram-support-chat::support-chat.list.no_messages') }}
                                    </span>
                                    @if ($unread > 0)
                                        <span class="ftsc-unread-pill" aria-label="{{ trans_choice('filament-telegram-support-chat::support-chat.list.unread_count', $unread, ['count' => $unread]) }}">{{ $unread > 99 ? '99+' : $unread }}</span>
                                    @endif
                                </span>
                                <span class="ftsc-row-badges">
                                    <span class="ftsc-bot-badge">{{ $botLabels[$conversation->bot_key] ?? $conversation->bot_key }}</span>
                                    @if ($isHidden)
                                        <span class="ftsc-bot-badge ftsc-hidden-badge">{{ __('filament-telegram-support-chat::support-chat.list.hidden') }}</span>
                                    @endif
                                </span>
                            </span>
                        </button>

                        <span class="ftsc-row-actions">
                            <button
                                type="button"
                                wire:click="toggleFavorite({{ $conversation->id }})"
                                @class(['ftsc-row-action', 'is-active' => $isFavorite])
                                data-ftsc-favorite="{{ $conversation->id }}"
                                title="{{ $isFavorite ? __('filament-telegram-support-chat::support-chat.list.remove_favorite') : __('filament-telegram-support-chat::support-chat.list.add_favorite') }}"
                                aria-label="{{ $isFavorite ? __('filament-telegram-support-chat::support-chat.list.remove_favorite') : __('filament-telegram-support-chat::support-chat.list.add_favorite') }}"
                                aria-pressed="{{ $isFavorite ? 'true' : 'false' }}"
                            >
                                <x-filament::icon :icon="$isFavorite ? 'heroicon-s-star' : 'heroicon-o-star'" class="ftsc-icon-sm" />
                            </button>
                            <button
                                type="button"
                                wire:click="toggleHidden({{ $conversation->id }})"
                                class="ftsc-row-action"
                                data-ftsc-hide="{{ $conversation->id }}"
                                title="{{ $isHidden ? __('filament-telegram-support-chat::support-chat.list.unhide') : __('filament-telegram-support-chat::support-chat.list.hide') }}"
                                aria-label="{{ $isHidden ? __('filament-telegram-support-chat::support-chat.list.unhide') : __('filament-telegram-support-chat::support-chat.list.hide') }}"
                            >
                                <x-filament::icon :icon="$isHidden ? 'heroicon-o-eye' : 'heroicon-o-eye-slash'" class="ftsc-icon-sm" />
                            </button>
                        </span>
                    </li>
                @endforeach
            </ul>

            @if ($section['hasMore'])
                <button type="button" class="ftsc-load-more" wire:click="loadMore('{{ $sectionKey }}')">
                    {{ __('filament-telegram-support-chat::support-chat.list.load_more') }}
                </button>
            @endif
        @endforeach
    </div>
</div>
</div>
