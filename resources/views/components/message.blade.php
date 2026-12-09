@props(['message', 'firstInGroup' => true, 'lastInGroup' => true])

@php
    use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
    use RomanNebesnuy\FilamentTelegramSupportChat\Support\MessageText;

    $isInbound = $message->isInbound();
    $status = $message->status;
    $time = $message->created_at->setTimezone(config('app.timezone'));
    $senderName = $message->sender?->getAttribute('name');
@endphp

<div {{ $attributes->class([
    'ftsc-message',
    'is-inbound' => $isInbound,
    'is-outbound' => ! $isInbound,
    'is-first' => $firstInGroup,
    'is-last' => $lastInGroup,
    'is-problem' => $status->isProblem(),
]) }}>
    @if (! $isInbound && $firstInGroup && filled($senderName))
        <span class="ftsc-message-sender" dir="auto">{{ $senderName }}</span>
    @endif

    <div class="ftsc-bubble">
        <div class="ftsc-bubble-text" dir="auto">{{ MessageText::toHtml($message->body) }}</div>
        <span class="ftsc-bubble-meta">
            <time datetime="{{ $time->toIso8601String() }}" title="{{ $time->format('d.m.Y H:i') }}">{{ $time->format('H:i') }}</time>

            @unless ($isInbound)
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
            @endunless
        </span>
    </div>

    @if ($status->isProblem())
        <div class="ftsc-message-problem" role="status">
            <span>{{ $status->getLabel() }}@if ($message->failure_reason): {{ \Illuminate\Support\Str::limit($message->failure_reason, 140) }}@endif</span>
            @if ($status === DeliveryStatus::Failed)
                <button type="button" wire:click="retry({{ $message->id }})">{{ __('filament-telegram-support-chat::support-chat.thread.retry') }}</button>
            @endif
        </div>
    @endif
</div>
