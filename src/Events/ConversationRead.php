<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * Staff read a conversation up to (and including) one inbound message.
 */
final readonly class ConversationRead
{
    use Dispatchable;

    public function __construct(
        public Conversation $conversation,
        public int|string|null $readById,
        public int $readUpToMessageId,
        public CarbonImmutable $readUpToCreatedAt,
        public ?int $previousReadMessageId,
    ) {}
}
