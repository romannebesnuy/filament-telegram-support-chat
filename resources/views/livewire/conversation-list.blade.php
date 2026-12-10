@php
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\SupportChatRenderHook;
    use RomanNebesnuy\FilamentTelegramSupportChat\Support\RelativeTime;
    use Filament\Support\Facades\FilamentView;
@endphp

<div class="ftsc-component">
<div
    class="ftsc-list"
    x-data="{
        timer: null,
        filtersOpen: false,
        menu: { open: false, x: 0, y: 0, id: null, favorite: false, hidden: false, unread: false, mine: false, resolved: false },
        alertsOn: localStorage.getItem('ftsc-alerts') === '1',
        async toggleAlerts() {
            if (! this.alertsOn && 'Notification' in window && Notification.permission === 'default') {
                await Notification.requestPermission()
            }
            this.alertsOn = ! this.alertsOn
            localStorage.setItem('ftsc-alerts', this.alertsOn ? '1' : '0')
        },
        chime() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)()
                const osc = ctx.createOscillator()
                const gain = ctx.createGain()
                osc.frequency.value = 880
                gain.gain.setValueAtTime(0.08, ctx.currentTime)
                gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.25)
                osc.connect(gain).connect(ctx.destination)
                osc.start()
                osc.stop(ctx.currentTime + 0.25)
            } catch (e) {}
        },
        alert(detail) {
            if (! this.alertsOn) return
            const watching = ! document.hidden && $wire.selectedId === detail.conversationId
            if (watching) return
            this.chime()
            if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                const notification = new Notification(detail.title, { body: detail.body, tag: 'ftsc-' + detail.conversationId })
                notification.onclick = () => { window.focus(); $wire.select(detail.conversationId); notification.close() }
            }
        },
        openMenu(event, row) {
            const rect = row.getBoundingClientRect()
            const fromKeyboard = event.clientX === 0 && event.clientY === 0
            this.menu = {
                open: true,
                x: fromKeyboard ? rect.left + 24 : event.clientX,
                y: fromKeyboard ? rect.top + rect.height / 2 : event.clientY,
                id: Number(row.dataset.ftscId),
                favorite: row.dataset.ftscFavorite === '1',
                hidden: row.dataset.ftscHidden === '1',
                unread: row.dataset.ftscUnread === '1',
                mine: row.dataset.ftscMine === '1',
                resolved: row.dataset.ftscResolved === '1',
            }
            this.$nextTick(() => {
                const panel = this.$refs.menu
                const { width, height } = panel.getBoundingClientRect()
                this.menu.x = Math.min(this.menu.x, window.innerWidth - width - 8)
                this.menu.y = Math.min(this.menu.y, window.innerHeight - height - 8)
                panel.querySelector('button')?.focus()
            })
        },
        closeMenu() {
            this.menu.open = false
        },
        run(method) {
            const id = this.menu.id
            this.closeMenu()
            $wire.call(method, id)
        },
    }"
    x-on:keydown.escape.window="closeMenu()"
    x-on:scroll.window.passive="closeMenu()"
    x-on:resize.window="closeMenu()"
    x-init="timer = setInterval(() => { if (! document.hidden) $wire.poll() }, {{ $pollSeconds * 1000 }})"
    x-on:remove="clearInterval(timer)"
    x-on:ftsc-alert.window="alert($event.detail)"
