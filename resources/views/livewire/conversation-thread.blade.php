@php
    use Filament\Support\Facades\FilamentView;
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\SupportChatRenderHook;
    use RomanNebesnuy\FilamentTelegramSupportChat\Support\RelativeTime;

    $phone = trim((string) $participant?->phone);
    $phoneHref = preg_replace('/[^\d+]/', '', $phone);
    $username = ltrim(trim((string) $participant?->username), '@');
    $subtitle = trim((string) $participant?->subtitle);
    $digitsOnly = fn (string $value): string => (string) preg_replace('/\D/', '', $value);
    $showSubtitle = $subtitle !== ''
        && ! ($phone !== '' && ($subtitle === $phone || ($digitsOnly($subtitle) !== '' && $digitsOnly($subtitle) === $digitsOnly($phone))))
        && ! ($username !== '' && ltrim($subtitle, '@') === $username);
@endphp

<div class="ftsc-component">
<div
    class="ftsc-thread"
    x-data="{
        timer: null,
        nearBottom: true,
        newCount: 0,
        sound: @js($sound),
        menu: { open: false, x: 0, y: 0, id: null, canReply: false, canEdit: false, canDelete: false },
        searchOpen: false,
        searchQuery: '',
        searchResults: [],
        searchBusy: false,
        searchDone: false,
        lightbox: { open: false, src: '', alt: '' },
        openImage(link) {
            this.closeMessageMenu()
            this.lightbox = { open: true, src: link.href, alt: link.querySelector('img')?.alt ?? '' }
            document.documentElement.style.overflow = 'hidden'
            this.$nextTick(() => this.$refs.lightboxClose?.focus())
        },
        closeImage() {
            if (! this.lightbox.open) return
            this.lightbox.open = false
            document.documentElement.style.overflow = ''
        },
        openMessageMenu(event, row) {
            const fromKeyboard = event.clientX === 0 && event.clientY === 0
            const rect = row.getBoundingClientRect()
            this.menu = {
                open: true,
                x: fromKeyboard ? rect.left + 24 : event.clientX,
                y: fromKeyboard ? rect.top + 12 : event.clientY,
                id: Number(row.dataset.ftscMessage),
                canReply: row.dataset.ftscCanReply === '1',
                canEdit: row.dataset.ftscCanEdit === '1',
                canDelete: row.dataset.ftscCanDelete === '1',
            }
            this.$nextTick(() => {
                const panel = this.$refs.messageMenu
                const { width, height } = panel.getBoundingClientRect()
                this.menu.x = Math.min(this.menu.x, window.innerWidth - width - 8)
                this.menu.y = Math.min(this.menu.y, window.innerHeight - height - 8)
                panel.querySelector('button')?.focus()
            })
        },
        closeMessageMenu() {
            this.menu.open = false
        },
        menuReply() {
            const id = this.menu.id
            this.closeMessageMenu()
            $wire.replyTo(id)
        },
        menuEdit() {
            const id = this.menu.id
            this.closeMessageMenu()
            $wire.startEdit(id)
        },
        menuDelete() {
            const id = this.menu.id
            this.closeMessageMenu()
            this.$el.querySelector(`[data-ftsc-delete='${id}']`)?.click()
        },
        menuCopy() {
            const node = this.$el.querySelector(`[data-ftsc-message='${this.menu.id}'] [data-ftsc-text]`)
            this.closeMessageMenu()
            if (node) navigator.clipboard?.writeText(node.innerText)
        },
        highlight(id) {
            const node = this.$el.querySelector(`[data-ftsc-message='${id}']`)
            if (! node) return false
            node.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
            node.classList.remove('is-highlighted')
            void node.offsetWidth
            node.classList.add('is-highlighted')
            setTimeout(() => node.classList.remove('is-highlighted'), 2000)
            return true
        },
        jumpToMessage(id) {
            if (! this.highlight(id)) $wire.jumpTo(id)
        },
        async runSearch() {
            const query = this.searchQuery.trim()
            if (query.length < 2) { this.searchResults = []; this.searchDone = false; return }
            this.searchBusy = true
            this.searchResults = await $wire.searchMessages(query)
            this.searchBusy = false
            this.searchDone = true
        },
        toggleSearch() {
            this.searchOpen = ! this.searchOpen
            if (this.searchOpen) this.$nextTick(() => this.$refs.searchInput?.focus())
        },
        scroller() { return this.$refs.scroller },
        isNearBottom() {
            const el = this.scroller()
            return el.scrollHeight - el.scrollTop - el.clientHeight < 120
        },
        toBottom(smooth = false) {
            const el = this.scroller()
            el.scrollTo({ top: el.scrollHeight, behavior: smooth && ! window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto' })
            this.newCount = 0
            this.nearBottom = true
        },
        afterRender(callback) {
            requestAnimationFrame(() => requestAnimationFrame(callback))
        },
        markReadIfVisible() {
            if (! document.hidden) $wire.markRead()
        },
        chime() {
            if (! this.sound || ! document.hidden) return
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
        async loadOlder() {
            const el = this.scroller()
            const fromBottom = el.scrollHeight - el.scrollTop
            await $wire.loadOlder()
            this.afterRender(() => { el.scrollTop = el.scrollHeight - fromBottom })
        },
        init() {
            this.afterRender(() => {
                const divider = this.$el.querySelector('[data-ftsc-unread]')
                divider ? divider.scrollIntoView({ block: 'center' }) : this.toBottom()
                this.markReadIfVisible()
                this.$el.querySelector('textarea')?.focus({ preventScroll: true })
            })
            this.timer = setInterval(() => { if (! document.hidden) $wire.poll() }, {{ $pollSeconds * 1000 }})
            this.onVisibility = () => { if (! document.hidden) { $wire.poll(); this.markReadIfVisible() } }
            document.addEventListener('visibilitychange', this.onVisibility)
        },
        destroy() {
            clearInterval(this.timer)
            this.closeImage()
            document.removeEventListener('visibilitychange', this.onVisibility)
        },
    }"
    x-on:ftsc-new-inbound.window="
        const wasNearBottom = isNearBottom()
        chime()
        afterRender(() => {
            if (wasNearBottom) { toBottom(true); markReadIfVisible() } else { newCount += $event.detail.count ?? 1 }
        })
    "
    x-on:ftsc-sent.window="afterRender(() => toBottom(true))"
    x-on:ftsc-scroll-to-message.window="afterRender(() => highlight($event.detail.messageId))"
    x-on:keydown.escape.window="lightbox.open ? closeImage() : closeMessageMenu()"
    x-on:resize.window="closeMessageMenu()"
>
    <header class="ftsc-thread-header">
        <button type="button" class="ftsc-back" wire:click="$parent.closeConversation()" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.back') }}">
            <x-filament::icon icon="heroicon-m-arrow-left" class="ftsc-icon" />
        </button>

        <x-filament-telegram-support-chat::avatar :participant="$participant" />

        <div class="ftsc-thread-who">
            <div class="ftsc-thread-name-row">
                @if ($participant?->url)
                    <a href="{{ $participant->url }}" class="ftsc-thread-name" dir="auto">{{ $participant->name }}</a>
                @else
                    <span class="ftsc-thread-name" dir="auto">{{ $participant?->name ?? __('filament-telegram-support-chat::support-chat.list.unknown_participant') }}</span>
                @endif

                @if ($participant)
                    <x-filament-telegram-support-chat::copy-button :value="$participant->name" :label="__('filament-telegram-support-chat::support-chat.thread.copy_name')" />

                    <x-filament::modal
                        :id="'ftsc-participant-preview-'.$conversation->id"
                        width="md"
                        :heading="__('filament-telegram-support-chat::support-chat.preview.heading')"
                    >
                        <x-slot name="trigger">
                            <button
                                type="button"
                                class="ftsc-copy"
                                data-ftsc-preview
                                title="{{ __('filament-telegram-support-chat::support-chat.thread.preview') }}"
                                aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.preview') }}"
                            >
                                <x-filament::icon icon="heroicon-m-eye" class="ftsc-icon-xs" />
                            </button>
                        </x-slot>

                        <div class="ftsc-preview">
                            <div class="ftsc-preview-head">
                                <x-filament-telegram-support-chat::avatar :participant="$participant" size="lg" />
                                <div class="ftsc-preview-who">
                                    <div class="ftsc-thread-name-row">
                                        <span class="ftsc-preview-name" dir="auto">{{ $participant->name }}</span>
                                        <x-filament-telegram-support-chat::copy-button :value="$participant->name" :label="__('filament-telegram-support-chat::support-chat.thread.copy_name')" />
                                    </div>
                                    @if ($showSubtitle)
                                        <span class="ftsc-thread-subtitle" dir="auto">{{ $participant->subtitle }}</span>
                                    @endif
                                </div>
                            </div>

                            @if ($phone !== '' || $username !== '' || $participant->details !== [])
                                <dl class="ftsc-preview-list">
                                    @if ($phone !== '')
                                        <div class="ftsc-preview-item">
                                            <dt>{{ __('filament-telegram-support-chat::support-chat.preview.phone') }}</dt>
                                            <dd>
                                                <a href="tel:{{ $phoneHref }}" class="ftsc-contact" dir="ltr">{{ $phone }}</a>
                                                <x-filament-telegram-support-chat::copy-button :value="$phone" :label="__('filament-telegram-support-chat::support-chat.thread.copy_phone')" />
                                            </dd>
                                        </div>
                                    @endif
                                    @if ($username !== '')
                                        <div class="ftsc-preview-item">
                                            <dt>{{ __('filament-telegram-support-chat::support-chat.preview.telegram') }}</dt>
                                            <dd>
                                                @if ($participant->telegramUrl())
                                                    <a href="{{ $participant->telegramUrl() }}" target="_blank" rel="noopener" class="ftsc-contact" dir="ltr">{{ '@'.$username }}</a>
                                                @else
                                                    <span class="ftsc-contact" dir="ltr">{{ '@'.$username }}</span>
                                                @endif
                                                <x-filament-telegram-support-chat::copy-button :value="'@'.$username" :label="__('filament-telegram-support-chat::support-chat.thread.copy_username')" />
                                            </dd>
                                        </div>
                                    @endif
                                    @foreach ($participant->details as $detailLabel => $detailValue)
                                        <div class="ftsc-preview-item">
                                            <dt dir="auto">{{ $detailLabel }}</dt>
                                            <dd dir="auto">{{ $detailValue }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif

                            <div>
                                <h3 class="ftsc-preview-title">{{ __('filament-telegram-support-chat::support-chat.preview.bots') }}</h3>
                                @if ($chats === [])
                                    <p class="ftsc-empty-text">{{ __('filament-telegram-support-chat::support-chat.preview.no_bots') }}</p>
                                @else
                                    <ul class="ftsc-preview-bots" role="list">
                                        @foreach ($chats as $chat)
                                            <li class="ftsc-preview-bot">
                                                <span class="ftsc-bot-badge">{{ $chat->botLabel }}</span>
                                                @if ($chat->isBlocked)
                                                    <x-filament::badge color="danger" size="sm" icon="heroicon-m-no-symbol">{{ __('filament-telegram-support-chat::support-chat.preview.blocked') }}</x-filament::badge>
                                                @endif
                                                @if ($chat->lastSeenAt)
                                                    <time class="ftsc-row-time" datetime="{{ $chat->lastSeenAt->toIso8601String() }}" title="{{ $chat->lastSeenAt->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m.Y H:i') }}">
                                                        {{ __('filament-telegram-support-chat::support-chat.preview.last_seen', ['time' => RelativeTime::short($chat->lastSeenAt)]) }}
                                                    </time>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>

                        @if ($participant->url)
                            <x-slot name="footer">
                                <x-filament::button tag="a" :href="$participant->url" icon="heroicon-m-arrow-top-right-on-square">
                                    {{ __('filament-telegram-support-chat::support-chat.preview.open_profile') }}
                                </x-filament::button>
                            </x-slot>
                        @endif
                    </x-filament::modal>
                @endif
            </div>

            @if ($showSubtitle)
                <span class="ftsc-thread-subtitle" dir="auto">{{ $participant->subtitle }}</span>
            @endif

            @if ($phone !== '' || $username !== '')
                <span class="ftsc-thread-contacts">
                    @if ($phone !== '')
                        <span class="ftsc-contact-item">
                            <a href="tel:{{ $phoneHref }}" class="ftsc-contact" dir="ltr" title="{{ __('filament-telegram-support-chat::support-chat.thread.call', ['phone' => $phone]) }}">{{ $phone }}</a>
                            <x-filament-telegram-support-chat::copy-button :value="$phone" :label="__('filament-telegram-support-chat::support-chat.thread.copy_phone')" />
                        </span>
                    @endif
                    @if ($username !== '')
                        <span class="ftsc-contact-item">
                            @if ($participant->telegramUrl())
                                <a href="{{ $participant->telegramUrl() }}" target="_blank" rel="noopener" class="ftsc-contact" dir="ltr" title="{{ __('filament-telegram-support-chat::support-chat.thread.open_telegram') }}">{{ '@'.$username }}</a>
                            @else
                                <span class="ftsc-contact" dir="ltr">{{ '@'.$username }}</span>
                            @endif
                            <x-filament-telegram-support-chat::copy-button :value="'@'.$username" :label="__('filament-telegram-support-chat::support-chat.thread.copy_username')" />
                        </span>
                    @endif
                </span>
            @endif
        </div>

        <div class="ftsc-thread-actions">
            <div class="ftsc-bot-picker">
                <label class="ftsc-bot-picker-label" for="ftsc-bot-{{ $conversation->id }}">{{ __('filament-telegram-support-chat::support-chat.thread.send_via') }}</label>
                <x-filament::input.wrapper class="ftsc-bot-switch" prefix-icon="heroicon-m-paper-airplane">
                    <x-filament::input.select
                        id="ftsc-bot-{{ $conversation->id }}"
                        data-ftsc-bot-select
                        title="{{ count($botOptions) > 1 ? __('filament-telegram-support-chat::support-chat.thread.switch_bot') : __('filament-telegram-support-chat::support-chat.thread.only_bot') }}"
                        x-on:change="$wire.switchBot($event.target.value)"
                    >
                        @foreach ($botOptions as $option)
                            <option value="{{ $option['key'] }}" @selected($option['key'] === $conversation->bot_key) @disabled($option['disabled'])>{{ $option['label'] }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            @if ($isBlocked)
                <x-filament::badge color="danger" icon="heroicon-m-no-symbol">{{ __('filament-telegram-support-chat::support-chat.thread.blocked') }}</x-filament::badge>
            @endif

            {{ FilamentView::renderHook(SupportChatRenderHook::ThreadHeaderActions, scopes: ['conversation' => $conversation]) }}
        </div>
    </header>

    @include('filament-telegram-support-chat::livewire.partials.thread-toolbar')

    <div class="ftsc-search-panel" x-show="searchOpen" x-cloak data-ftsc-search-panel>
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="ftsc-search">
            <x-filament::input
                type="search"
                x-ref="searchInput"
                x-model="searchQuery"
                x-on:input.debounce.350ms="runSearch()"
                x-on:keydown.escape.stop="searchOpen = false"
                :placeholder="__('filament-telegram-support-chat::support-chat.thread.search_placeholder')"
                autocomplete="off"
                data-ftsc-search-input
            />
        </x-filament::input.wrapper>
        <ul class="ftsc-search-results" role="list" x-show="searchResults.length > 0">
            <template x-for="result in searchResults" :key="result.id">
                <li>
                    <button type="button" class="ftsc-search-result" x-on:click="jumpToMessage(result.id)">
                        <span class="ftsc-search-result-text" dir="auto" x-text="result.preview"></span>
                        <span class="ftsc-row-time" x-text="result.at"></span>
                    </button>
                </li>
            </template>
        </ul>
        <p class="ftsc-empty-text" x-show="searchDone && ! searchBusy && searchResults.length === 0" x-cloak>{{ __('filament-telegram-support-chat::support-chat.thread.search_empty') }}</p>
    </div>

    <div class="ftsc-messages" x-ref="scroller" x-on:scroll.throttle.150ms="closeMessageMenu(); nearBottom = isNearBottom(); if (nearBottom) newCount = 0">
        @if ($hasOlder)
            <div class="ftsc-load-older">
                <button type="button" x-on:click="loadOlder()" wire:loading.attr="disabled" wire:target="loadOlder">
                    {{ __('filament-telegram-support-chat::support-chat.thread.load_older') }}
                </button>
            </div>
        @endif

        @forelse ($items as $item)
            @if ($item['type'] === 'day')
                <div class="ftsc-day" wire:key="{{ $item['key'] }}"><span>{{ $item['label'] }}</span></div>
            @elseif ($item['type'] === 'unread')
                <div class="ftsc-unread-divider" data-ftsc-unread wire:key="{{ $item['key'] }}"><span>{{ __('filament-telegram-support-chat::support-chat.thread.new_messages') }}</span></div>
            @else
                <x-filament-telegram-support-chat::message
                    :message="$item['message']"
                    :first-in-group="$item['firstInGroup']"
                    :last-in-group="$item['lastInGroup']"
                    :participant-name="$participant?->name"
                    wire:key="{{ $item['key'] }}-{{ $item['message']->status->value }}"
                />
            @endif
        @empty
            <div class="ftsc-empty ftsc-empty-compact">
                <p class="ftsc-empty-text">{{ __('filament-telegram-support-chat::support-chat.thread.no_messages') }}</p>
            </div>
        @endforelse

        @if ($hasNewer)
            <div class="ftsc-load-older">
                <button type="button" wire:click="showLatest" data-ftsc-show-latest>
                    {{ __('filament-telegram-support-chat::support-chat.thread.show_latest') }}
                </button>
            </div>
        @endif
    </div>

    <button
        type="button"
        class="ftsc-jump"
        x-show="newCount > 0 || ! nearBottom"
        x-cloak
        x-on:click="toBottom(true); markReadIfVisible()"
    >
        <x-filament::icon icon="heroicon-m-arrow-down" class="ftsc-icon" />
        <span x-show="newCount > 0" x-text="newCount"></span>
        <span class="ftsc-sr-only">{{ __('filament-telegram-support-chat::support-chat.thread.jump_to_latest') }}</span>
    </button>

    <div
        x-ref="messageMenu"
        x-show="menu.open"
        x-cloak
        x-transition.opacity.duration.100ms
        x-on:click.outside="closeMessageMenu()"
        x-on:contextmenu.prevent="closeMessageMenu()"
        x-bind:style="{ left: menu.x + 'px', top: menu.y + 'px' }"
        class="ftsc-context-menu"
        role="menu"
        data-ftsc-message-menu
        wire:ignore
    >
        <button type="button" role="menuitem" class="ftsc-context-item" x-show="menu.canReply" x-on:click="menuReply()" data-ftsc-menu-reply>
            <x-filament::icon icon="heroicon-o-arrow-uturn-left" class="ftsc-icon-sm" />
            <span>{{ __('filament-telegram-support-chat::support-chat.thread.reply') }}</span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item" x-show="menu.canEdit" x-on:click="menuEdit()" data-ftsc-menu-edit>
            <x-filament::icon icon="heroicon-o-pencil" class="ftsc-icon-sm" />
            <span>{{ __('filament-telegram-support-chat::support-chat.thread.edit') }}</span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item" x-on:click="menuCopy()" data-ftsc-menu-copy>
            <x-filament::icon icon="heroicon-o-clipboard-document" class="ftsc-icon-sm" />
            <span>{{ __('filament-telegram-support-chat::support-chat.thread.copy_text') }}</span>
        </button>
        <button type="button" role="menuitem" class="ftsc-context-item is-danger" x-show="menu.canDelete" x-on:click="menuDelete()" data-ftsc-menu-delete>
            <x-filament::icon icon="heroicon-o-trash" class="ftsc-icon-sm" />
            <span>{{ __('filament-telegram-support-chat::support-chat.thread.delete') }}</span>
        </button>
    </div>

    <div
        x-show="lightbox.open"
        x-cloak
        x-transition.opacity.duration.150ms
        x-on:click.self="closeImage()"
        class="ftsc-lightbox"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.photo') }}"
        data-ftsc-lightbox
        wire:ignore
    >
        <div class="ftsc-lightbox-actions">
            <a x-bind:href="lightbox.src" target="_blank" rel="noopener" class="ftsc-lightbox-button" title="{{ __('filament-telegram-support-chat::support-chat.thread.open_image') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.open_image') }}">
                <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="ftsc-icon" />
            </a>
            <button type="button" x-ref="lightboxClose" x-on:click="closeImage()" class="ftsc-lightbox-button" title="{{ __('filament-telegram-support-chat::support-chat.thread.close_image') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.close_image') }}">
                <x-filament::icon icon="heroicon-m-x-mark" class="ftsc-icon" />
            </button>
        </div>
        <img x-bind:src="lightbox.open ? lightbox.src : ''" x-bind:alt="lightbox.alt" class="ftsc-lightbox-image" />
    </div>

    @if ($typingNames !== [])
        <div class="ftsc-typing" role="status" data-ftsc-typing>
            <span class="ftsc-typing-dots" aria-hidden="true"><i></i><i></i><i></i></span>
            {{ trans_choice('filament-telegram-support-chat::support-chat.thread.typing', count($typingNames), ['names' => implode(', ', $typingNames)]) }}
        </div>
    @endif

    {{ FilamentView::renderHook(SupportChatRenderHook::ComposerBefore, scopes: ['conversation' => $conversation]) }}

    @include('filament-telegram-support-chat::livewire.partials.composer')

    {{ FilamentView::renderHook(SupportChatRenderHook::ComposerAfter, scopes: ['conversation' => $conversation]) }}
</div>
</div>
