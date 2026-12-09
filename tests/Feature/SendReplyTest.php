<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\RetryReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ReplyBlocked;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ReplyFailed;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\ReplySent;
use RomanNebesnuy\FilamentTelegramSupportChat\Exceptions\RetryableDeliveryFailure;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Jobs\DeliverReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

beforeEach(function (): void {
    $this->participant = new ParticipantKey('contact', '7');
    $this->bots->addChat($this->participant, 'news', '555');
    $this->conversation = SupportChat::conversationFor($this->participant, 'news', '555');
    $this->staff = $this->makeUser();
});

function sendReply(Conversation $conversation, string $body, mixed $sender = null): Message
{
    return resolve(SendReply::class)->handle($conversation, $body, $sender);
}

it('stores a pending reply and queues its delivery', function (): void {
    Queue::fake();

    $message = sendReply($this->conversation, '  Thanks, see you on Sunday  ', $this->staff);

    expect($message->status)->toBe(DeliveryStatus::Pending)
        ->and($message->direction)->toBe(Direction::Outbound)
        ->and($message->body)->toBe('Thanks, see you on Sunday')
        ->and((string) $message->sent_by_id)->toBe((string) $this->staff->getKey());

    $conversation = $this->conversation->fresh();

    expect($conversation->last_reply_at)->not->toBeNull()
        ->and($conversation->last_message_direction)->toBe(Direction::Outbound)
        ->and($conversation->last_message_preview)->toBe('Thanks, see you on Sunday');

    Queue::assertPushed(DeliverReply::class, fn (DeliverReply $job): bool => $job->messageId === $message->id);
});

it('delivers the reply through the transport', function (): void {
    Event::fake([ReplySent::class]);
    $this->transport->willReturn(DeliveryResult::sent('9001'));

    $message = sendReply($this->conversation, 'Hello', $this->staff)->fresh();

    expect($message->status)->toBe(DeliveryStatus::Sent)
        ->and($message->sent_at)->not->toBeNull()
        ->and($message->external_message_id)->toBe('9001')
        ->and($message->telegram_message_id)->toBe('9001')
        ->and($this->transport->sent)->toBe([['botKey' => 'news', 'chatId' => '555', 'text' => 'Hello', 'replyTo' => null]]);

    Event::assertDispatched(ReplySent::class);
});

it('marks the reply blocked when the participant blocked the bot', function (): void {
    Event::fake([ReplyBlocked::class]);
    $this->transport->willReturn(DeliveryResult::blocked('Forbidden: bot was blocked by the user'));

    $message = sendReply($this->conversation, 'Hello')->fresh();

    expect($message->status)->toBe(DeliveryStatus::Blocked)
        ->and($message->failure_reason)->toContain('blocked');

    Event::assertDispatched(ReplyBlocked::class);
});

it('marks the reply failed on a permanent error', function (): void {
    Event::fake([ReplyFailed::class]);
    $this->transport->willReturn(DeliveryResult::failed('Bad Request: chat not found'));

    $message = sendReply($this->conversation, 'Hello')->fresh();

    expect($message->status)->toBe(DeliveryStatus::Failed)
        ->and($message->failure_reason)->toBe('Bad Request: chat not found');

    Event::assertDispatched(ReplyFailed::class);
});

it('never stores a bot token in the failure reason', function (): void {
    $this->transport->willReturn(DeliveryResult::failed('POST https://api.telegram.org/bot123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw/sendMessage failed'));

    $message = sendReply($this->conversation, 'Hello')->fresh();

    expect($message->failure_reason)->not->toMatch('/\d{5,}:[A-Za-z0-9_-]{20,}/')
        ->and($message->failure_reason)->toContain('[redacted-token]');
});

it('retries a temporary failure through the queue', function (): void {
    $this->transport->willReturn(DeliveryResult::failed('Too Many Requests', retryable: true));

    $message = resolve(SendReply::class)->handle($this->conversation, 'Hello');

    expect($message->fresh()->status)->toBe(DeliveryStatus::Pending);
})->throws(RetryableDeliveryFailure::class);

it('rejects invalid replies without storing anything', function (string $body): void {
    Queue::fake();

    expect(fn () => sendReply($this->conversation, $body))->toThrow(ValidationException::class);

    expect(Message::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'empty' => [''],
    'whitespace' => ["  \n "],
    'too long' => [str_repeat('a', 4097)],
]);

it('accepts a reply of exactly 4096 characters', function (): void {
    Queue::fake();

    expect(sendReply($this->conversation, str_repeat('я', 4096))->status)->toBe(DeliveryStatus::Pending);
});

it('rejects a reply when the bot chat is blocked or gone', function (): void {
    Queue::fake();
    $this->bots->chats = [];
    $this->bots->addChat($this->participant, 'news', '555', blocked: true);

    sendReply($this->conversation, 'Hello');
})->throws(ValidationException::class);

it('retries a failed reply but not a blocked one', function (): void {
    Queue::fake();
    $failed = Message::factory()->for($this->conversation)->outbound(DeliveryStatus::Failed)->create(['failure_reason' => 'x']);
    $blocked = Message::factory()->for($this->conversation)->outbound(DeliveryStatus::Blocked)->create();

    expect(resolve(RetryReply::class)->handle($failed))->toBeTrue()
        ->and($failed->fresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($failed->fresh()->failure_reason)->toBeNull()
        ->and(resolve(RetryReply::class)->handle($blocked))->toBeFalse();

    Queue::assertPushed(DeliverReply::class, 1);
});

it('skips delivery when the message is no longer pending', function (): void {
    $message = Message::factory()->for($this->conversation)->outbound(DeliveryStatus::Sent)->create();

    (new DeliverReply($message->id))->handle($this->transport);

    expect($this->transport->sent)->toBe([]);
});

it('marks a pending reply failed when the job finally fails', function (): void {
    $message = Message::factory()->for($this->conversation)->outbound(DeliveryStatus::Pending)->create();

    (new DeliverReply($message->id))->failed(new RuntimeException('timeout for bot123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw'));

    expect($message->fresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->failure_reason)->toBe('timeout for [redacted-token]');
});
