@php
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;

    $assigneeKey = $conversation->assigned_to_id === null ? '' : (string) $conversation->assigned_to_id;
    $myKey = (string) auth()->user()?->getAuthIdentifier();
    $selectedTagIds = $conversationTags->pluck('id')->map(fn ($id): int => (int) $id)->all();
@endphp

<div class="ftsc-thread-toolbar-frame">
<div class="ftsc-thread-toolbar" data-ftsc-thread-toolbar>
    <section class="ftsc-toolbar-section ftsc-toolbar-assignee" aria-labelledby="ftsc-toolbar-assignee-{{ $conversation->id }}">
        <span class="ftsc-toolbar-label" id="ftsc-toolbar-assignee-{{ $conversation->id }}">{{ __('filament-telegram-support-chat::support-chat.thread.assignee') }}</span>
        <div class="ftsc-toolbar-group">
            <x-filament::input.wrapper class="ftsc-assign" prefix-icon="heroicon-m-user-circle">
                <x-filament::input.select
                    data-ftsc-assign
                    aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.assignee') }}"
                    title="{{ __('filament-telegram-support-chat::support-chat.thread.assignee') }}"
                    x-on:change="$wire.assign($event.target.value)"
                >
                    <option value="" @selected($assigneeKey === '')>{{ __('filament-telegram-support-chat::support-chat.thread.unassigned') }}</option>
                    @if ($assigneeKey !== '' && ! array_key_exists($assigneeKey, $assignableUsers))
                        <option value="{{ $assigneeKey }}" selected>{{ $conversation->assignee?->getAttribute('name') ?? '#'.$assigneeKey }}</option>
                    @endif
                    @foreach ($assignableUsers as $userKey => $userName)
                        <option value="{{ $userKey }}" @selected((string) $userKey === $assigneeKey)>{{ $userName }}{{ (string) $userKey === $myKey ? ' ('.__('filament-telegram-support-chat::support-chat.thread.me').')' : '' }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>

            @if ($assigneeKey !== $myKey && array_key_exists($myKey, $assignableUsers))
                <button type="button" class="ftsc-chip-button" wire:click="assignToMe" data-ftsc-assign-me>
                    {{ __('filament-telegram-support-chat::support-chat.thread.assign_to_me') }}
                </button>
            @endif
        </div>
    </section>

    <section class="ftsc-toolbar-section ftsc-toolbar-status" aria-labelledby="ftsc-toolbar-status-{{ $conversation->id }}">
        <span class="ftsc-toolbar-label" id="ftsc-toolbar-status-{{ $conversation->id }}">{{ __('filament-telegram-support-chat::support-chat.thread.status_label') }}</span>
        <div class="ftsc-toolbar-group">
            <x-filament::badge :color="$effectiveStatus->getColor()" :icon="$effectiveStatus->getIcon()" data-ftsc-status="{{ $effectiveStatus->value }}">
                {{ $effectiveStatus === ConversationStatus::Snoozed && $conversation->snoozed_until
                    ? __('filament-telegram-support-chat::support-chat.thread.snoozed_until', ['time' => $conversation->snoozed_until->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m H:i')])
                    : $effectiveStatus->getLabel() }}
            </x-filament::badge>

            @if ($effectiveStatus === ConversationStatus::Open)
                <button type="button" class="ftsc-chip-button is-success" wire:click="setStatus('resolved')" data-ftsc-resolve>
                    <x-filament::icon icon="heroicon-m-check" class="ftsc-icon-xs" />
                    {{ __('filament-telegram-support-chat::support-chat.thread.resolve') }}
                </button>
            @else
                <button type="button" class="ftsc-chip-button" wire:click="setStatus('open')" data-ftsc-reopen>
                    <x-filament::icon icon="heroicon-m-arrow-path" class="ftsc-icon-xs" />
                    {{ __('filament-telegram-support-chat::support-chat.thread.reopen') }}
                </button>
            @endif

            <x-filament::dropdown placement="bottom-end" width="xs">
                <x-slot name="trigger">
                    <button type="button" class="ftsc-chip-button" data-ftsc-snooze>
                        <x-filament::icon icon="heroicon-m-clock" class="ftsc-icon-xs" />
                        {{ __('filament-telegram-support-chat::support-chat.thread.snooze') }}
                    </button>
                </x-slot>
                <x-filament::dropdown.list>
                    @foreach ($snoozePresets as $preset)
                        <x-filament::dropdown.list.item wire:click="setStatus('snoozed', '{{ $preset }}')" x-on:click="close()" data-ftsc-snooze-preset="{{ $preset }}">
                            {{ __('filament-telegram-support-chat::support-chat.thread.snooze_'.$preset) }}
                        </x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        </div>
    </section>

    <section class="ftsc-toolbar-section ftsc-toolbar-tags" aria-labelledby="ftsc-toolbar-tags-{{ $conversation->id }}">
        <span class="ftsc-toolbar-label" id="ftsc-toolbar-tags-{{ $conversation->id }}">{{ __('filament-telegram-support-chat::support-chat.thread.tags') }}</span>
        <div class="ftsc-toolbar-group">
            @foreach ($conversationTags as $tag)
                <span @class(['ftsc-tag', 'is-'.$tag->color]) data-ftsc-tag="{{ $tag->id }}">{{ $tag->name }}</span>
            @endforeach

            <x-filament::dropdown placement="bottom-start" width="xs">
                <x-slot name="trigger">
                    <button type="button" @class(['ftsc-chip-button', 'is-icon-only' => $conversationTags->isNotEmpty()]) data-ftsc-tags-toggle title="{{ __('filament-telegram-support-chat::support-chat.thread.tags') }}">
                        <x-filament::icon icon="heroicon-m-plus" class="ftsc-icon-xs" />
                        @if ($conversationTags->isEmpty())
                            {{ __('filament-telegram-support-chat::support-chat.thread.add_tag') }}
                        @endif
                    </button>
                </x-slot>

                <div
                    class="ftsc-tag-picker"
                    x-data="{ selected: @js($selectedTagIds), newTag: '' }"
                    data-ftsc-tag-picker
                >
                    @foreach ($allTags as $tag)
                        <label class="ftsc-filter-item">
                            <span @class(['ftsc-tag-dot', 'is-'.$tag->color])></span>
                            <span class="ftsc-filter-label">{{ $tag->name }}</span>
                            <input
                                type="checkbox"
                                class="ftsc-filter-check"
                                value="{{ $tag->id }}"
                                x-model.number="selected"
                                x-on:change="$wire.setTags(selected)"
                            />
                        </label>
                    @endforeach
                    <form class="ftsc-tag-new" x-on:submit.prevent="if (newTag.trim() !== '') { $wire.setTags([...selected, newTag.trim()]); newTag = '' }">
                        <input type="text" x-model="newTag" maxlength="50" placeholder="{{ __('filament-telegram-support-chat::support-chat.thread.new_tag') }}" data-ftsc-new-tag />
                        <button type="submit" class="ftsc-icon-button" aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.create_tag') }}">
                            <x-filament::icon icon="heroicon-m-plus" class="ftsc-icon-sm" />
                        </button>
                    </form>
                </div>
            </x-filament::dropdown>
        </div>
    </section>

    <button
        type="button"
        class="ftsc-icon-button ftsc-toolbar-search"
        x-on:click="toggleSearch()"
        x-bind:class="{ 'is-open': searchOpen }"
        data-ftsc-search-toggle
        title="{{ __('filament-telegram-support-chat::support-chat.thread.search') }}"
        aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.search') }}"
    >
        <x-filament::icon icon="heroicon-m-magnifying-glass" class="ftsc-icon" />
    </button>
</div>
</div>
