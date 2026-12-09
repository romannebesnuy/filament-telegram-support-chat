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
                                                    <time class="ftsc-row-time" datetime="{{ $chat->lastSeenAt->toIso8601String() }}" title="{{ $chat->lastSeenAt->setTimezone(config('app.timezone'))->format('d.m.Y H:i') }}">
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

    <div class="ftsc-messages" x-ref="scroller" x-on:scroll.throttle.150ms="nearBottom = isNearBottom(); if (nearBottom) newCount = 0">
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
                    wire:key="{{ $item['key'] }}-{{ $item['message']->status->value }}"
                />
            @endif
        @empty
            <div class="ftsc-empty ftsc-empty-compact">
                <p class="ftsc-empty-text">{{ __('filament-telegram-support-chat::support-chat.thread.no_messages') }}</p>
            </div>
        @endforelse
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

    {{ FilamentView::renderHook(SupportChatRenderHook::ComposerBefore, scopes: ['conversation' => $conversation]) }}

    <form class="ftsc-composer" wire:submit="send" x-data="{ length: 0 }" x-on:ftsc-sent.window="length = 0; $refs.composer && ($refs.composer.style.height = 'auto')">
        @if ($isBlocked)
            <p class="ftsc-composer-blocked">{{ __('filament-telegram-support-chat::support-chat.thread.blocked_notice') }}</p>
        @else
            <div class="ftsc-composer-row">
                <textarea
                    x-ref="composer"
                    wire:model="body"
                    rows="1"
                    maxlength="{{ $maxLength }}"
                    dir="auto"
                    data-gramm="false"
                    data-gramm_editor="false"
                    data-enable-grammarly="false"
                    placeholder="{{ __('filament-telegram-support-chat::support-chat.thread.placeholder') }}"
                    aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.placeholder') }}"
                    x-init="$el.style.height = 'auto'"
                    x-on:input="length = $el.value.length; $el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                    x-on:keydown.enter="
                        if ($event.shiftKey || $event.isComposing || $event.keyCode === 229) return
                        $event.preventDefault()
                        if ($el.value.trim() === '') return
                        $wire.send().then(() => { length = 0; $el.style.height = 'auto'; $el.focus() })
                    "
                ></textarea>

                <x-filament::icon-button
                    type="submit"
                    icon="heroicon-m-paper-airplane"
                    size="lg"
                    :label="__('filament-telegram-support-chat::support-chat.thread.send')"
                    x-on:mousedown.prevent
                    x-bind:disabled="length === 0"
                    wire:loading.attr="disabled"
                    wire:target="send"
                />
            </div>
            <div class="ftsc-composer-meta">
                @error('body')
                    <span class="ftsc-error" role="alert">{{ $message }}</span>
                @enderror
                <span class="ftsc-counter" x-bind:class="{ 'is-near-limit': length > {{ $maxLength - 200 }} }" x-show="length > 0" x-text="length + ' / {{ $maxLength }}'"></span>
            </div>
        @endif
    </form>

    {{ FilamentView::renderHook(SupportChatRenderHook::ComposerAfter, scopes: ['conversation' => $conversation]) }}
</div>
</div>
