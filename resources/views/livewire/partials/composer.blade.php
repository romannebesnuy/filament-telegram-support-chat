@php
    $replyTargetAuthor = match (true) {
        $replyTarget === null => null,
        $replyTarget->isInbound() => $participant?->name ?? __('filament-telegram-support-chat::support-chat.thread.participant'),
        default => $replyTarget->sender?->getAttribute('name') ?? __('filament-telegram-support-chat::support-chat.list.you'),
    };
    $isNoteMode = $mode === 'note';
    $canWrite = $isNoteMode || ! $isBlocked;
    $hasImage = ! $isNoteMode && $image !== null;
    $isEditing = $editingMessage !== null;
    $canAttach = ! $isNoteMode && ! $isEditing && $canAttachImages;
@endphp

<form
    @class(['ftsc-composer', 'is-note' => $isNoteMode, 'is-editing' => $isEditing])
    wire:submit="send"
    x-on:ftsc-composer-filled.window="$nextTick(() => { length = $refs.composer?.value.length ?? 0; resize(); $refs.composer?.focus() })"
    x-data="{
        length: 0,
        lastTyping: 0,
        canAttachImages: @js($canAttachImages),
        uploading: false,
        // Read from $wire: Livewire keeps this Alpine state across re-renders.
        get isNote() { return $wire.mode === 'note' },
        get hasImage() { return ! this.isNote && Boolean($wire.image) },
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
            el.style.height = Math.min(el.scrollHeight, this.isNote ? 320 : 160) + 'px'
        },
        canSend() {
            return ! this.uploading && (this.length > 0 || this.hasImage)
        },
        submit() {
            if (! this.canSend()) return
            $wire.send().then(() => { this.length = 0; this.resize(); this.$refs.composer?.focus() })
        },
        onKeydown(event) {
            if (this.pickerKey(event)) { event.preventDefault(); return }
            if (event.key !== 'Enter' || event.shiftKey || event.isComposing || event.keyCode === 229) return
            // Notes are written like a document: Enter adds a line, Ctrl/Cmd+Enter saves.
            if (this.isNote && ! (event.ctrlKey || event.metaKey)) return
            event.preventDefault()
            if (this.$refs.composer.value.trim() === '' && ! this.hasImage) return
            this.submit()
        },
        attach(files) {
            if (! this.canAttachImages || this.isNote) return false
            const file = Array.from(files ?? []).find((candidate) => candidate.type.startsWith('image/'))
            if (! file) return false
            this.uploading = true
            $wire.upload('image', file, () => { this.uploading = false }, () => { this.uploading = false })
            return true
        },
        onPaste(event) {
            if (this.attach(event.clipboardData?.files)) event.preventDefault()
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
            if (! this.isNote && Date.now() - this.lastTyping > 3000 && el.value.trim() !== '') {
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
    x-init="$wire.$watch('mode', () => setTimeout(() => resize()))"
    x-on:ftsc-sent.window="length = 0; closePicker(); $nextTick(() => resize())"
    x-on:ftsc-focus-composer.window="$nextTick(() => $refs.composer?.focus())"
    x-on:keydown.escape="closePicker()"
    x-on:dragover.prevent=""
    x-on:drop.prevent="attach($event.dataTransfer?.files)"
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
        @php
            $displayTimezone = \RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name();
            $nowInTimezone = now()->setTimezone($displayTimezone);
        @endphp
        <span
            class="ftsc-composer-clock"
            wire:ignore
            data-ftsc-clock
            title="{{ __('filament-telegram-support-chat::support-chat.thread.clock_hint', ['timezone' => $displayTimezone]) }}"
            x-data="{
                time: @js($nowInTimezone->format('H:i')),
                date: @js($nowInTimezone->locale(app()->getLocale())->isoFormat('dd, D MMMM')),
                init() {
                    const timeZone = @js($displayTimezone);
                    const format = new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', minute: '2-digit', hour12: false })
                    const dateFormat = new Intl.DateTimeFormat(@js(str_replace('_', '-', app()->getLocale())), { timeZone, weekday: 'short', day: 'numeric', month: 'long' })
                    const tick = () => { const now = new Date(); this.time = format.format(now); this.date = dateFormat.format(now) }
                    tick()
                    this.timer = setInterval(tick, 10000)
                },
                destroy() { clearInterval(this.timer) },
            }"
        >
            <x-filament::icon icon="heroicon-m-clock" class="ftsc-icon-xs" />
            <span>{{ $displayTimezone }} (UTC{{ $nowInTimezone->format('P') }})</span>
            <span x-text="date" data-ftsc-clock-date>{{ $nowInTimezone->locale(app()->getLocale())->isoFormat('dd, D MMMM') }}</span>
            <strong x-text="time">{{ $nowInTimezone->format('H:i') }}</strong>
        </span>
    </div>

    @if ($isEditing)
        <div class="ftsc-replying is-editing" data-ftsc-editing="{{ $editingMessage->id }}">
            <x-filament::icon icon="heroicon-m-pencil-square" class="ftsc-icon-sm ftsc-replying-icon" />
            <button type="button" class="ftsc-replying-body" x-on:click="jumpToMessage({{ $editingMessage->id }})">
                <span class="ftsc-quote-author">{{ __('filament-telegram-support-chat::support-chat.thread.editing') }}</span>
                <span class="ftsc-quote-text" dir="auto">{{ \Illuminate\Support\Str::limit($editingMessage->summary(), 120) }}</span>
            </button>
            <button type="button" class="ftsc-icon-button" wire:click="cancelEdit" data-ftsc-cancel-edit title="{{ __('filament-telegram-support-chat::support-chat.thread.cancel_edit') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.cancel_edit') }}">
                <x-filament::icon icon="heroicon-m-x-mark" class="ftsc-icon-sm" />
            </button>
        </div>
    @endif

    @if ($replyTarget && ! $isNoteMode && ! $isEditing)
        <div class="ftsc-replying" data-ftsc-replying="{{ $replyTarget->id }}">
            <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="ftsc-icon-sm ftsc-replying-icon" />
            <button type="button" class="ftsc-replying-body" x-on:click="jumpToMessage({{ $replyTarget->id }})">
                <span class="ftsc-quote-author" dir="auto">{{ __('filament-telegram-support-chat::support-chat.thread.replying_to', ['name' => $replyTargetAuthor]) }}</span>
                <span class="ftsc-quote-text" dir="auto">{{ \Illuminate\Support\Str::limit($replyTarget->summary(), 120) }}</span>
            </button>
            <button type="button" class="ftsc-icon-button" wire:click="cancelReply" title="{{ __('filament-telegram-support-chat::support-chat.thread.cancel_reply') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.cancel_reply') }}">
                <x-filament::icon icon="heroicon-m-x-mark" class="ftsc-icon-sm" />
            </button>
        </div>
    @endif

    @if ($hasImage)
        <div class="ftsc-attachment-preview" data-ftsc-attachment-preview>
            @if ($imagePreviewUrl)
                <img src="{{ $imagePreviewUrl }}" alt="" class="ftsc-attachment-thumb" />
            @else
                <x-filament::icon icon="heroicon-o-photo" class="ftsc-icon" />
            @endif
            <span class="ftsc-attachment-name" dir="auto">{{ \Illuminate\Support\Str::limit($image->getClientOriginalName(), 60) }}</span>
            <span class="ftsc-attachment-hint">{{ __('filament-telegram-support-chat::support-chat.thread.image_caption_hint') }}</span>
            <button type="button" class="ftsc-icon-button" wire:click="removeImage" title="{{ __('filament-telegram-support-chat::support-chat.thread.remove_image') }}" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.remove_image') }}">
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

            @if ($canAttach)
                <button
                    type="button"
                    class="ftsc-icon-button ftsc-composer-tool"
                    x-on:click="$refs.imageInput.click()"
                    x-bind:class="{ 'is-busy': uploading }"
                    x-bind:disabled="uploading"
                    data-ftsc-attach-image
                    title="{{ __('filament-telegram-support-chat::support-chat.thread.attach_image') }}"
                    aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.attach_image') }}"
                >
                    <x-filament::icon icon="heroicon-o-photo" class="ftsc-icon" x-show="! uploading" />
                    <x-filament::loading-indicator class="ftsc-icon" x-show="uploading" x-cloak />
                </button>
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp,image/gif,image/bmp"
                    class="ftsc-sr-only"
                    tabindex="-1"
                    x-ref="imageInput"
                    x-on:change="attach($event.target.files); $event.target.value = ''"
                />
            @endif

            <textarea
                x-ref="composer"
                wire:model="body"
                rows="{{ $isNoteMode ? 4 : 1 }}"
                maxlength="{{ $maxLength }}"
                dir="auto"
                data-gramm="false"
                data-gramm_editor="false"
                data-enable-grammarly="false"
                placeholder="{{ $isNoteMode ? __('filament-telegram-support-chat::support-chat.thread.note_placeholder') : __('filament-telegram-support-chat::support-chat.thread.placeholder') }}"
                aria-label="{{ $isNoteMode ? __('filament-telegram-support-chat::support-chat.thread.note_placeholder') : __('filament-telegram-support-chat::support-chat.thread.placeholder') }}"
                x-init="length = $el.value.length; resize()"
                x-on:input="onInput()"
                x-on:keydown="onKeydown($event)"
                x-on:paste="onPaste($event)"
                @class(['is-note' => $isNoteMode])
            ></textarea>

            <x-filament::icon-button
                type="submit"
                class="ftsc-send"
                :icon="$isEditing ? 'heroicon-m-check' : ($isNoteMode ? 'heroicon-m-lock-closed' : 'heroicon-m-paper-airplane')"
                size="lg"
                :label="$isEditing ? __('filament-telegram-support-chat::support-chat.thread.save_edit') : ($isNoteMode ? __('filament-telegram-support-chat::support-chat.thread.add_note') : __('filament-telegram-support-chat::support-chat.thread.send'))"
                x-on:mousedown.prevent
                x-bind:disabled="! canSend()"
                wire:loading.attr="disabled"
                wire:target="send"
            />
        </div>
        <div class="ftsc-composer-meta">
            @error('body')
                <span class="ftsc-error" role="alert">{{ $message }}</span>
            @enderror
            @error('image')
                <span class="ftsc-error" role="alert">{{ $message }}</span>
            @enderror
            @if ($isNoteMode)
                <span class="ftsc-composer-hint" x-show="length > 0">{{ __('filament-telegram-support-chat::support-chat.thread.note_send_hint') }}</span>
            @endif
            @if ($savedReplies !== [])
                <span class="ftsc-composer-hint" x-show="length === 0">{{ __('filament-telegram-support-chat::support-chat.thread.slash_hint') }}</span>
            @endif
            <span class="ftsc-counter" x-bind:class="{ 'is-near-limit': length > {{ $maxLength - 200 }} }" x-show="length > 0" x-text="length + ' / {{ $maxLength }}'"></span>
        </div>
    @endif
</form>
