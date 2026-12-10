<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories\ConversationFactory;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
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
 * @property ConversationStatus $status
 * @property CarbonImmutable|null $snoozed_until
 * @property CarbonImmutable|null $resolved_at
 * @property int|string|null $assigned_to_id
 * @property-read Model|null $assignee
 * @property-read Collection<int, Tag> $tags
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

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'open',
    ];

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

    /** @return BelongsTo<Model, $this> */
    public function assignee(): BelongsTo
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('support-chat.user_model');

        return $this->belongsTo($userModel, 'assigned_to_id');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, (string) config('support-chat.tables.conversation_tag', 'support_chat_conversation_tag'))
            ->orderBy('name');
    }

    /**
     * Snoozed until a moment that has not come yet. A snooze that has run
     * out counts as open, without a job to flip it back.
     */
    public function isSnoozed(): bool
    {
        return $this->status === ConversationStatus::Snoozed
            && $this->snoozed_until !== null
            && $this->snoozed_until->isFuture();
    }

    public function effectiveStatus(): ConversationStatus
    {
        if ($this->status === ConversationStatus::Snoozed && ! $this->isSnoozed()) {
            return ConversationStatus::Open;
        }

        return $this->status;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWhereEffectiveStatus(Builder $query, ConversationStatus $status): Builder
    {
        $now = CarbonImmutable::now();

        return match ($status) {
            ConversationStatus::Resolved => $query->where('status', ConversationStatus::Resolved->value),
            ConversationStatus::Snoozed => $query->where('status', ConversationStatus::Snoozed->value)->where('snoozed_until', '>', $now),
            ConversationStatus::Open => $query->where(fn (Builder $open): Builder => $open
                ->where('status', ConversationStatus::Open->value)
                ->orWhere(fn (Builder $expired): Builder => $expired
                    ->where('status', ConversationStatus::Snoozed->value)
                    ->where(fn (Builder $until): Builder => $until->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', $now)))),
        };
    }

    /**
     * Everything except conversations that are snoozed right now.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWhereNotSnoozed(Builder $query): Builder
    {
        return $query->whereNot(fn (Builder $snoozed): Builder => $this->scopeWhereEffectiveStatus($snoozed, ConversationStatus::Snoozed));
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

    public static function previewOf(string $body, bool $hasImage = false): string
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $body));

        if ($hasImage) {
            $singleLine = '📷 '.($singleLine !== '' ? $singleLine : __('filament-telegram-support-chat::support-chat.thread.photo'));
        }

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
            'status' => ConversationStatus::class,
            'snoozed_until' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
