<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\SupportChatStats;
use UnitEnum;

/**
 * Support chat activity, response times and per-staff numbers for a period.
 */
class SupportChatReports extends Page
{
    /** @var list<int> */
    public const array PERIODS = [7, 30, 90];

    protected string $view = 'filament-telegram-support-chat::pages.support-chat-reports';

    protected static ?string $slug = 'support-chat-reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    #[Url(as: 'days', except: 30)]
    public int $days = 30;

    #[Override]
    public static function canAccess(): bool
    {
        return FilamentTelegramSupportChatPlugin::get()->isAuthorized();
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return FilamentTelegramSupportChatPlugin::get()->shouldRegisterNavigation();
    }

    #[Override]
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentTelegramSupportChatPlugin::get()->getNavigationGroup();
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.reports.navigation_label');
    }

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return __('filament-telegram-support-chat::support-chat.reports.title');
    }

    public function setPeriod(int $days): void
    {
        $this->days = in_array($days, self::PERIODS, true) ? $days : 30;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $days = in_array($this->days, self::PERIODS, true) ? $this->days : 30;
        $timezone = DisplayTimezone::name();
        $to = CarbonImmutable::now();
        $from = $to->setTimezone($timezone)->subDays($days - 1)->startOfDay();

        $report = Cache::remember(
            // Recomputed at most every five minutes.
            'filament-telegram-support-chat.report.'.$days.'.'.$to->format('YmdH').'.'.intdiv((int) $to->format('i'), 5),
            300,
            fn (): array => resolve(SupportChatStats::class)->build($from, $to, $timezone),
        );
        $bots = resolve(BotProvider::class);

        return [
            'report' => $report,
            'periods' => self::PERIODS,
            'activeDays' => $days,
            'botLabels' => collect($report['bots'])->mapWithKeys(fn (array $row): array => [$row['key'] => $bots->label($row['key'])])->all(),
            'maxDaily' => max(1, ...array_map(fn (array $day): int => max($day['inbound'], $day['replies']), $report['days'] ?: [['inbound' => 0, 'replies' => 0]])),
        ];
    }
}
