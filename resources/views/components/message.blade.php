@props(['message', 'firstInGroup' => true, 'lastInGroup' => true, 'participantName' => null])

@php
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
    use RomanNebesnuy\FilamentTelegramSupportChat\Support\MessageText;

    $isInbound = $message->isInbound();
    $isNote = $message->isNote();
    $isDeleted = $message->isDeleted();
    $canEdit = $message->canBeEdited();
    $canDelete = $message->canBeDeleted();
    $editHistory = $message->editHistory();
    $status = $message->status;
    $time = $message->created_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name());
    $senderName = $message->sender?->getAttribute('name');
    $quoted = $message->replyTo;
    $quotedAuthor = match (true) {
        $quoted === null => null,
        $quoted->isInbound() => $participantName ?? __('filament-telegram-support-chat::support-chat.thread.participant'),
        default => $quoted->sender?->getAttribute('name') ?? __('filament-telegram-support-chat::support-chat.list.you'),
    };
@endphp

<div
    {{ $attributes->class([
        'ftsc-message',
        'is-inbound' => $isInbound,
        'is-outbound' => ! $isInbound,
        'is-note' => $isNote,
        'is-first' => $firstInGroup,
        'is-last' => $lastInGroup,
        'is-problem' => $status->isProblem() && ! $isDeleted,
        'is-deleted' => $isDeleted,
    ]) }}
    data-ftsc-message="{{ $message->id }}"
    data-ftsc-can-reply="{{ $isNote || $isDeleted ? '0' : '1' }}"
    data-ftsc-can-edit="{{ $canEdit ? '1' : '0' }}"
    data-ftsc-can-delete="{{ $canDelete ? '1' : '0' }}"
    x-on:contextmenu.prevent="openMessageMenu($event, $el)"
