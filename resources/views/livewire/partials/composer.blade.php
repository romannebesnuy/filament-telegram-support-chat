@php
    $replyTargetAuthor = match (true) {
        $replyTarget === null => null,
        $replyTarget->isInbound() => $participant?->name ?? __('filament-telegram-support-chat::support-chat.thread.participant'),
        default => $replyTarget->sender?->getAttribute('name') ?? __('filament-telegram-support-chat::support-chat.list.you'),
    };
    $isNoteMode = $mode === 'note';
    $canWrite = $isNoteMode || ! $isBlocked;
@endphp

<form
    @class(['ftsc-composer', 'is-note' => $isNoteMode])
    wire:submit="send"
    x-data="{
        length: 0,
        lastTyping: 0,
        replies: @js($savedReplies),
        pickerOpen: false,
        pickerFromSlash: false,
        pickerQuery: '',
        pickerIndex: 0,
        get matches() {
            const query = this.pickerQuery.trim().toLowerCase()
            const list = query === ''
                ? this.replies
                : this.replies.filter((reply) => reply.shortcut.toLowerCase().startsWith(query) || reply.title.toLowerCase().includes(query) || (! this.pickerFromSlash && reply.body.toLowerCase().includes(query)))
            return list.slice(0, 50)
        },
        resize() {
            const el = this.$refs.composer
            if (! el) return
            el.style.height = 'auto'
            el.style.height = Math.min(el.scrollHeight, 160) + 'px'
        },
        onInput() {
            const el = this.$refs.composer
            this.length = el.value.length
            this.resize()
            const slash = el.value.match(/^\/([^\s]*)$/u)
            if (slash && this.replies.length > 0) {
                this.pickerOpen = true
                this.pickerFromSlash = true
                this.pickerQuery = slash[1]
                this.pickerIndex = 0
            } else if (this.pickerFromSlash) {
                this.closePicker()
            }
            if (@js(! $isNoteMode) && Date.now() - this.lastTyping > 3000 && el.value.trim() !== '') {
                this.lastTyping = Date.now()
                $wire.typing()
            }
        },
        openPicker() {
            this.pickerOpen = ! this.pickerOpen
            this.pickerFromSlash = false
            this.pickerQuery = ''
            this.pickerIndex = 0
            if (this.pickerOpen) this.$nextTick(() => this.$refs.pickerSearch?.focus())
        },
        closePicker() {
            this.pickerOpen = false
            this.pickerFromSlash = false
        },
        insert(reply) {
            const el = this.$refs.composer
            if (! el || ! reply) return
            if (this.pickerFromSlash || el.value.trim() === '') {
                el.value = reply.body
            } else {
                const start = el.selectionStart ?? el.value.length
                const end = el.selectionEnd ?? el.value.length
                el.value = el.value.slice(0, start) + reply.body + el.value.slice(end)
            }
            this.closePicker()
            el.dispatchEvent(new Event('input', { bubbles: true }))
            el.focus()
        },
        pickerKey(event) {
            if (! this.pickerOpen || this.matches.length === 0) return false
            if (event.key === 'ArrowDown') { this.pickerIndex = (this.pickerIndex + 1) % this.matches.length; return true }
            if (event.key === 'ArrowUp') { this.pickerIndex = (this.pickerIndex - 1 + this.matches.length) % this.matches.length; return true }
            if (event.key === 'Enter' || event.key === 'Tab') { this.insert(this.matches[this.pickerIndex]); return true }
            return false
        },
    }"
    x-on:ftsc-sent.window="length = 0; closePicker(); $nextTick(() => resize())"
    x-on:ftsc-focus-composer.window="$nextTick(() => $refs.composer?.focus())"
    x-on:keydown.escape="closePicker()"
