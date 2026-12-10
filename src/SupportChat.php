<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\OpenConversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\RecordInbound;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * The entry points a host app calls from its own code.
 */
final class SupportChat
{
    /**
     * Stores a message a participant sent to one of your bots. Pass Telegram's
     * own message id, and the id of the message it replies to, to enable
     * replies in both directions. For a photo pass its caption as the text
     * and the Telegram file id of the largest size as `$photoFileId`.
     */
    public function recordInbound(
        ParticipantKey|ParticipantData|Model $participant,
        string $botKey,
        string $chatId,
        string $text,
        ?string $externalId = null,
        ?CarbonInterface $at = null,
        ?string $telegramMessageId = null,
        ?string $replyToTelegramMessageId = null,
        ?string $photoFileId = null,
    ): Message {
        return resolve(RecordInbound::class)->handle(ParticipantKey::from($participant), $botKey, $chatId, $text, $externalId, $at, $telegramMessageId, $replyToTelegramMessageId, $photoFileId);
    }

    /**
     * Whether staff replied to this participant through this bot within the
     * last `$hours` hours. Use it to keep the bot quiet during a conversation.
     */
    public function isConversationActive(ParticipantKey|ParticipantData|Model $participant, string $botKey, int $hours = 24): bool
    {
        if ($hours <= 0) {
            return false;
        }

        return Conversation::query()
            ->forParticipant(ParticipantKey::from($participant))
            ->where('bot_key', $botKey)
            ->where('last_reply_at', '>=', CarbonImmutable::now()->subHours($hours))
            ->exists();
    }

    public function conversationFor(ParticipantKey|ParticipantData|Model $participant, string $botKey, string $chatId): Conversation
    {
        return resolve(OpenConversation::class)->handle(ParticipantKey::from($participant), $botKey, $chatId);
    }
}