>
    <div class="ftsc-bubble-row">
        <div class="ftsc-bubble">
            @if ($isNote && $firstInGroup)
                <span class="ftsc-note-label">
                    <x-filament::icon icon="heroicon-m-lock-closed" class="ftsc-icon-xs" />
                    {{ __('filament-telegram-support-chat::support-chat.thread.note_label') }}
                </span>
            @endif

            @if ($isDeleted)
                <span class="ftsc-deleted-label" data-ftsc-deleted="{{ $message->id }}" title="{{ $message->deleted_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m.Y H:i') }}">
                    <x-filament::icon icon="heroicon-m-trash" class="ftsc-icon-xs" />
                    {{ filled($message->deleter?->getAttribute('name'))
                        ? __('filament-telegram-support-chat::support-chat.thread.deleted_by', ['name' => $message->deleter->getAttribute('name'), 'time' => $message->deleted_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m H:i')])
                        : __('filament-telegram-support-chat::support-chat.thread.deleted_at', ['time' => $message->deleted_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m H:i')]) }}
                </span>
            @endif

            @if ($quoted)
                <button type="button" class="ftsc-quote" x-on:click="jumpToMessage({{ $quoted->id }})" data-ftsc-quote="{{ $quoted->id }}">
                    <span class="ftsc-quote-author" dir="auto">{{ $quotedAuthor }}</span>
                    <span class="ftsc-quote-text" dir="auto">{{ \Illuminate\Support\Str::limit($quoted->summary(), 120) }}</span>
                </button>
            @endif

            @if ($message->hasImage())
                @php($imageUrl = $message->imageUrl())
                @if ($imageUrl)
                    <a href="{{ $imageUrl }}" target="_blank" rel="noopener" class="ftsc-image-link" data-ftsc-image="{{ $message->id }}" x-on:click="if (! ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.button !== 0)) { $event.preventDefault(); openImage($el) }">
                        <img
                            src="{{ $imageUrl }}"
                            alt="{{ __('filament-telegram-support-chat::support-chat.thread.photo') }}"
                            loading="lazy"
                            decoding="async"
                            class="ftsc-image"
                            @if ($message->attachment_width && $message->attachment_height)
                                width="{{ $message->attachment_width }}"
                                height="{{ $message->attachment_height }}"
                            @endif
                        />
                    </a>
                @else
                    <span class="ftsc-image-missing">
                        <x-filament::icon icon="heroicon-o-photo" class="ftsc-icon-sm" />
                        {{ __('filament-telegram-support-chat::support-chat.thread.image_unavailable') }}
                    </span>
                @endif
            @endif

            @if (trim($message->body) !== '')
                <div class="ftsc-bubble-text" dir="auto" data-ftsc-text>{{ MessageText::toHtml($message->body) }}</div>
            @endif
            @if ($editHistory !== [])
                <details class="ftsc-edit-history" data-ftsc-edit-history="{{ $message->id }}">
                    <summary>{{ trans_choice('filament-telegram-support-chat::support-chat.thread.earlier_versions', count($editHistory), ['count' => count($editHistory)]) }}</summary>
                    <ol>
                        @foreach (array_reverse($editHistory) as $version)
                            <li>
                                <time>{{ \Carbon\CarbonImmutable::parse($version['edited_at'])->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m H:i') }}</time>
                                <div class="ftsc-edit-history-text" dir="auto">{{ trim($version['body']) === '' ? '—' : MessageText::toHtml($version['body']) }}</div>
                            </li>
                        @endforeach
                    </ol>
                </details>
            @endif
            <span class="ftsc-bubble-meta">
                @if ($message->isEdited())
                    <span class="ftsc-edited" title="{{ filled($message->editor?->getAttribute('name'))
                        ? __('filament-telegram-support-chat::support-chat.thread.edited_by', ['name' => $message->editor->getAttribute('name'), 'time' => $message->edited_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m.Y H:i')])
                        : $message->edited_at->setTimezone(\RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone::name())->format('d.m.Y H:i') }}">{{ __('filament-telegram-support-chat::support-chat.thread.edited') }}</span>
                @endif
                <time datetime="{{ $time->toIso8601String() }}" title="{{ $time->format('d.m.Y H:i') }}">{{ $time->format('H:i') }}</time>

                @if (! $isInbound && ! $isNote)
                    <span class="ftsc-status" title="{{ $status->getLabel() }}">
                        @switch($status)
                            @case(DeliveryStatus::Pending)
                                <x-filament::icon icon="heroicon-m-clock" class="ftsc-icon-xs" />
                                @break
                            @case(DeliveryStatus::Sent)
                                <x-filament::icon icon="heroicon-m-check" class="ftsc-icon-xs" />
                                @break
                            @default
                                <x-filament::icon icon="heroicon-m-exclamation-triangle" class="ftsc-icon-xs" />
                        @endswitch
                        <span class="ftsc-sr-only">{{ $status->getLabel() }}</span>
                    </span>
                @endif
            </span>
        </div>

        <div class="ftsc-message-actions">
            @unless ($isNote || $isDeleted)
                <button
                    type="button"
                    class="ftsc-reply-button"
                    wire:click="replyTo({{ $message->id }})"
                    data-ftsc-reply="{{ $message->id }}"
                    title="{{ __('filament-telegram-support-chat::support-chat.thread.reply') }}"
                    aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.reply') }}"
                >
                    <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="ftsc-icon-sm" />
                </button>
            @endunless
            @if ($canEdit)
                <button
                    type="button"
                    class="ftsc-reply-button"
                    wire:click="startEdit({{ $message->id }})"
                    data-ftsc-edit="{{ $message->id }}"
                    title="{{ __('filament-telegram-support-chat::support-chat.thread.edit') }}"
                    aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.edit') }}"
                >
                    <x-filament::icon icon="heroicon-m-pencil" class="ftsc-icon-sm" />
                </button>
            @endif
            @if ($canDelete)
                <button
                    type="button"
                    class="ftsc-reply-button is-danger"
                    wire:click="deleteMessage({{ $message->id }})"
                    wire:confirm="{{ $isNote || $status->isProblem() ? __('filament-telegram-support-chat::support-chat.thread.delete_note_confirm') : __('filament-telegram-support-chat::support-chat.thread.delete_confirm') }}"
                    data-ftsc-delete="{{ $message->id }}"
                    title="{{ __('filament-telegram-support-chat::support-chat.thread.delete') }}"
                    aria-label="{{ __('filament-telegram-support-chat::support-chat.thread.delete') }}"
                >
                    <x-filament::icon icon="heroicon-m-trash" class="ftsc-icon-sm" />
                </button>
            @endif
        </div>
    </div>

    @if (! $isInbound && $lastInGroup && filled($senderName))
        <span class="ftsc-message-sender" dir="auto">{{ __($isNote ? 'filament-telegram-support-chat::support-chat.thread.note_by' : 'filament-telegram-support-chat::support-chat.thread.sent_by', ['name' => $senderName]) }}</span>
    @endif

    @if ($status->isProblem() && ! $isDeleted)
        <div class="ftsc-message-problem" role="status">
            <span>{{ $status->getLabel() }}@if ($message->failure_reason): {{ \Illuminate\Support\Str::limit($message->failure_reason, 140) }}@endif</span>
            @if ($status === DeliveryStatus::Failed)
                <button type="button" wire:click="retry({{ $message->id }})">{{ __('filament-telegram-support-chat::support-chat.thread.retry') }}</button>
            @endif
        </div>
    @endif
</div>
