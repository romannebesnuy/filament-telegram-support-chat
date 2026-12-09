<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Data;

use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\TokenRedactor;

/**
 * The outcome of handing one reply to a messaging transport.
 */
final readonly class DeliveryResult
{
    private function __construct(
        public DeliveryStatus $status,
        public ?string $externalId = null,
        public ?string $reason = null,
        public bool $retryable = false,
    ) {}

    public static function sent(?string $externalId = null): self
    {
        return new self(DeliveryStatus::Sent, externalId: $externalId);
    }

    public static function blocked(string $reason): self
    {
        return new self(DeliveryStatus::Blocked, reason: TokenRedactor::redact($reason));
    }

    public static function failed(string $reason, bool $retryable = false): self
    {
        return new self(DeliveryStatus::Failed, reason: TokenRedactor::redact($reason), retryable: $retryable);
    }
}
