<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Contracts;

/**
 * Optional companion to ParticipantProvider: implement it on the same class
 * to show how many people staff can start a chat with in the New chat modal.
 */
interface CountsParticipants
{
    /**
     * The total number of participants staff can start a chat with.
     */
    public function count(): int;
}
