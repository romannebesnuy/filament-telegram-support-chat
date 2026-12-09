<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Events\InboundRecorded;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Stores a message a participant sent to a bot. Idempotent on the external
 * message id, because Telegram re-delivers webhooks it thinks failed.
 */
final class RecordInbound
{
    public function __construct(private readonly OpenConversation $openConversation) {}

    public function handle(
        ParticipantKey $participant,
        string $botKey,
        string $chatId,
        string $text,
        ?string $externalId = null,
        ?CarbonInterface $at = null,
        ?string $telegramMessageId = null,
        ?string $replyToTelegramMessageId = null,
    ): Message {
        $at = $at instanceof CarbonInterface ? CarbonImmutable::instance($at) : CarbonImmutable::now();

        [$message, $created] = DB::transaction(function () use ($participant, $botKey, $chatId, $text, $externalId, $at, $telegramMessageId, $replyToTelegramMessageId): array {
            $conversation = $this->openConversation->handle($participant, $botKey, $chatId);

            if ($externalId !== null) {
                $existing = $conversation->messages()
                    ->where('direction', Direction::Inbound->value)
                    ->where('external_message_id', $externalId)
                    ->first();

                if ($existing instanceof Message) {
                    return [$existing, false];
                }
            }

            $message = $conversation->messages()->create([
                'direction' => Direction::Inbound,
                'body' => $text,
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
                    'last_message_preview' => Conversation::previewOf($text),
                    'last_message_direction' => Direction::Inbound,
                ] : []),
            ])->save();

            return [$message, true];
        });

        if ($created) {
            InboundRecorded::dispatch($message);
        }

        return $message;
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
