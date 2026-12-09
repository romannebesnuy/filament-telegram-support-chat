<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Jobs\DeliverReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Re-queues a failed reply. Blocked replies are never retried.
 */
final class RetryReply
{
    public function handle(Message $message): bool
    {
        $updated = Message::query()
            ->whereKey($message->getKey())
            ->where('status', DeliveryStatus::Failed->value)
            ->update(['status' => DeliveryStatus::Pending->value, 'failure_reason' => null]);

        if ($updated === 0) {
            return false;
        }

        $message->refresh();

        DeliverReply::dispatch($message->id);

        return true;
    }
}
