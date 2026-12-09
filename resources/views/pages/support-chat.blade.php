<x-filament-panels::page>
    <div
        class="ftsc-scope ftsc-root"
        data-ftsc-root
        wire:ignore.self
        x-data="{
            fit() {
                const top = this.$el.getBoundingClientRect().top + window.scrollY
                this.$el.style.height = `calc(100dvh - ${Math.round(top)}px - 1rem)`
            },
        }"
        x-init="fit()"
        x-on:resize.window.debounce.100ms="fit()"
    >
        <aside @class(['ftsc-pane ftsc-pane-list', 'ftsc-hide-mobile' => filled($conversationId)])>
            <header class="ftsc-pane-header">
                <h1 class="ftsc-title">{{ __('filament-telegram-support-chat::support-chat.title') }}</h1>
                {{ $this->newChatAction }}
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
