<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Enums;

enum Direction: string
{
    case Inbound = 'in';
    case Outbound = 'out';
}
