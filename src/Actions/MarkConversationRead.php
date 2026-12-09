<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Moves the staff read pointer forward to the newest inbound message.
 * The pointer never moves backward.
 */
final class MarkConversationRead
{
    public function handle(Conversation $conversation, ?Authenticatable $reader = null): bool
    {
        // Reading also clears a manual "mark as unread" flag.
        $flagCleared = $conversation->marked_unread_at !== null
            && Conversation::query()->whereKey($conversation->getKey())->whereNotNull('marked_unread_at')->update(['marked_unread_at' => null]) > 0;

        if ($flagCleared) {
            $conversation->marked_unread_at = null;
        }

        $latestInbound = $conversation->messages()
            ->where('direction', Direction::Inbound->value)
            ->latest('id')
            ->first();

        if (! $latestInbound instanceof Message) {
            return $flagCleared;
        }

        $previous = $conversation->staff_read_message_id;
        $readerId = $reader?->getAuthIdentifier();

        $updated = Conversation::query()
            ->whereKey($conversation->getKey())
            ->where(fn ($query) => $query
                ->whereNull('staff_read_message_id')
                ->orWhere('staff_read_message_id', '<', $latestInbound->id))
            ->update([
                'staff_read_message_id' => $latestInbound->id,
                'staff_read_at' => CarbonImmutable::now(),
                'staff_read_by_id' => is_int($readerId) || is_string($readerId) ? $readerId : null,
            ]);

        if ($updated === 0) {
            return $flagCleared;
        }

        $conversation->refresh();

        ConversationRead::dispatch(
            $conversation,
            is_int($readerId) || is_string($readerId) ? $readerId : null,
            $latestInbound->id,
            $latestInbound->created_at,
            $previous,
        );

        return true;
    }
}
