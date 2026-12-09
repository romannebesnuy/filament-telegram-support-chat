<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum ConversationStatus: string implements HasColor, HasIcon, HasLabel
{
    case Open = 'open';
    case Snoozed = 'snoozed';
    case Resolved = 'resolved';

    public function getLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.conversation_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::Snoozed => 'warning',
            self::Resolved => 'success',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Open => 'heroicon-m-inbox',
            self::Snoozed => 'heroicon-m-clock',
            self::Resolved => 'heroicon-m-check-circle',
        };
    }
}
