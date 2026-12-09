<x-filament-panels::page>
    <div
        class="ftsc-scope ftsc-root"
        data-ftsc-root
        wire:ignore.self
        x-data="{
            collapsed: localStorage.getItem('ftsc-list-collapsed') === '1',
            toggleList(collapsed = ! this.collapsed) {
                this.collapsed = collapsed
                localStorage.setItem('ftsc-list-collapsed', collapsed ? '1' : '0')
            },
            fit() {
                const top = this.$el.getBoundingClientRect().top + window.scrollY
                this.$el.style.height = `calc(100dvh - ${Math.round(top)}px - 1rem)`
            },
        }"
        x-init="fit()"
        x-bind:class="{ 'is-list-collapsed': collapsed }"
        x-on:ftsc-expand-list="toggleList(false)"
        x-on:resize.window.debounce.100ms="fit()"
    >
        <aside @class(['ftsc-pane ftsc-pane-list', 'ftsc-hide-mobile' => filled($conversationId)])>
            <header class="ftsc-pane-header">
                <h1 class="ftsc-title">{{ __('filament-telegram-support-chat::support-chat.title') }}</h1>

                <div class="ftsc-pane-header-actions">
                    <span class="ftsc-new-chat-full">{{ $this->newChatAction }}</span>

                    <button
                        type="button"
                        class="ftsc-icon-button ftsc-new-chat-compact"
                        wire:click="mountAction('newChat')"
                        title="{{ __('filament-telegram-support-chat::support-chat.new_chat.label') }}"
                        aria-label="{{ __('filament-telegram-support-chat::support-chat.new_chat.label') }}"
                    >
                        <x-filament::icon icon="heroicon-o-pencil-square" class="ftsc-icon" />
                    </button>

                    <button
                        type="button"
                        class="ftsc-icon-button ftsc-collapse-toggle"
                        data-ftsc-collapse-toggle
                        x-on:click="toggleList()"
                        x-bind:title="collapsed ? @js(__('filament-telegram-support-chat::support-chat.list.expand')) : @js(__('filament-telegram-support-chat::support-chat.list.collapse'))"
                        x-bind:aria-label="collapsed ? @js(__('filament-telegram-support-chat::support-chat.list.expand')) : @js(__('filament-telegram-support-chat::support-chat.list.collapse'))"
                        x-bind:aria-expanded="collapsed ? 'false' : 'true'"
                        title="{{ __('filament-telegram-support-chat::support-chat.list.collapse') }}"
                    >
                        <x-filament::icon icon="heroicon-m-chevron-double-left" class="ftsc-icon" x-show="! collapsed" />
                        <x-filament::icon icon="heroicon-m-chevron-double-right" class="ftsc-icon" x-show="collapsed" x-cloak />
                    </button>
                </div>
            </header>

            <livewire:filament-telegram-support-chat.conversation-list :selected-id="$conversationId" wire:key="ftsc-list" />
        </aside>

        <section @class(['ftsc-pane ftsc-pane-thread', 'ftsc-hide-mobile' => blank($conversationId)])>
            @if ($conversationId)
                <livewire:filament-telegram-support-chat.conversation-thread :conversation-id="$conversationId" :wire:key="'ftsc-thread-'.$conversationId" />
            @else
                <div class="ftsc-empty">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="ftsc-empty-icon" />
                    <p class="ftsc-empty-title">{{ __('filament-telegram-support-chat::support-chat.empty.select_title') }}</p>
                    <p class="ftsc-empty-text">{{ __('filament-telegram-support-chat::support-chat.empty.select_text') }}</p>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