>
    <div class="ftsc-composer-tabs" role="tablist">
        <button type="button" role="tab" aria-selected="{{ $isNoteMode ? 'false' : 'true' }}" @class(['ftsc-composer-tab', 'is-active' => ! $isNoteMode]) wire:click="setMode('reply')" data-ftsc-mode="reply">
            <x-filament::icon icon="heroicon-m-paper-airplane" class="ftsc-icon-xs" />
            {{ __('filament-telegram-support-chat::support-chat.thread.mode_reply') }}
        </button>
        <button type="button" role="tab" aria-selected="{{ $isNoteMode ? 'true' : 'false' }}" @class(['ftsc-composer-tab', 'is-active' => $isNoteMode]) wire:click="setMode('note')" data-ftsc-mode="note">
            <x-filament::icon icon="heroicon-m-lock-closed" class="ftsc-icon-xs" />
            {{ __('filament-telegram-support-chat::support-chat.thread.mode_note') }}
        </button>
        @if ($isNoteMode)
            <span class="ftsc-composer-tab-hint">{{ __('filament-telegram-support-chat::support-chat.thread.note_hint') }}</span>
        @endif
    </div>

    @if ($replyTarget && ! $isNoteMode)
        <div class="ftsc-replying" data-ftsc-replying="{{ $replyTarget->id }}">
            <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="ftsc-icon-sm ftsc-replying-icon" />
            <button type="button" class="ftsc-replying-body" x-on:click="jumpToMessage({{ $replyTarget->id }})">
                <span class="ftsc-quote-author" dir="auto">{{ __('filament-telegram-support-chat::support-chat.thread.replying_to', ['name' => $replyTargetAuthor]) }}</span>
                <span class="ftsc-quote-text" dir="auto">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $replyTarget->body), 120) }}</span>
            </button>
            <button type="button" class="ftsc-icon-button" wire:click="cancelReply" title="{{ __('filament-telegram-support-chat::support-chat.thread.cancel_reply') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.cancel_reply') }}">
                <x-filament::icon icon="heroicon-m-x-mark" class="ftsc-icon-sm" />
            </button>
        </div>
    @endif

    @if (! $canWrite)
        <p class="ftsc-composer-blocked">{{ __('filament-telegram-support-chat::support-chat.thread.blocked_notice') }}</p>
    @else
        <div class="ftsc-composer-row">
            @if ($savedReplies !== [])
                <div class="ftsc-picker-anchor">
                    <button
                        type="button"
                        class="ftsc-icon-button ftsc-composer-tool"
                        x-on:click="openPicker()"
                        x-bind:class="{ 'is-open': pickerOpen }"
                        data-ftsc-saved-replies-toggle
                        title="{{ __('filament-telegram-support-chat::support-chat.thread.saved_replies') }}"
                        aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.saved_replies') }}"
                    >
                        <x-filament::icon icon="heroicon-o-bookmark-square" class="ftsc-icon" />
                    </button>

                    <div class="ftsc-picker" x-show="pickerOpen" x-cloak x-on:click.outside="closePicker()" data-ftsc-picker>
                        <div class="ftsc-picker-search" x-show="! pickerFromSlash">
                            <input
                                type="search"
                                x-ref="pickerSearch"
                                x-model="pickerQuery"
                                x-on:input="pickerIndex = 0"
                                x-on:keydown="if (pickerKey($event)) $event.preventDefault()"
                                placeholder="{{ __('filament-telegram-support-chat::support-chat.thread.saved_replies_search') }}"
                                autocomplete="off"
                            />
                        </div>
                        <ul class="ftsc-picker-list" role="listbox">
                            <template x-for="(reply, index) in matches" :key="reply.id">
                                <li>
                                    <button
                                        type="button"
                                        role="option"
                                        class="ftsc-picker-item"
                                        x-bind:class="{ 'is-active': index === pickerIndex }"
                                        x-bind:aria-selected="index === pickerIndex ? 'true' : 'false'"
                                        x-on:mouseenter="pickerIndex = index"
                                        x-on:mousedown.prevent
                                        x-on:click="insert(reply)"
                                    >
                                        <span class="ftsc-picker-title">
                                            <span x-text="reply.title" dir="auto"></span>
                                            <span class="ftsc-picker-shortcut" x-show="reply.shortcut" x-text="'/' + reply.shortcut"></span>
                                        </span>
                                        <span class="ftsc-picker-body" x-text="reply.body" dir="auto"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <p class="ftsc-empty-text ftsc-picker-empty" x-show="matches.length === 0">{{ __('filament-telegram-support-chat::support-chat.thread.saved_replies_empty') }}</p>
                        <p class="ftsc-picker-hint">{{ __('filament-telegram-support-chat::support-chat.thread.saved_replies_hint') }}</p>
                    </div>
                </div>
            @endif

            <textarea
                x-ref="composer"
                wire:model="body"
                rows="1"
                maxlength="{{ $maxLength }}"
                dir="auto"
                data-gramm="false"
                data-gramm_editor="false"
                data-enable-grammarly="false"
                placeholder="{{ $isNoteMode ? __('filament-telegram-support-chat::support-chat.thread.note_placeholder') : __('filament-telegram-support-chat::support-chat.thread.placeholder') }}"
                aria-label="{{ $isNoteMode ? __('filament-telegram-support-chat::support-chat.thread.note_placeholder') : __('filament-telegram-support-chat::support-chat.thread.placeholder') }}"
                x-init="length = $el.value.length; resize()"
                x-on:input="onInput()"
                x-on:keydown="
                    if (pickerKey($event)) { $event.preventDefault(); return }
                    if ($event.key !== 'Enter' || $event.shiftKey || $event.isComposing || $event.keyCode === 229) return
                    $event.preventDefault()
                    if ($el.value.trim() === '') return
                    $wire.send().then(() => { length = 0; resize(); $el.focus() })
                "
            ></textarea>

            <x-filament::icon-button
                type="submit"
                class="ftsc-send"
                :icon="$isNoteMode ? 'heroicon-m-lock-closed' : 'heroicon-m-paper-airplane'"
                size="lg"
                :label="$isNoteMode ? __('filament-telegram-support-chat::support-chat.thread.add_note') : __('filament-telegram-support-chat::support-chat.thread.send')"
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
            @if ($savedReplies !== [])
                <span class="ftsc-composer-hint" x-show="length === 0">{{ __('filament-telegram-support-chat::support-chat.thread.slash_hint') }}</span>
            @endif
            <span class="ftsc-counter" x-bind:class="{ 'is-near-limit': length > {{ $maxLength - 200 }} }" x-show="length > 0" x-text="length + ' / {{ $maxLength }}'"></span>
        </div>
    @endif
</form>
