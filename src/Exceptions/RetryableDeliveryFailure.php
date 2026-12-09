<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Exceptions;

use RuntimeException;

/**
 * Thrown to let the queue retry a reply after a temporary transport error.
 * The message is already redacted.
 */
final class RetryableDeliveryFailure extends RuntimeException {}
