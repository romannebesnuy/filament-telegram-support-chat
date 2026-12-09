<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Turns an ordered list of messages into render items in one pass: day
 * separators, a "New messages" divider and sender groups.
 *
 * @phpstan-type DayItem array{type: 'day', key: string, label: string}
 * @phpstan-type UnreadItem array{type: 'unread', key: string}
 * @phpstan-type MessageItem array{type: 'message', key: string, message: Message, firstInGroup: bool, lastInGroup: bool}
 */
final class ThreadItems
{
    public const int GROUP_GAP_SECONDS = 300;

    /**
     * @param  iterable<Message>  $messages  oldest first
     * @param  int|null  $readPointer  staff read pointer; inbound messages above it are unread
     * @return list<DayItem|UnreadItem|MessageItem>
     */
    public static function build(iterable $messages, ?int $readPointer = null, ?CarbonInterface $now = null, ?string $timezone = null): array
    {
        $timezone ??= (string) config('app.timezone', 'UTC');
        $items = [];
        $previous = null;
        $previousDay = null;
        $unreadPlaced = false;
        $lastMessageIndex = null;

        foreach ($messages as $message) {
            $createdAt = CarbonImmutable::instance($message->created_at)->setTimezone($timezone);
            $day = $createdAt->toDateString();
            $startsNewDay = $day !== $previousDay;

            if ($startsNewDay) {
                $items[] = ['type' => 'day', 'key' => 'day-'.$day, 'label' => RelativeTime::day($createdAt, $now, $timezone)];
                $previousDay = $day;
            }

            $isUnread = $message->isInbound() && $message->id > ($readPointer ?? 0);
            $placesUnread = $isUnread && ! $unreadPlaced;

            if ($placesUnread) {
                $items[] = ['type' => 'unread', 'key' => 'unread'];
                $unreadPlaced = true;
            }

            $continuesGroup = $previous instanceof Message
                && ! $startsNewDay
                && ! $placesUnread
                && self::sameSender($previous, $message)
                && $message->created_at->getTimestamp() - $previous->created_at->getTimestamp() <= self::GROUP_GAP_SECONDS;

            if (! $continuesGroup && $lastMessageIndex !== null) {
                $items[$lastMessageIndex]['lastInGroup'] = true;
            }

            $items[] = [
                'type' => 'message',
                'key' => 'msg-'.$message->id,
                'message' => $message,
                'firstInGroup' => ! $continuesGroup,
                'lastInGroup' => false,
            ];

            $lastMessageIndex = array_key_last($items);
            $previous = $message;
        }

        if ($lastMessageIndex !== null) {
            $items[$lastMessageIndex]['lastInGroup'] = true;
        }

        /** @var list<DayItem|UnreadItem|MessageItem> $items */
        return $items;
    }

    private static function sameSender(Message $a, Message $b): bool
    {
        if ($a->direction !== $b->direction) {
            return false;
        }

        return $a->isInbound() || (string) $a->sent_by_id === (string) $b->sent_by_id;
    }
}
