<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use UnitEnum;

class SupportChat extends Page
{
    protected string $view = 'filament-telegram-support-chat::pages.support-chat';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    #[Override]
    public static function getSlug(?Panel $panel = null): string
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        if ($panel?->hasPlugin(FilamentTelegramSupportChatPlugin::ID)) {
            /** @var FilamentTelegramSupportChatPlugin $plugin */
            $plugin = $panel->getPlugin(FilamentTelegramSupportChatPlugin::ID);

            return $plugin->getSlug();
        }

        return 'support-chat';
    }

    #[Override]
    public static function canAccess(): bool
    {
        return static::plugin()->isAuthorized();
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return static::plugin()->shouldRegisterNavigation();
    }

    #[Override]
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::plugin()->getNavigationGroup();
    }

    #[Override]
    public static function getNavigationSort(): ?int
    {
        return static::plugin()->getNavigationSort();
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.navigation_label');
    }

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return __('filament-telegram-support-chat::support-chat.title');
    }

    #[Override]
    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    #[Override]
    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /**
     * @return array<string>
     */
    #[Override]
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'ftsc-page'];
    }

    protected static function plugin(): FilamentTelegramSupportChatPlugin
    {
        return FilamentTelegramSupportChatPlugin::get();
    }
}
