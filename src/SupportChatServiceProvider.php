<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class SupportChatServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-telegram-support-chat';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile('support-chat')
            ->hasViews()
            ->hasTranslations();
    }
}
