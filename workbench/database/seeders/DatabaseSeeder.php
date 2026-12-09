<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use Workbench\App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $staff = User::query()->firstOrCreate(['email' => 'staff@example.com'], ['name' => 'Olga (staff)', 'password' => bcrypt('password')]);
        $now = CarbonImmutable::now();

        $this->thread('1', 'news', [
            [Direction::Inbound, 'Добрий день! Чи буде лекція в неділю?', $now->subMinutes(42)],
            [Direction::Outbound, 'Так, о 18:00. Реєстрація тут: https://example.com/events/42', $now->subMinutes(40), $staff],
            [Direction::Outbound, 'Можемо зарезервувати вам місце.', $now->subMinutes(39), $staff],
            [Direction::Inbound, 'Чудово, дякую! Буду з подругою.', $now->subMinutes(5)],
            [Direction::Inbound, 'Це можливо?', $now->subMinutes(4)],
        ], readUpTo: 1);

        $this->thread('2', 'news', [
            [Direction::Inbound, 'Hi, how do I unsubscribe from Friday news?', $now->subDay()->setTime(9, 15)],
            [Direction::Outbound, 'Hi Ivan! Just send /stop to the bot, or tell me and I will do it.', $now->subDay()->setTime(9, 30), $staff],
        ]);

        $this->thread('3', 'events', [
            [Direction::Inbound, 'שלום! Is the Shabbat dinner kosher?', $now->subDays(3)->setTime(19, 2)],
        ], readUpTo: 0);

        $this->thread('5', 'news', [
            [Direction::Inbound, 'Thanks for the reminder.', $now->subDays(20)],
            [Direction::Outbound, 'Please fail this one to show the retry state', $now->subDays(20)->addMinute(), $staff, DeliveryStatus::Failed],
        ]);

        $this->thread('4', 'news', [
            [Direction::Inbound, 'Дякую за новини!', $now->subDays(45)],
        ]);
    }

    /**
     * @param  list<array{0: Direction, 1: string, 2: CarbonImmutable, 3?: User, 4?: DeliveryStatus}>  $messages
     */
    private function thread(string $personId, string $botKey, array $messages, ?int $readUpTo = null): void
    {
        $key = new ParticipantKey('person', $personId);
        $conversation = SupportChat::conversationFor($key, $botKey, '10'.$personId.'0');

        foreach ($messages as $index => $row) {
            [$direction, $body, $at] = $row;

            if ($direction === Direction::Inbound) {
                SupportChat::recordInbound($key, $botKey, '10'.$personId.'0', $body, at: $at);

                continue;
            }

            $conversation->messages()->create([
                'direction' => Direction::Outbound,
                'body' => $body,
                'status' => $row[4] ?? DeliveryStatus::Sent,
                'failure_reason' => ($row[4] ?? null) === DeliveryStatus::Failed ? 'Bad Request: chat not found' : null,
                'sent_by_id' => $row[3]->getKey(),
                'sent_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            $conversation->refresh()->forceFill([
                'last_message_at' => $at,
                'last_reply_at' => $at,
                'last_message_preview' => Conversation::previewOf($body),
                'last_message_direction' => Direction::Outbound,
            ])->save();
        }

        $inboundIds = $conversation->messages()->where('direction', Direction::Inbound->value)->orderBy('id')->pluck('id');
        $pointer = $readUpTo === null ? $inboundIds->last() : $inboundIds->get($readUpTo - 1);
        $conversation->forceFill(['staff_read_message_id' => $pointer])->save();
    }
}
