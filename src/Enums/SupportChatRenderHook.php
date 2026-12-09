<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Enums;

/**
 * Render hook names for adding your own markup to the support chat.
 * Register with FilamentView::registerRenderHook(SupportChatRenderHook::ThreadHeaderActions, fn () => ...).
 */
final class SupportChatRenderHook
{
    public const string ThreadHeaderActions = 'filament-telegram-support-chat::thread.header.actions';

    public const string ComposerBefore = 'filament-telegram-support-chat::composer.before';

    public const string ComposerAfter = 'filament-telegram-support-chat::composer.after';

    public const string ListRowAfterName = 'filament-telegram-support-chat::list.row.after-name';
}
