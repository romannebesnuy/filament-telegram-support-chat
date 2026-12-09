<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Events;

use Illuminate\Foundation\Events\Dispatchable;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

final readonly class InboundRecorded
{
    use Dispatchable;

    public function __construct(public Message $message) {}
}
