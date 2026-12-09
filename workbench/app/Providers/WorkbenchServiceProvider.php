<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use Workbench\App\Models\User;
use Workbench\App\SupportChat\DemoDirectory;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DemoDirectory::class);
        $this->app->bind(ParticipantProvider::class, DemoDirectory::class);
        $this->app->bind(BotProvider::class, DemoDirectory::class);
        $this->app->bind(MessageTransport::class, DemoDirectory::class);

        config()->set('auth.providers.users.model', User::class);
        config()->set('support-chat.user_model', User::class);
    }
}
