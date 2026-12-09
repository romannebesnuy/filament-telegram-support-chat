<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;

final class FakeTransport implements MessageTransport
{
    /** @var list<array{botKey: string, chatId: string, text: string, replyTo: string|null}> */
    public array $sent = [];

    /** @var list<DeliveryResult> */
    public array $results = [];

    public function willReturn(DeliveryResult ...$results): self
    {
        $this->results = array_values($results);

        return $this;
    }

    public function send(string $botKey, string $chatId, string $text, ?string $replyToMessageId = null): DeliveryResult
    {
        $this->sent[] = ['botKey' => $botKey, 'chatId' => $chatId, 'text' => $text, 'replyTo' => $replyToMessageId];

        return array_shift($this->results) ?? DeliveryResult::sent((string) count($this->sent));
    }
}
