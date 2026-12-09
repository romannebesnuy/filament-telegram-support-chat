<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;

/**
 * Tells the plugin which bots a participant can be reached through.
 */
interface BotProvider
{
    /**
     * @return list<BotChatData>
     */
    public function chatsFor(ParticipantKey $participant): array;

    /**
     * A human-readable bot name for list badges.
     */
    public function label(string $botKey): string;
}
