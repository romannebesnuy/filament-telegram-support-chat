<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Numbers for the Reports page over one period.
 *
 * A response time runs from the first unanswered inbound message to the next
 * staff reply in the same conversation; it is credited to whoever replied.
 *
 * @phpstan-type StaffRow array{id: string, name: string, replies: int, notes: int, conversations: int, median_response: int|null}
 * @phpstan-type BotRow array{key: string, inbound: int, replies: int}
 * @phpstan-type DayRow array{date: string, inbound: int, replies: int}
 * @phpstan-type Report array{
 *     inbound: int,
 *     replies: int,
 *     notes: int,
 *     active_conversations: int,
 *     new_conversations: int,
 *     resolved: int,
 *     waiting: int,
 *     responses: int,
 *     median_response: int|null,
 *     average_response: int|null,
 *     within_hour_percent: int|null,
 *     staff: list<StaffRow>,
 *     bots: list<BotRow>,
 *     days: list<DayRow>,
 * }
 */
final class SupportChatStats
{
    /**
     * @return Report
     */
    public function build(CarbonInterface $from, CarbonInterface $to, ?string $timezone = null): array
    {
        $timezone ??= (string) config('app.timezone', 'UTC');
        $from = CarbonImmutable::instance($from);
        $to = CarbonImmutable::instance($to);

        $inbound = 0;
        $replies = 0;
        $notes = 0;
        $responseTimes = [];
        /** @var array<string, array{replies: int, notes: int, conversations: array<int, true>, responses: list<int>}> $staff */
        $staff = [];
        /** @var array<string, array{inbound: int, replies: int}> $bots */
        $bots = [];
        $days = $this->emptyDays($from, $to, $timezone);
        $activeConversations = [];

        /** @var array<int, CarbonImmutable> $waitingSince first unanswered inbound per conversation */
        $waitingSince = [];

        $conversations = (new Conversation)->getTable();
        $messages = (new Message)->getTable();

        $rows = Message::query()
            ->join($conversations, $conversations.'.id', '=', $messages.'.conversation_id')
            ->whereBetween($messages.'.created_at', [$from, $to])
            ->orderBy($messages.'.id')
            ->select([$messages.'.id', $messages.'.conversation_id', $messages.'.direction', $messages.'.sent_by_id', $messages.'.created_at', $conversations.'.bot_key'])
            ->toBase()
            ->lazyById(1000, $messages.'.id', 'id');

        foreach ($rows as $row) {
            $conversationId = (int) $row->conversation_id;
            $direction = Direction::tryFrom((string) $row->direction);
            $at = CarbonImmutable::parse((string) $row->created_at);
            $sender = $row->sent_by_id === null ? '' : (string) $row->sent_by_id;
            $botKey = (string) $row->bot_key;
            $day = $at->setTimezone($timezone)->toDateString();

            $bots[$botKey] ??= ['inbound' => 0, 'replies' => 0];
            $staff[$sender] ??= ['replies' => 0, 'notes' => 0, 'conversations' => [], 'responses' => []];

            if ($direction === Direction::Note) {
                $notes++;
                $staff[$sender]['notes']++;

                continue;
            }

            $activeConversations[$conversationId] = true;

            if ($direction === Direction::Inbound) {
                $inbound++;
                $bots[$botKey]['inbound']++;
                $days[$day] ??= ['inbound' => 0, 'replies' => 0];
                $days[$day]['inbound']++;
                $waitingSince[$conversationId] ??= $at;

                continue;
            }

            $replies++;
            $bots[$botKey]['replies']++;
            $days[$day] ??= ['inbound' => 0, 'replies' => 0];
            $days[$day]['replies']++;
            $staff[$sender]['replies']++;
            $staff[$sender]['conversations'][$conversationId] = true;

            if (isset($waitingSince[$conversationId])) {
                $seconds = max(0, $at->getTimestamp() - $waitingSince[$conversationId]->getTimestamp());
                $responseTimes[] = $seconds;
                $staff[$sender]['responses'][] = $seconds;
                unset($waitingSince[$conversationId]);
            }
        }

        $responses = count($responseTimes);

        return [
            'inbound' => $inbound,
            'replies' => $replies,
            'notes' => $notes,
            'active_conversations' => count($activeConversations),
            'new_conversations' => Conversation::query()->whereBetween('created_at', [$from, $to])->count(),
            'resolved' => Conversation::query()->whereBetween('resolved_at', [$from, $to])->count(),
            'waiting' => Conversation::query()
                ->whereEffectiveStatus(ConversationStatus::Open)
                ->whereNull('hidden_at')
                ->where('last_message_direction', Direction::Inbound->value)
                ->count(),
            'responses' => $responses,
            'median_response' => self::median($responseTimes),
            'average_response' => $responses > 0 ? (int) round(array_sum($responseTimes) / $responses) : null,
            'within_hour_percent' => $responses > 0
                ? (int) round(100 * count(array_filter($responseTimes, fn (int $seconds): bool => $seconds <= 3600)) / $responses)
                : null,
            'staff' => $this->staffRows($staff),
            'bots' => $this->botRows($bots),
            'days' => array_map(
                fn (string $date, array $counts): array => ['date' => $date, 'inbound' => $counts['inbound'], 'replies' => $counts['replies']],
                array_keys($days),
                $days,
            ),
        ];
    }

