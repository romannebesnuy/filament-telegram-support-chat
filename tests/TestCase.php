<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;
use RomanNebesnuy\FilamentTelegramSupportChat\SupportChatServiceProvider;
use Workbench\App\Models\User;
use Workbench\App\Providers\Filament\AdminPanelProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use WithWorkbench;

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
