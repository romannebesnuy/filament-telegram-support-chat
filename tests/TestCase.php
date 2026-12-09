<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\SupportChatServiceProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures\FakeBotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures\FakeParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures\FakeTransport;
use Workbench\App\Models\User;
use Workbench\App\Providers\Filament\AdminPanelProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use WithWorkbench;

    protected FakeParticipantProvider $participants;

    protected FakeBotProvider $bots;

    protected FakeTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();

        $this->participants = new FakeParticipantProvider;
        $this->bots = new FakeBotProvider;
        $this->transport = new FakeTransport;

        $this->app->instance(ParticipantProvider::class, $this->participants);
        $this->app->instance(BotProvider::class, $this->bots);
        $this->app->instance(MessageTransport::class, $this->transport);
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            SupportChatServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function ignorePackageDiscoveriesFrom(): array
    {
        return [];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('support-chat.user_model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();

        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }

    protected function makeUser(string $email = 'staff@example.com'): User
    {
        return User::query()->forceCreate([
            'name' => 'Staff',
            'email' => $email,
            'password' => 'secret-password',
        ]);
    }
}