    /**
     * @param  list<int>  $values
     */
    public static function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1
            ? $values[$middle]
            : (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }

    /**
     * "45s", "12m", "3h 20m", "2d 4h".
     */
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        if ($seconds < 60) {
            return __('filament-telegram-support-chat::support-chat.reports.seconds', ['count' => $seconds]);
        }

        if ($seconds < 3600) {
            return __('filament-telegram-support-chat::support-chat.reports.minutes', ['count' => intdiv($seconds, 60)]);
        }

        if ($seconds < 86400) {
            return __('filament-telegram-support-chat::support-chat.reports.hours', ['hours' => intdiv($seconds, 3600), 'minutes' => intdiv($seconds % 3600, 60)]);
        }

        return __('filament-telegram-support-chat::support-chat.reports.days', ['days' => intdiv($seconds, 86400), 'hours' => intdiv($seconds % 86400, 3600)]);
    }

    /**
     * @return array<string, array{inbound: int, replies: int}>
     */
    private function emptyDays(CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $days = [];
        $day = $from->setTimezone($timezone)->startOfDay();
        $last = $to->setTimezone($timezone)->startOfDay();

        while ($day->lessThanOrEqualTo($last) && count($days) < 400) {
            $days[$day->toDateString()] = ['inbound' => 0, 'replies' => 0];
            $day = $day->addDay();
        }

        return $days;
    }

    /**
     * @param  array<string, array{replies: int, notes: int, conversations: array<int, true>, responses: list<int>}>  $staff
     * @return list<StaffRow>
     */
    private function staffRows(array $staff): array
    {
        $staff = array_filter($staff, fn (array $row, string $id): bool => $id !== '' && ($row['replies'] > 0 || $row['notes'] > 0), ARRAY_FILTER_USE_BOTH);

        /** @var class-string<Model> $userModel */
        $userModel = config('support-chat.user_model');
        $names = $staff === [] ? [] : $userModel::query()->whereKey(array_keys($staff))->get()
            ->mapWithKeys(fn (Model $user): array => [(string) $user->getKey() => (string) $user->getAttribute('name')])
            ->all();

        $rows = [];

        foreach ($staff as $id => $row) {
            $rows[] = [
                'id' => (string) $id,
                'name' => $names[(string) $id] ?? '#'.$id,
                'replies' => $row['replies'],
                'notes' => $row['notes'],
                'conversations' => count($row['conversations']),
                'median_response' => self::median($row['responses']),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$b['replies'], $a['name']] <=> [$a['replies'], $b['name']]);

        return $rows;
    }

    /**
     * @param  array<string, array{inbound: int, replies: int}>  $bots
     * @return list<BotRow>
     */
    private function botRows(array $bots): array
    {
        $rows = [];

        foreach ($bots as $key => $counts) {
            if ($counts['inbound'] > 0 || $counts['replies'] > 0) {
                $rows[] = ['key' => (string) $key, ...$counts];
            }
        }

        usort($rows, fn (array $a, array $b): int => ($b['inbound'] + $b['replies']) <=> ($a['inbound'] + $a['replies']));

        return $rows;
    }
}
