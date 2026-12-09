<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * Builds the Favorites / Active / Previous conversation sections for the inbox.
 */
final readonly class ConversationListQuery
{
    public const int SEARCH_PARTICIPANT_LIMIT = 200;

    public function __construct(private ParticipantProvider $participants) {}

    /**
     * @return Collection<int, Conversation>
     */
    public function section(string $section, string $search, bool $unreadOnly, int $activeWindowDays, int $limit, ?string $botKey = null, bool $includeHidden = false): Collection
    {
        $query = $this->base($search, $unreadOnly, $botKey, $includeHidden);
        $cutoff = CarbonImmutable::now()->subDays($activeWindowDays);

        if ($section === 'favorites') {
            $query->whereNotNull('pinned_at');
        } elseif ($section === 'active') {
            $query->whereNull('pinned_at');
            $query->where(fn (Builder $active): Builder => $active
                ->where('last_message_at', '>=', $cutoff)
                ->orWhere(fn (Builder $unread): Builder => $this->whereHasUnread($unread)));
        } else {
            $query->whereNull('pinned_at');
            $query->where(fn (Builder $previous): Builder => $previous
                ->where(fn (Builder $old): Builder => $old->whereNull('last_message_at')->orWhere('last_message_at', '<', $cutoff))
                ->whereNot(fn (Builder $unread): Builder => $this->whereHasUnread($unread)));
        }

        return $query
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();
    }

    /**
     * Cheap change detector for polling: any summary update bumps updated_at.
     */
    public function fingerprint(): string
    {
        $latest = Conversation::query()->max('updated_at');

        return (is_scalar($latest) ? (string) $latest : '').'|'.Conversation::query()->count();
    }

    /**
     * Every bot key that has at least one conversation, for the bot filter.
     *
     * @return list<string>
     */
    public function botKeys(): array
    {
        return array_values(Conversation::query()
            ->distinct()
            ->orderBy('bot_key')
            ->pluck('bot_key')
            ->map(fn (mixed $botKey): string => (string) $botKey)
            ->all());
    }

    public function totalUnreadConversations(): int
    {
        return $this->whereHasUnread(Conversation::query()->whereNull('hidden_at'))->count();
    }

    /**
     * @return Builder<Conversation>
     */
    private function base(string $search, bool $unreadOnly, ?string $botKey, bool $includeHidden): Builder
    {
        $query = Conversation::query()->withUnreadCount();

        if (! $includeHidden) {
            $query->whereNull('hidden_at');
        }
        $search = trim($search);

        if ($botKey !== null && $botKey !== '') {
            $query->where('bot_key', $botKey);
        }

        if ($search !== '') {
            $keys = array_map(
                fn ($participant): ParticipantKey => $participant->key(),
                $this->participants->search($search, self::SEARCH_PARTICIPANT_LIMIT),
            );

            $query->where(function (Builder $matches) use ($keys, $search): void {
                $matches->where('last_message_preview', 'like', '%'.addcslashes($search, '%_\\').'%');

                foreach ($keys as $key) {
                    $matches->orWhere(fn (Builder $participant): Builder => $participant
                        ->where('participant_type', $key->type)
                        ->where('participant_id', $key->id));
                }
            });
        }

        if ($unreadOnly) {
            $this->whereHasUnread($query);
        }

        return $query;
    }

    /**
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    private function whereHasUnread(Builder $query): Builder
    {
        $conversations = (new Conversation)->getTable();
        $messages = (new Message)->getTable();

        return $query->where(fn (Builder $unread): Builder => $unread
            ->whereNotNull($conversations.'.marked_unread_at')
            ->orWhereHas('messages', fn (Builder $message): Builder => $message
                ->where($messages.'.direction', Direction::Inbound->value)
                ->where(fn (Builder $pointer): Builder => $pointer
                    ->whereNull($conversations.'.staff_read_message_id')
                    ->orWhereColumn($messages.'.id', '>', $conversations.'.staff_read_message_id'))));
    }
}
