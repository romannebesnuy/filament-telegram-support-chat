<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Opens, resolves or snoozes a conversation. A new inbound message opens it again.
 */
final class SetConversationStatus
{
    public function handle(Conversation $conversation, ConversationStatus $status, ?CarbonInterface $snoozedUntil = null): Conversation
    {
        if ($status === ConversationStatus::Snoozed && ($snoozedUntil === null || $snoozedUntil->isPast())) {
            throw new InvalidArgumentException('A snooze needs a moment in the future.');
        }

        $conversation->forceFill([
            'status' => $status,
            'snoozed_until' => $status === ConversationStatus::Snoozed ? CarbonImmutable::instance($snoozedUntil) : null,
            'resolved_at' => $status === ConversationStatus::Resolved ? CarbonImmutable::now() : $conversation->resolved_at,
        ])->save();

        return $conversation;
    }
}
