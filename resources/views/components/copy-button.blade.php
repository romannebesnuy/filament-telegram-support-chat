@props(['value', 'label'])

@php
    $copiedLabel = __('filament-telegram-support-chat::support-chat.thread.copied');
@endphp

<button
    type="button"
    {{ $attributes->class(['ftsc-copy']) }}
    x-data="{
        copied: false,
        timer: null,
        copy() {
            if (! navigator.clipboard) return
            navigator.clipboard.writeText(@js($value)).then(() => {
                this.copied = true
                clearTimeout(this.timer)
                this.timer = setTimeout(() => this.copied = false, 1500)
            })
        },
    }"
    x-on:click.stop="copy()"
    x-bind:class="{ 'is-copied': copied }"
    x-bind:title="copied ? @js($copiedLabel) : @js($label)"
    title="{{ $label }}"
    aria-label="{{ $label }}"
>
    <x-filament::icon icon="heroicon-m-clipboard" class="ftsc-icon-xs" x-show="! copied" />
    <x-filament::icon icon="heroicon-m-clipboard-document-check" class="ftsc-icon-xs" x-show="copied" x-cloak />
    <span class="ftsc-sr-only" aria-live="polite" x-text="copied ? @js($copiedLabel) : ''"></span>
</button>
