<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DeliveryStatus: string implements HasColor, HasLabel
{
    case Received = 'received';
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Blocked = 'blocked';
    case Internal = 'internal';

    public function getLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Received, self::Sent => 'success',
            self::Pending, self::Internal => 'gray',
            self::Failed, self::Blocked => 'danger',
        };
    }

    public function isProblem(): bool
    {
        return $this === self::Failed || $this === self::Blocked;
    }
}
