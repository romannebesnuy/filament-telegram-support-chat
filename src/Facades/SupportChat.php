<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Facades;

use Illuminate\Support\Facades\Facade;
use RomanNebesnuy\FilamentTelegramSupportChat\SupportChat as SupportChatManager;

/**
 * @method static \RomanNebesnuy\FilamentTelegramSupportChat\Models\Message recordInbound(\RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey|\RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData|\Illuminate\Database\Eloquent\Model $participant, string $botKey, string $chatId, string $text, ?string $externalId = null, ?\Carbon\CarbonInterface $at = null, ?string $telegramMessageId = null, ?string $replyToTelegramMessageId = null, ?string $photoFileId = null)
 * @method static bool isConversationActive(\RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey|\RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData|\Illuminate\Database\Eloquent\Model $participant, string $botKey, int $hours = 24)
 * @method static \RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation conversationFor(\RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey|\RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantData|\Illuminate\Database\Eloquent\Model $participant, string $botKey, string $chatId)
 *
 * @see SupportChatManager
 */
final class SupportChat extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SupportChatManager::class;
    }
}
