<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat;

use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Contracts\Foundation\Application;
use Livewire\Livewire;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Exceptions\MissingConfiguration;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationList;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationThread;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class SupportChatServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-telegram-support-chat';

    /**
     * Contracts resolved from class names in config. Bind a contract yourself
     * in a service provider to override it.
     *
     * @var array<class-string, string>
     */
    private const array CONFIGURED_CONTRACTS = [
        ParticipantProvider::class => 'participant_provider',
        BotProvider::class => 'bot_provider',
        MessageTransport::class => 'transport',
        BotTokenResolver::class => 'telegram.token_resolver',
    ];

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile('support-chat')
            ->hasViews()
            ->hasTranslations()
            ->hasMigrations(['create_support_chat_tables', 'add_hidden_at_to_support_chat_conversations', 'add_marked_unread_at_to_support_chat_conversations', 'add_team_inbox_to_support_chat_tables', 'add_attachments_to_support_chat_messages', 'add_edits_to_support_chat_messages']);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(SupportChat::class);

        foreach (self::CONFIGURED_CONTRACTS as $contract => $configKey) {
            $this->app->bindIf($contract, function (Application $app) use ($contract, $configKey): object {
                $class = config('support-chat.'.$configKey);

                if (! is_string($class) || $class === '') {
                    throw MissingConfiguration::for($contract, $configKey);
                }

                return $app->make($class);
            });
        }
    }

    public function packageBooted(): void
    {
        Livewire::component('filament-telegram-support-chat.conversation-list', ConversationList::class);
        Livewire::component('filament-telegram-support-chat.conversation-thread', ConversationThread::class);

        FilamentAsset::register([
            Css::make('support-chat', __DIR__.'/../resources/dist/support-chat.css'),
        ], 'romannebesnuy/filament-telegram-support-chat');
    }
}
