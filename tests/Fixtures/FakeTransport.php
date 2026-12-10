<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Tests\Fixtures;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\EditableTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RuntimeException;

final class FakeTransport implements EditableTransport, MediaTransport, MessageTransport
{
    /** @var list<array{botKey: string, chatId: string, text: string, replyTo: string|null}> */
    public array $sent = [];

    /** @var list<array{botKey: string, chatId: string, contents: string, filename: string, caption: string|null, replyTo: string|null}> */
    public array $photos = [];

    /** @var list<array{kind: string, botKey: string, chatId: string, messageId: string, text: string|null}> */
    public array $changes = [];

    /** @var list<DeliveryResult> */
    public array $results = [];

    /** @var array<string, string> file id => bytes */
    public array $files = [];

    public function willReturn(DeliveryResult ...$results): self
    {
        $this->results = array_values($results);

        return $this;
    }

    public function send(string $botKey, string $chatId, string $text, ?string $replyToMessageId = null): DeliveryResult
    {
        $this->sent[] = ['botKey' => $botKey, 'chatId' => $chatId, 'text' => $text, 'replyTo' => $replyToMessageId];

        return array_shift($this->results) ?? DeliveryResult::sent((string) (count($this->sent) + count($this->photos)));
    }

    public function sendPhoto(string $botKey, string $chatId, string $contents, string $filename, ?string $caption = null, ?string $replyToMessageId = null): DeliveryResult
    {
        $this->photos[] = ['botKey' => $botKey, 'chatId' => $chatId, 'contents' => $contents, 'filename' => $filename, 'caption' => $caption, 'replyTo' => $replyToMessageId];

        return array_shift($this->results) ?? DeliveryResult::sent((string) (count($this->sent) + count($this->photos)));
    }

    public function editText(string $botKey, string $chatId, string $messageId, string $text): DeliveryResult
    {
        return $this->change('text', $botKey, $chatId, $messageId, $text);
    }

    public function editCaption(string $botKey, string $chatId, string $messageId, string $caption): DeliveryResult
    {
        return $this->change('caption', $botKey, $chatId, $messageId, $caption);
    }

    public function delete(string $botKey, string $chatId, string $messageId): DeliveryResult
    {
        return $this->change('delete', $botKey, $chatId, $messageId, null);
    }

    public function downloadFile(string $botKey, string $fileId): string
    {
        return $this->files[$fileId] ?? throw new RuntimeException('Unknown file '.$fileId);
    }

    private function change(string $kind, string $botKey, string $chatId, string $messageId, ?string $text): DeliveryResult
    {
        $this->changes[] = ['kind' => $kind, 'botKey' => $botKey, 'chatId' => $chatId, 'messageId' => $messageId, 'text' => $text];

        return array_shift($this->results) ?? DeliveryResult::sent($messageId);
    }
}
