<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories\ConversationFactory;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;

/**
 * One participant talking to one bot.
 *
 * @property int $id
 * @property string $participant_type
 * @property string $participant_id
 * @property string $bot_key
 * @property string $chat_id
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $last_inbound_at
 * @property CarbonImmutable|null $last_reply_at
 * @property string|null $last_message_preview
 * @property Direction|null $last_message_direction
 * @property int|null $staff_read_message_id
 * @property CarbonImmutable|null $staff_read_at
 * @property int|string|null $staff_read_by_id
 * @property CarbonImmutable|null $pinned_at
 * @property CarbonImmutable|null $hidden_at
 * @property CarbonImmutable|null $marked_unread_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property int|null $unread_count
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    public const int PREVIEW_LENGTH = 160;

    protected $guarded = [];

    #[Override]
    public function getTable(): string
    {
        return (string) config('support-chat.tables.conversations', 'support_chat_conversations');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function participantKey(): ParticipantKey
    {
        return new ParticipantKey($this->participant_type, $this->participant_id);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForParticipant(Builder $query, ParticipantKey $key): Builder
    {
        return $query->where('participant_type', $key->type)->where('participant_id', $key->id);
    }

    /**
     * Adds `unread_count`: inbound messages newer than the staff read pointer.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithUnreadCount(Builder $query): Builder
    {
        $conversations = $this->getTable();
        $messages = (new Message)->getTable();

        return $query->withCount(['messages as unread_count' => function (Builder $messageQuery) use ($conversations, $messages): void {
            $messageQuery
                ->where($messages.'.direction', Direction::Inbound->value)
                ->where(fn (Builder $pointer): Builder => $pointer
                    ->whereNull($conversations.'.staff_read_message_id')
                    ->orWhereColumn($messages.'.id', '>', $conversations.'.staff_read_message_id'));
        }]);
    }

    public function unreadCount(): int
    {
        if ($this->unread_count !== null) {
            return (int) $this->unread_count;
        }

        return $this->messages()
            ->where('direction', Direction::Inbound->value)
            ->where('id', '>', $this->staff_read_message_id ?? 0)
            ->count();
    }

    public static function previewOf(string $body): string
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $body));

        return mb_strimwidth($singleLine, 0, self::PREVIEW_LENGTH, '…');
    }

    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'last_message_at' => 'immutable_datetime',
            'last_inbound_at' => 'immutable_datetime',
            'last_reply_at' => 'immutable_datetime',
            'last_message_direction' => Direction::class,
            'staff_read_message_id' => 'integer',
            'staff_read_at' => 'immutable_datetime',
            'pinned_at' => 'immutable_datetime',
            'hidden_at' => 'immutable_datetime',
            'marked_unread_at' => 'immutable_datetime',
        ];
    }
}
