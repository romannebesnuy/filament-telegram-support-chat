<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ReplyBlocked;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ReplyFailed;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ReplySent;
use RomanNebesnuy\FilamentTelegramSupportChat\Exceptions\RetryableDeliveryFailure;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ImageStore;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\TokenRedactor;
use Throwable;

final class DeliverReply implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $messageId)
    {
        $connection = config('support-chat.queue.connection');
        $queue = config('support-chat.queue.name');

        if (is_string($connection) && $connection !== '') {
            $this->onConnection($connection);
        }

        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->messageId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    /** @return list<object> */
    public function middleware(): array
    {
        $limiter = config('support-chat.rate_limiter');

        return is_string($limiter) && $limiter !== '' ? [new RateLimited($limiter)] : [];
    }

    public function handle(MessageTransport $transport): void
    {
        $message = $this->pendingMessage();

        if (! $message instanceof Message) {
            return;
        }

        $conversation = $message->conversation;
        $replyTo = $message->replyTo?->telegramMessageId();

        $result = $message->hasImage()
            ? $this->sendImage($transport, $message, $replyTo)
            : $transport->send($conversation->bot_key, $conversation->chat_id, $message->body, $replyTo);

        match ($result->status) {
            DeliveryStatus::Sent => $this->markSent($message, $result),
            DeliveryStatus::Blocked => $this->markBlocked($message, $result),
            default => $this->handleFailure($message, $result),
        };
    }

    private function sendImage(MessageTransport $transport, Message $message, ?string $replyTo): DeliveryResult
    {
        if (! $transport instanceof MediaTransport) {
            return DeliveryResult::failed('The transport cannot send images.');
        }

        $contents = resolve(ImageStore::class)->contents($message);

        if ($contents === null) {
            return DeliveryResult::failed('The image file is missing.');
        }

        $filename = 'image.'.pathinfo((string) $message->attachment_path, PATHINFO_EXTENSION);

        return $transport->sendPhoto($message->conversation->bot_key, $message->conversation->chat_id, $contents, $filename, $message->body, $replyTo);
    }

    public function failed(?Throwable $exception): void
    {
        $message = $this->pendingMessage();

        if (! $message instanceof Message) {
            return;
        }

        $reason = $exception instanceof Throwable ? TokenRedactor::redact($exception->getMessage()) : null;

        $message->update([
            'status' => DeliveryStatus::Failed,
            'failure_reason' => $reason !== '' ? $reason : null,
        ]);

        ReplyFailed::dispatch($message);
    }

    private function pendingMessage(): ?Message
    {
        $message = Message::query()->with(['conversation', 'replyTo'])->find($this->messageId);

        if (! $message instanceof Message || $message->status !== DeliveryStatus::Pending) {
            return null;
        }

        return $message;
    }

    private function markSent(Message $message, DeliveryResult $result): void
    {
        $message->update([
            'status' => DeliveryStatus::Sent,
            'sent_at' => now(),
            'external_message_id' => $result->externalId,
            'telegram_message_id' => $result->externalId !== null && ctype_digit($result->externalId) && strlen($result->externalId) <= 32 ? $result->externalId : null,
            'failure_reason' => null,
        ]);

        ReplySent::dispatch($message);
    }

    private function markBlocked(Message $message, DeliveryResult $result): void
    {
        $message->update([
            'status' => DeliveryStatus::Blocked,
            'failure_reason' => $result->reason,
        ]);

        ReplyBlocked::dispatch($message);
    }

    private function handleFailure(Message $message, DeliveryResult $result): void
    {
        if ($result->retryable && $this->attempts() < $this->tries) {
            throw new RetryableDeliveryFailure($result->reason ?? 'Temporary delivery failure.');
        }

        $message->update([
            'status' => DeliveryStatus::Failed,
            'failure_reason' => $result->reason,
        ]);

        ReplyFailed::dispatch($message);
    }
}
