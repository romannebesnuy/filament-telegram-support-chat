<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Exceptions;

use RuntimeException;

final class MissingConfiguration extends RuntimeException
{
    public static function for(string $contract, string $configKey): self
    {
        return new self("No implementation is configured for [{$contract}]. Set [support-chat.{$configKey}] or bind the contract in a service provider.");
    }
}
