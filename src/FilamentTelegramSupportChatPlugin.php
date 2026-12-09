<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages\SupportChat;
use UnitEnum;

class FilamentTelegramSupportChatPlugin implements Plugin
{
    use EvaluatesClosures;

    public const string ID = 'filament-telegram-support-chat';

    protected ?Closure $authorizeUsing = null;

    protected string|UnitEnum|Closure|null $navigationGroup = null;

    protected int|Closure|null $navigationSort = null;

    protected bool|Closure $registerNavigation = true;

    protected string $slug = 'support-chat';

    protected int $activeWindowDays = 7;

    protected int $listPollSeconds = 15;

    protected int $threadPollSeconds = 5;

    protected bool $sound = false;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(static::ID);

        return $plugin;
    }

    public function getId(): string
    {
        return static::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->pages([
            SupportChat::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }

    /**
     * @param  Closure(): bool  $callback
     */
    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function navigationGroup(string|UnitEnum|Closure|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationSort(int|Closure|null $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function registerNavigation(bool|Closure $condition = true): static
    {
        $this->registerNavigation = $condition;

        return $this;
    }

    public function slug(string $slug): static
    {
        $this->slug = trim($slug, '/');

        return $this;
    }

    public function activeWindowDays(int $days): static
    {
        $this->activeWindowDays = max(0, $days);

        return $this;
    }

    public function pollIntervals(int $list = 15, int $thread = 5): static
    {
        $this->listPollSeconds = max(1, $list);
        $this->threadPollSeconds = max(1, $thread);

        return $this;
    }

    public function sound(bool $enabled = true): static
    {
        $this->sound = $enabled;

        return $this;
    }

    public function isAuthorized(): bool
    {
        if (! $this->authorizeUsing instanceof Closure) {
            return auth()->check();
        }

        return (bool) $this->evaluate($this->authorizeUsing);
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        /** @var string|UnitEnum|null */
        return $this->evaluate($this->navigationGroup);
    }

    public function getNavigationSort(): ?int
    {
        /** @var int|null */
        return $this->evaluate($this->navigationSort);
    }

    public function shouldRegisterNavigation(): bool
    {
        return (bool) $this->evaluate($this->registerNavigation);
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getActiveWindowDays(): int
    {
        return $this->activeWindowDays;
    }

    public function getListPollSeconds(): int
    {
        return $this->listPollSeconds;
    }

    public function getThreadPollSeconds(): int
    {
        return $this->threadPollSeconds;
    }

    public function hasSound(): bool
    {
        return $this->sound;
    }
}