>
    <span
        hidden
        wire:key="ftsc-title-{{ $totalUnread }}"
        x-init="document.title = ({{ $totalUnread }} > 0 ? '({{ $totalUnread }}) ' : '') + document.title.replace(/^\(\d+\)\s/, '')"
    ></span>

    <div class="ftsc-list-toolbar">
        <div class="ftsc-search-row">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="ftsc-search">
                <x-filament::input
                    type="search"
                    wire:model.live.debounce.350ms="search"
                    :placeholder="__('filament-telegram-support-chat::support-chat.list.search')"
                    autocomplete="off"
                />
            </x-filament::input.wrapper>

            <button
                type="button"
                class="ftsc-icon-button ftsc-filter-toggle"
                x-on:click="filtersOpen = ! filtersOpen"
                x-bind:class="{ 'is-open': filtersOpen }"
                x-bind:aria-expanded="filtersOpen ? 'true' : 'false'"
                aria-controls="ftsc-filter-panel"
                data-ftsc-filter-toggle
                title="{{ __('filament-telegram-support-chat::support-chat.list.filters') }}"
                aria-label="{{ __('filament-telegram-support-chat::support-chat.list.filters') }}"
            >
                <x-filament::icon icon="heroicon-o-funnel" class="ftsc-icon" />
                @if ($activeFilterCount > 0)
                    <span class="ftsc-filter-count" data-ftsc-filter-count>{{ $activeFilterCount }}</span>
                @endif
            </button>

            <button
                type="button"
                class="ftsc-icon-button ftsc-alerts-toggle"
                x-on:click="toggleAlerts()"
                x-bind:class="{ 'is-open': alertsOn }"
                x-bind:aria-pressed="alertsOn ? 'true' : 'false'"
                x-bind:title="alertsOn ? @js(__('filament-telegram-support-chat::support-chat.list.alerts_on')) : @js(__('filament-telegram-support-chat::support-chat.list.alerts_off'))"
                aria-label="{{ __('filament-telegram-support-chat::support-chat.list.alerts') }}"
                data-ftsc-alerts-toggle
            >
                <x-filament::icon icon="heroicon-o-bell-alert" class="ftsc-icon" x-show="alertsOn" />
                <x-filament::icon icon="heroicon-o-bell-slash" class="ftsc-icon" x-show="! alertsOn" />
            </button>
        </div>

        <div id="ftsc-filter-panel" class="ftsc-filter-panel" x-show="filtersOpen" x-cloak x-transition.opacity.duration.150ms data-ftsc-filter-panel>
            <label class="ftsc-filter-item">
                <x-filament::icon icon="heroicon-o-envelope" class="ftsc-icon-sm ftsc-filter-icon" />
                <span class="ftsc-filter-label">{{ __('filament-telegram-support-chat::support-chat.list.unread_only') }}</span>
                <input type="checkbox" class="ftsc-filter-check" wire:model.live="unreadOnly" data-ftsc-unread-only />
            </label>

            <label class="ftsc-filter-item">
                <x-filament::icon icon="heroicon-o-eye-slash" class="ftsc-icon-sm ftsc-filter-icon" />
                <span class="ftsc-filter-label">{{ __('filament-telegram-support-chat::support-chat.list.show_hidden') }}</span>
                <input type="checkbox" class="ftsc-filter-check" wire:model.live="showHidden" data-ftsc-show-hidden />
            </label>

            <p class="ftsc-filter-group" id="ftsc-filter-status">{{ __('filament-telegram-support-chat::support-chat.list.status_filter') }}</p>
            <div role="radiogroup" aria-labelledby="ftsc-filter-status">
                @foreach (['' => ['heroicon-o-inbox-stack', __('filament-telegram-support-chat::support-chat.list.status_any')]] + collect(ConversationStatus::cases())->mapWithKeys(fn (ConversationStatus $case): array => [$case->value => [$case->getIcon(), $case->getLabel()]])->all() as $value => [$icon, $label])
                    <label class="ftsc-filter-item">
                        <x-filament::icon :icon="$icon" class="ftsc-icon-sm ftsc-filter-icon" />
                        <span class="ftsc-filter-label">{{ $label }}</span>
                        <input type="radio" class="ftsc-filter-check is-radio" name="ftsc-status-filter" value="{{ $value }}" wire:model.live="status" data-ftsc-status-filter="{{ $value }}" />
                    </label>
                @endforeach
            </div>

            <p class="ftsc-filter-group" id="ftsc-filter-assignee">{{ __('filament-telegram-support-chat::support-chat.list.assignee_filter') }}</p>
            <div role="radiogroup" aria-labelledby="ftsc-filter-assignee">
                @foreach (['' => ['heroicon-o-users', __('filament-telegram-support-chat::support-chat.list.assignee_any')], 'me' => ['heroicon-o-user', __('filament-telegram-support-chat::support-chat.list.assignee_me')], 'unassigned' => ['heroicon-o-user-minus', __('filament-telegram-support-chat::support-chat.list.assignee_none')]] as $value => [$icon, $label])
                    <label class="ftsc-filter-item">
                        <x-filament::icon :icon="$icon" class="ftsc-icon-sm ftsc-filter-icon" />
                        <span class="ftsc-filter-label">{{ $label }}</span>
                        <input type="radio" class="ftsc-filter-check is-radio" name="ftsc-assignee-filter" value="{{ $value }}" wire:model.live="assignee" data-ftsc-assignee-filter="{{ $value }}" />
                    </label>
                @endforeach
            </div>

            @if ($tags->isNotEmpty())
                <p class="ftsc-filter-group" id="ftsc-filter-tags">{{ __('filament-telegram-support-chat::support-chat.list.tag_filter') }}</p>
                <div role="radiogroup" aria-labelledby="ftsc-filter-tags">
                    <label class="ftsc-filter-item">
                        <x-filament::icon icon="heroicon-o-tag" class="ftsc-icon-sm ftsc-filter-icon" />
                        <span class="ftsc-filter-label">{{ __('filament-telegram-support-chat::support-chat.list.all_tags') }}</span>
                        <input type="radio" class="ftsc-filter-check is-radio" name="ftsc-tag-filter" value="" wire:model.live="tagId" data-ftsc-tag-filter="" />
                    </label>
                    @foreach ($tags as $tag)
                        <label class="ftsc-filter-item">
                            <span @class(['ftsc-tag-dot', 'ftsc-filter-icon', 'is-'.$tag->color])></span>
                            <span class="ftsc-filter-label">{{ $tag->name }}</span>
                            <input type="radio" class="ftsc-filter-check is-radio" name="ftsc-tag-filter" value="{{ $tag->id }}" wire:model.live="tagId" data-ftsc-tag-filter="{{ $tag->id }}" />
                        </label>
                    @endforeach
                </div>
            @endif

            @if ($botFilterOptions !== [])
                <p class="ftsc-filter-group" id="ftsc-filter-bots">{{ __('filament-telegram-support-chat::support-chat.list.bot_filter') }}</p>

                <div role="radiogroup" aria-labelledby="ftsc-filter-bots">
                    @foreach (['' => __('filament-telegram-support-chat::support-chat.list.all_bots')] + $botFilterOptions as $key => $label)
                        <label class="ftsc-filter-item">
                            <x-filament::icon :icon="$key === '' ? 'heroicon-o-squares-2x2' : 'heroicon-o-paper-airplane'" class="ftsc-icon-sm ftsc-filter-icon" />
                            <span class="ftsc-filter-label">{{ $label }}</span>
                            <input type="radio" class="ftsc-filter-check is-radio" name="ftsc-bot-filter" value="{{ $key }}" wire:model.live="botKey" data-ftsc-bot-filter="{{ $key }}" />
                        </label>
                    @endforeach
                </div>
            @endif

            @if ($activeFilterCount > 0)
                <button type="button" class="ftsc-filter-clear" wire:click="resetFilters" data-ftsc-filter-clear>
                    {{ __('filament-telegram-support-chat::support-chat.list.clear_filters') }}
                </button>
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

    <div class="ftsc-list-scroll" x-on:scroll.passive="closeMenu()">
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
                        $isMarkedUnread = $conversation->marked_unread_at !== null;
                        $isUnread = $unread > 0 || $isMarkedUnread;
                        $rowStatus = $conversation->effectiveStatus();
                        $isMine = $currentUserId !== null && (string) $conversation->assigned_to_id === $currentUserId;
                        $assigneeName = $conversation->assignee?->getAttribute('name');
                    @endphp

                    <li
                        wire:key="ftsc-row-{{ $conversation->id }}-{{ $conversation->updated_at?->getTimestamp() }}-{{ $unread }}"
                        @class(['ftsc-row-item', 'is-favorite' => $isFavorite, 'is-hidden' => $isHidden])
                        data-ftsc-id="{{ $conversation->id }}"
                        data-ftsc-favorite="{{ $isFavorite ? '1' : '0' }}"
                        data-ftsc-hidden="{{ $isHidden ? '1' : '0' }}"
                        data-ftsc-unread="{{ $isUnread ? '1' : '0' }}"
                        data-ftsc-mine="{{ $isMine ? '1' : '0' }}"
                        data-ftsc-resolved="{{ $rowStatus === ConversationStatus::Resolved ? '1' : '0' }}"
                        x-on:contextmenu.prevent="openMenu($event, $el)"
                    >
                        <button
                            type="button"
                            wire:click="select({{ $conversation->id }})"
                            @class(['ftsc-row', 'is-selected' => $selectedId === $conversation->id, 'is-unread' => $isUnread])
                            title="{{ $participant?->name ?? __('filament-telegram-support-chat::support-chat.list.unknown_participant') }}"
                        >
                            <span class="ftsc-row-avatar">
                                <x-filament-telegram-support-chat::avatar :participant="$participant" />
                                @if ($unread > 0)
                                    <span class="ftsc-row-avatar-badge" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
                                @elseif ($isMarkedUnread)
                                    <span class="ftsc-row-avatar-badge is-dot" aria-hidden="true"></span>
                                @endif
                            </span>

                            <span class="ftsc-row-main">
                                <span class="ftsc-row-line">
                                    <span class="ftsc-row-name" dir="auto">{{ $participant?->name ?? __('filament-telegram-support-chat::support-chat.list.unknown_participant') }}</span>
                                    {{ FilamentView::renderHook(SupportChatRenderHook::ListRowAfterName, scopes: ['conversation' => $conversation]) }}
                                    @if ($conversation->last_message_at)
                                        <time class="ftsc-row-time" datetime="{{ $conversation->last_message_at->toIso8601String() }}" title="{{ $conversation->last_message_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m.Y H:i') }}">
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
                                    @elseif ($isMarkedUnread)
                                        <span class="ftsc-unread-pill is-dot" data-ftsc-marked-unread title="{{ __('filament-telegram-support-chat::support-chat.list.marked_unread') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.list.marked_unread') }}"></span>
                                    @endif
                                </span>
                                <span class="ftsc-row-badges">
                                    <span class="ftsc-bot-badge">{{ $botLabels[$conversation->bot_key] ?? $conversation->bot_key }}</span>
                                    @if ($isHidden)
                                        <span class="ftsc-bot-badge ftsc-hidden-badge">{{ __('filament-telegram-support-chat::support-chat.list.hidden') }}</span>
                                    @endif
                                    @if ($rowStatus !== ConversationStatus::Open)
                                        <span @class(['ftsc-bot-badge', 'ftsc-status-badge', 'is-'.$rowStatus->value]) data-ftsc-row-status="{{ $rowStatus->value }}">
                                            <x-filament::icon :icon="$rowStatus->getIcon()" class="ftsc-icon-xs" />
                                            {{ $rowStatus->getLabel() }}
                                        </span>
                                    @endif
                                    @if (filled($assigneeName))
                                        <span @class(['ftsc-bot-badge', 'ftsc-assignee-badge', 'is-mine' => $isMine]) title="{{ __('filament-telegram-support-chat::support-chat.thread.assignee') }}" data-ftsc-row-assignee>
                                            <x-filament::icon icon="heroicon-m-user" class="ftsc-icon-xs" />
                                            {{ $isMine ? __('filament-telegram-support-chat::support-chat.thread.me') : $assigneeName }}
                                        </span>
                                    @endif
                                    @foreach ($conversation->tags as $tag)
                                        <span @class(['ftsc-tag', 'is-'.$tag->color])>{{ $tag->name }}</span>
                                    @endforeach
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

    <div
        x-ref="menu"
        x-show="menu.open"
        x-cloak
        x-transition.opacity.duration.100ms
        x-on:click.outside="closeMenu()"
        x-on:contextmenu.prevent="closeMenu()"
        x-bind:style="{ left: menu.x + 'px', top: menu.y + 'px' }"
        class="ftsc-context-menu"
        role="menu"
        data-ftsc-context-menu
        wire:ignore
    >
        <button type="button" role="menuitem" class="ftsc-context-item" x-on:click="run(menu.unread ? 'markRead' : 'markUnread')" data-ftsc-menu-unread>
            <x-filament::icon icon="heroicon-o-envelope" class="ftsc-icon-sm" x-show="! menu.unread" />
            <x-filament::icon icon="heroicon-o-envelope-open" class="ftsc-icon-sm" x-show="menu.unread" x-cloak />
            <span x-text="menu.unread ? @js(__('filament-telegram-support-chat::support-chat.list.mark_read')) : @js(__('filament-telegram-support-chat::support-chat.list.mark_unread'))"></span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item" x-on:click="run('toggleFavorite')" data-ftsc-menu-favorite>
            <x-filament::icon icon="heroicon-o-star" class="ftsc-icon-sm" />
            <span x-text="menu.favorite ? @js(__('filament-telegram-support-chat::support-chat.list.remove_favorite')) : @js(__('filament-telegram-support-chat::support-chat.list.add_favorite'))"></span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item" x-on:click="run('assignToMe')" data-ftsc-menu-assign>
            <x-filament::icon icon="heroicon-o-user-plus" class="ftsc-icon-sm" x-show="! menu.mine" />
            <x-filament::icon icon="heroicon-o-user-minus" class="ftsc-icon-sm" x-show="menu.mine" x-cloak />
            <span x-text="menu.mine ? @js(__('filament-telegram-support-chat::support-chat.list.unassign_me')) : @js(__('filament-telegram-support-chat::support-chat.thread.assign_to_me'))"></span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item" x-on:click="run('toggleResolved')" data-ftsc-menu-resolve>
            <x-filament::icon icon="heroicon-o-check-circle" class="ftsc-icon-sm" x-show="! menu.resolved" />
            <x-filament::icon icon="heroicon-o-arrow-path" class="ftsc-icon-sm" x-show="menu.resolved" x-cloak />
            <span x-text="menu.resolved ? @js(__('filament-telegram-support-chat::support-chat.thread.reopen')) : @js(__('filament-telegram-support-chat::support-chat.thread.resolve'))"></span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item" x-on:click="run('toggleHidden')" data-ftsc-menu-hide>
            <x-filament::icon icon="heroicon-o-eye-slash" class="ftsc-icon-sm" x-show="! menu.hidden" />
            <x-filament::icon icon="heroicon-o-eye" class="ftsc-icon-sm" x-show="menu.hidden" x-cloak />
            <span x-text="menu.hidden ? @js(__('filament-telegram-support-chat::support-chat.list.unhide')) : @js(__('filament-telegram-support-chat::support-chat.list.hide'))"></span>
        </button>
    </div>
</div>
</div>
