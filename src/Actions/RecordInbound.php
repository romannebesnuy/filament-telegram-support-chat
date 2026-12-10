<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\InboundRecorded;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ImageStore;
use Throwable;

/**
 * Stores a message a participant sent to a bot. Idempotent on the external
 * message id, because Telegram re-delivers webhooks it thinks failed.
 * A photo is downloaded through the transport, optimized and stored; when
 * that fails the message is kept and marked as having a missing image.
 */
final class RecordInbound
{
    public function __construct(
        private readonly OpenConversation $openConversation,
        private readonly ImageStore $images,
    ) {}

    public function handle(
        ParticipantKey $participant,
        string $botKey,
        string $chatId,
        string $text,
        ?string $externalId = null,
        ?CarbonInterface $at = null,
        ?string $telegramMessageId = null,
        ?string $replyToTelegramMessageId = null,
        ?string $photoFileId = null,
    ): Message {
        $at = $at instanceof CarbonInterface ? CarbonImmutable::instance($at) : CarbonImmutable::now();
        $image = [];

        if ($photoFileId !== null && $photoFileId !== '') {
            $existing = $this->existing($this->openConversation->handle($participant, $botKey, $chatId), $externalId);

            if ($existing instanceof Message) {
                return $existing;
            }

            $image = $this->downloadImage($botKey, $photoFileId);
        }

        [$message, $created] = DB::transaction(function () use ($participant, $botKey, $chatId, $text, $externalId, $at, $telegramMessageId, $replyToTelegramMessageId, $image): array {
            $conversation = $this->openConversation->handle($participant, $botKey, $chatId);
            $existing = $this->existing($conversation, $externalId);

            if ($existing instanceof Message) {
                return [$existing, false];
            }

            $message = $conversation->messages()->create([
                'direction' => Direction::Inbound,
                'body' => $text,
                ...$image,
                'status' => DeliveryStatus::Received,
                'external_message_id' => $externalId,
                'telegram_message_id' => self::telegramId($telegramMessageId),
                'reply_to_id' => $this->replyTargetId($conversation, self::telegramId($replyToTelegramMessageId)),
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            $isNewest = $conversation->last_message_at === null || $at->greaterThanOrEqualTo($conversation->last_message_at);

            $conversation->forceFill([
                'chat_id' => $chatId,
                // A hidden conversation comes back when the person writes again.
                'hidden_at' => null,
                // So does a resolved or snoozed one: the person needs an answer.
                'status' => ConversationStatus::Open,
                'snoozed_until' => null,
                'last_inbound_at' => $conversation->last_inbound_at?->max($at) ?? $at,
                ...($isNewest ? [
                    'last_message_at' => $at,
                    'last_message_preview' => Conversation::previewOf($text, $image !== []),
                    'last_message_direction' => Direction::Inbound,
                ] : []),
            ])->save();

            return [$message, true];
        });

        if ($created) {
            InboundRecorded::dispatch($message);
        } elseif ($image !== []) {
            // Recorded meanwhile by a re-delivered webhook.
            $this->images->discard($image);
        }

        return $message;
    }

    private function existing(Conversation $conversation, ?string $externalId): ?Message
    {
        if ($externalId === null) {
            return null;
        }

        $existing = $conversation->messages()
            ->where('direction', Direction::Inbound->value)
            ->where('external_message_id', $externalId)
            ->first();

        return $existing instanceof Message ? $existing : null;
    }

    /**
     * @return array<string, mixed> the message's attachment attributes
     */
    private function downloadImage(string $botKey, string $fileId): array
    {
        $transport = ImageStore::mediaTransport();

        if (! $transport instanceof MediaTransport) {
            return ImageStore::missing();
        }

        try {
            return $this->images->store($transport->downloadFile($botKey, $fileId)) ?? ImageStore::missing();
        } catch (Throwable $exception) {
            report($exception);

            return ImageStore::missing();
        }
    }

    private static function telegramId(?string $id): ?string
    {
        return $id !== null && ctype_digit($id) && strlen($id) <= 32 ? $id : null;
    }

    /**
     * The stored message the participant replied to in Telegram, if we have it.
     */
    private function replyTargetId(Conversation $conversation, ?string $telegramMessageId): ?int
    {
        if ($telegramMessageId === null) {
            return null;
        }

        $target = $conversation->messages()
            ->where(fn ($query) => $query
                ->where('telegram_message_id', $telegramMessageId)
                ->orWhere(fn ($legacy) => $legacy
                    ->where('direction', Direction::Outbound->value)
                    ->whereNull('telegram_message_id')
                    ->where('external_message_id', $telegramMessageId)))
            ->latest('id')
            ->value('id');

        return is_numeric($target) ? (int) $target : null;
    }
}
