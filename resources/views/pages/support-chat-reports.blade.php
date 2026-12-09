@php
    use RomanNebesnuy\FilamentTelegramSupportChat\Support\SupportChatStats;

    $t = fn (string $key, array $replace = []): string => __('filament-telegram-support-chat::support-chat.reports.'.$key, $replace);
    $cards = [
        ['label' => $t('inbound'), 'value' => number_format($report['inbound']), 'icon' => 'heroicon-o-arrow-down-left'],
        ['label' => $t('replies'), 'value' => number_format($report['replies']), 'icon' => 'heroicon-o-arrow-up-right'],
        ['label' => $t('active_conversations'), 'value' => number_format($report['active_conversations']), 'icon' => 'heroicon-o-chat-bubble-left-right'],
        ['label' => $t('new_conversations'), 'value' => number_format($report['new_conversations']), 'icon' => 'heroicon-o-user-plus'],
        ['label' => $t('median_response'), 'value' => SupportChatStats::duration($report['median_response']), 'icon' => 'heroicon-o-clock'],
        ['label' => $t('average_response'), 'value' => SupportChatStats::duration($report['average_response']), 'icon' => 'heroicon-o-clock'],
        ['label' => $t('within_hour'), 'value' => $report['within_hour_percent'] === null ? '—' : $report['within_hour_percent'].'%', 'icon' => 'heroicon-o-bolt'],
        ['label' => $t('resolved'), 'value' => number_format($report['resolved']), 'icon' => 'heroicon-o-check-circle'],
        ['label' => $t('waiting'), 'value' => number_format($report['waiting']), 'icon' => 'heroicon-o-exclamation-circle', 'hint' => $t('waiting_hint')],
        ['label' => $t('notes'), 'value' => number_format($report['notes']), 'icon' => 'heroicon-o-pencil-square'],
    ];
@endphp

<x-filament-panels::page>
    <div class="ftsc-reports">
        <div class="ftsc-report-periods" role="radiogroup" aria-label="{{ $t('period') }}">
            @foreach ($periods as $period)
                <button
                    type="button"
                    role="radio"
                    aria-checked="{{ $period === $activeDays ? 'true' : 'false' }}"
                    wire:click="setPeriod({{ $period }})"
                    @class(['ftsc-report-period', 'is-active' => $period === $activeDays])
                    data-ftsc-period="{{ $period }}"
                >{{ $t('last_days', ['count' => $period]) }}</button>
            @endforeach
        </div>

        <div class="ftsc-report-cards">
            @foreach ($cards as $card)
                <div class="ftsc-report-card" @isset($card['hint']) title="{{ $card['hint'] }}" @endisset>
                    <span class="ftsc-report-card-label">
                        <x-filament::icon :icon="$card['icon']" class="ftsc-icon-sm" />
                        {{ $card['label'] }}
                    </span>
                    <span class="ftsc-report-card-value">{{ $card['value'] }}</span>
                </div>
            @endforeach
        </div>

        <section class="ftsc-report-section">
            <header class="ftsc-report-section-head">
                <h2>{{ $t('daily') }}</h2>
                <span class="ftsc-report-legend">
                    <span><i class="is-inbound"></i>{{ $t('inbound') }}</span>
                    <span><i class="is-replies"></i>{{ $t('replies') }}</span>
                </span>
            </header>
            <div class="ftsc-report-chart" role="img" aria-label="{{ $t('daily') }}">
                @foreach ($report['days'] as $day)
                    @php $date = \Carbon\CarbonImmutable::parse($day['date']); @endphp
                    <div class="ftsc-report-bar" title="{{ $date->format('d.m.Y') }}: {{ $t('inbound') }} {{ $day['inbound'] }}, {{ $t('replies') }} {{ $day['replies'] }}">
                        <div class="ftsc-report-bar-pair">
                            <span class="is-inbound" style="height: {{ round(100 * $day['inbound'] / $maxDaily, 1) }}%"></span>
                            <span class="is-replies" style="height: {{ round(100 * $day['replies'] / $maxDaily, 1) }}%"></span>
                        </div>
                        @if (count($report['days']) <= 31 || $date->day === 1 || $loop->first)
                            <span class="ftsc-report-bar-label">{{ $date->format(count($report['days']) <= 31 ? 'd' : 'd.m') }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <div class="ftsc-report-grid">
            <section class="ftsc-report-section">
                <header class="ftsc-report-section-head"><h2>{{ $t('by_staff') }}</h2></header>
                @if ($report['staff'] === [])
                    <p class="ftsc-empty-text">{{ $t('no_data') }}</p>
                @else
                    <table class="ftsc-report-table">
                        <thead>
                            <tr>
                                <th>{{ $t('staff') }}</th>
                                <th>{{ $t('replies') }}</th>
                                <th>{{ $t('conversations') }}</th>
                                <th>{{ $t('notes') }}</th>
                                <th>{{ $t('median_response') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['staff'] as $row)
                                <tr>
                                    <td dir="auto">{{ $row['name'] }}</td>
                                    <td>{{ number_format($row['replies']) }}</td>
                                    <td>{{ number_format($row['conversations']) }}</td>
                                    <td>{{ number_format($row['notes']) }}</td>
                                    <td>{{ SupportChatStats::duration($row['median_response']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="ftsc-report-section">
                <header class="ftsc-report-section-head"><h2>{{ $t('by_bot') }}</h2></header>
                @if ($report['bots'] === [])
                    <p class="ftsc-empty-text">{{ $t('no_data') }}</p>
                @else
                    <table class="ftsc-report-table">
                        <thead>
                            <tr>
                                <th>{{ $t('bot') }}</th>
                                <th>{{ $t('inbound') }}</th>
                                <th>{{ $t('replies') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['bots'] as $row)
                                <tr>
                                    <td>{{ $botLabels[$row['key']] ?? $row['key'] }}</td>
                                    <td>{{ number_format($row['inbound']) }}</td>
                                    <td>{{ number_format($row['replies']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>

        <p class="ftsc-report-footnote">{{ $t('footnote') }}</p>
    </div>
</x-filament-panels::page>
