<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories\MessageFactory;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;

/**
 * @property int $id
 * @property int $conversation_id
 * @property Direction $direction
 * @property string $body
 * @property DeliveryStatus $status
 * @property string|null $failure_reason
 * @property string|null $external_message_id
 * @property string|null $telegram_message_id
 * @property int|null $reply_to_id
 * @property int|string|null $sent_by_id
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Conversation $conversation
 * @property-read Model|null $sender
 * @property-read Message|null $replyTo
 */
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $guarded = [];

    #[Override]
    public function getTable(): string
    {
        return (string) config('support-chat.tables.messages', 'support_chat_messages');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Model, $this> */
    public function sender(): BelongsTo
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('support-chat.user_model');

        return $this->belongsTo($userModel, 'sent_by_id');
    }

    /** @return BelongsTo<self, $this> */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function isInbound(): bool
    {
        return $this->direction === Direction::Inbound;
    }

    public function isOutbound(): bool
    {
        return $this->direction === Direction::Outbound;
    }

    public function isNote(): bool
    {
        return $this->direction === Direction::Note;
    }

    /**
     * The id Telegram gave this message in the chat, for native replies.
     * Older sent replies only have it as their external id.
     */
    public function telegramMessageId(): ?string
    {
        if ($this->telegram_message_id !== null && $this->telegram_message_id !== '') {
            return $this->telegram_message_id;
        }

        $externalId = (string) $this->external_message_id;

        return $this->isOutbound() && ctype_digit($externalId) ? $externalId : null;
    }

    protected static function newFactory(): MessageFactory
    {
        return MessageFactory::new();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'direction' => Direction::class,
            'status' => DeliveryStatus::class,
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
