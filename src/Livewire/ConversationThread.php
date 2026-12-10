<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Livewire;

use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\AddNote;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\AssignConversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\DeleteMessage;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\EditMessage;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\OpenConversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\RetryReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SetConversationTags;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\ConversationStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\SavedReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Tag;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ImageStore;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ThreadItems;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\TypingPresence;

/**
 * Right pane: one conversation's messages, the composer and delivery status.
 */
class ConversationThread extends Component
{
    use WithFileUploads;

    public const int PAGE_SIZE = 50;

    public const int SEARCH_LIMIT = 50;

    /** Messages shown above a search result for context. */
    public const int JUMP_CONTEXT = 10;

    /**
     * The most messages rendered at once. A jump further back than this shows
     * a window around the target instead of everything up to the newest.
     */
    public const int MAX_WINDOW = 300;

    /** Messages shown below a jump target when the window is cut. */
    public const int WINDOW_AFTER = 40;

    /** @var list<string> */
    public const array SNOOZE_PRESETS = ['1h', '3h', 'tomorrow', 'next_week'];

    #[Locked]
    public int $conversationId;

    /** Oldest loaded message id; older messages load on demand. */
    #[Locked]
    public int $oldestLoadedId = 0;

    /** Newest message id the browser has. */
    #[Locked]
    public int $lastSeenId = 0;

    /** Newest message id rendered while viewing an older window; null shows up to the newest. */
    #[Locked]
    public ?int $windowEndId = null;

    /** Read pointer when the thread opened, for the "New messages" divider. */
    #[Locked]
    public ?int $unreadAfterId = null;

    /** @var list<int> */
    #[Locked]
    public array $pendingIds = [];

    public string $body = '';

    /** 'reply' sends to the participant; 'note' stays with staff. */
    public string $mode = 'reply';

    public ?int $replyToId = null;

    /** The message the composer is editing, when not writing a new one. */
    public ?int $editingId = null;

    /** An image attached to the reply, sent with the body as its caption. */
    public ?TemporaryUploadedFile $image = null;

    /** Conversation state and who is typing, to re-render on change. */
    #[Locked]
    public string $stateSignature = '';

    public function mount(int $conversationId): void
    {
        $this->authorizeAccess();

        $conversation = Conversation::query()->findOrFail($conversationId);
        $this->conversationId = $conversation->id;
        $this->unreadAfterId = $conversation->staff_read_message_id ?? 0;

        $recentIds = $conversation->messages()->latest('id')->limit(self::PAGE_SIZE)->pluck('id');
        $this->oldestLoadedId = (int) ($recentIds->min() ?? 0);
        $this->lastSeenId = (int) ($recentIds->max() ?? 0);
        $this->pendingIds = $this->pendingMessageIds();
        $this->stateSignature = $this->stateSignature($conversation);
    }

    /**
     * Called by the browser on an interval while the tab is visible.
     */
    public function poll(): void
    {
        $this->authorizeAccess();
        $conversation = $this->conversation();

        $newMessages = $conversation->messages()
            ->where('id', '>', $this->lastSeenId)
            ->get(['id', 'direction']);

        $statusChanged = $this->pendingIds !== [] && Message::query()
            ->whereKey($this->pendingIds)
            ->where('status', '!=', DeliveryStatus::Pending->value)
            ->exists();

        $signature = $this->stateSignature($conversation);
        $stateChanged = $signature !== $this->stateSignature;
        $this->stateSignature = $signature;

        if ($newMessages->isEmpty() && ! $statusChanged && ! $stateChanged) {
            $this->skipRender();

            return;
        }

        if ($newMessages->isNotEmpty()) {
            $this->lastSeenId = (int) $newMessages->max('id');

            if ($this->oldestLoadedId === 0) {
                $this->oldestLoadedId = (int) $newMessages->min('id');
            }

            $inbound = $newMessages->filter(fn (Message $message): bool => $message->direction === Direction::Inbound)->count();

            if ($inbound > 0) {
                $this->dispatch('ftsc-new-inbound', count: $inbound);
            }

            $this->dispatch('ftsc-conversation-updated');
        }

        $this->pendingIds = $this->pendingMessageIds();
    }

    public function markRead(): void
    {
        $this->authorizeAccess();

        if (resolve(MarkConversationRead::class)->handle($this->conversation(), auth()->user())) {
            $this->dispatch('ftsc-conversation-updated');
        }

        $this->skipRender();
    }

    public function loadOlder(): void
    {
        $this->authorizeAccess();

        $olderIds = $this->conversation()->messages()
            ->where('id', '<', $this->oldestLoadedId)
            ->latest('id')
            ->limit(self::PAGE_SIZE)
            ->pluck('id');

        if ($olderIds->isNotEmpty()) {
            $this->oldestLoadedId = (int) $olderIds->min();
        }
    }

    public function send(): void
    {
        $this->authorizeAccess();
        $this->resetErrorBag('body');
        $conversation = $this->conversation();

        if ($this->editingId !== null) {
            $this->saveEdit($conversation);

            return;
        }

        try {
            $message = $this->mode === 'note'
                ? resolve(AddNote::class)->handle($conversation, $this->body, auth()->user())
                : resolve(SendReply::class)->handle($conversation, $this->body, auth()->user(), replyTo: $this->replyTarget($conversation), image: $this->imageContents());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $error) {
                    $this->addError($field, $error);
                }
            }

            return;
        }

        $this->body = '';
        $this->replyToId = null;
        $this->removeImage();
        $this->stopTyping();
        $this->lastSeenId = max($this->lastSeenId, $message->id);
        $this->oldestLoadedId = $this->oldestLoadedId === 0 ? $message->id : $this->oldestLoadedId;

        if ($this->windowEndId !== null) {
            $this->showLatest();
        }
        $this->pendingIds = $this->pendingMessageIds();

        $this->dispatch('ftsc-sent');
        $this->dispatch('ftsc-conversation-updated');
    }

    /**
     * Puts a reply or note into the composer to change it, as Telegram does.
     */
    public function startEdit(int $messageId): void
    {
        $this->authorizeAccess();
        $message = $this->conversation()->messages()->whereKey($messageId)->first();

        if (! $message instanceof Message || ! $message->canBeEdited()) {
            return;
        }

        $this->editingId = $message->id;
        $this->mode = $message->isNote() ? 'note' : 'reply';
        $this->replyToId = null;
        $this->removeImage();
        $this->body = $message->body;
        $this->resetErrorBag('body');
        $this->dispatch('ftsc-composer-filled');
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->body = '';
        $this->resetErrorBag('body');
        $this->dispatch('ftsc-composer-filled');
    }

    /**
     * Deletes the message for the person (and from Telegram); staff still see it, marked deleted.
     */
    public function deleteMessage(int $messageId): void
    {
        $this->authorizeAccess();
        $message = $this->conversation()->messages()->whereKey($messageId)->first();

        if (! $message instanceof Message) {
            return;
        }

        try {
            resolve(DeleteMessage::class)->handle($message, auth()->user());
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title(__('filament-telegram-support-chat::support-chat.thread.delete_failed_title'))
                ->body((string) collect($exception->errors())->flatten()->first())
                ->send();

            return;
        }

        if ($this->editingId === $message->id) {
            $this->cancelEdit();
        }

        $this->dispatch('ftsc-conversation-updated');
    }

    public function retry(int $messageId): void
    {
        $this->authorizeAccess();

        $message = $this->conversation()->messages()->whereKey($messageId)->first();

        if ($message instanceof Message && resolve(RetryReply::class)->handle($message)) {
            $this->pendingIds = $this->pendingMessageIds();
        }
    }

    public function setMode(string $mode): void
    {
        $this->authorizeAccess();
        $this->mode = $mode === 'note' ? 'note' : 'reply';

        if ($this->editingId !== null) {
            $this->cancelEdit();
        }

        if ($this->mode === 'note') {
            $this->replyToId = null;
            $this->removeImage();
        }
    }

    /**
     * Checks an attached image as soon as it is uploaded.
     */
    public function updatedImage(): void
    {
        $this->authorizeAccess();
        $this->resetErrorBag('image');

        if (! $this->canAttachImages()) {
            $this->removeImage();

            return;
        }

        try {
            $this->validate(['image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:'.ImageStore::maxUploadKilobytes()]]);
        } catch (ValidationException $exception) {
            $this->image?->delete();
            $this->image = null;

            throw $exception;
        }
    }

    public function removeImage(): void
    {
        $this->image?->delete();
        $this->image = null;
        $this->resetErrorBag('image');
    }

    public function replyTo(int $messageId): void
    {
        $this->authorizeAccess();
        $target = $this->conversation()->messages()->whereKey($messageId)->first();

        if ($target instanceof Message && ! $target->isNote()) {
            if ($this->editingId !== null) {
                $this->cancelEdit();
            }

            $this->replyToId = $target->id;
            $this->mode = 'reply';
            $this->dispatch('ftsc-focus-composer');
        }
    }

    public function cancelReply(): void
    {
        $this->replyToId = null;
    }

    /**
     * Heartbeat from the composer while this staff member types.
     */
    public function typing(): void
    {
        $this->authorizeAccess();
        $this->skipRender();
        $user = auth()->user();

        if ($user !== null && $this->mode === 'reply') {
            $name = data_get($user, 'name');
            TypingPresence::touch($this->conversationId, $user->getAuthIdentifier(), is_string($name) ? $name : '');
        }
    }

    protected function stopTyping(): void
    {
        $user = auth()->user();

        if ($user !== null) {
            TypingPresence::stop($this->conversationId, $user->getAuthIdentifier());
        }
    }

    /**
     * Messages in this conversation containing the text, newest first.
     *
     * @return list<array{id: int, preview: string, at: string, direction: string}>
     */
    public function searchMessages(string $query): array
    {
        $this->authorizeAccess();
        $this->skipRender();
        $query = trim($query);

        if (mb_strlen($query) < 2) {
            return [];
        }

        return array_values($this->conversation()->messages()
            ->where('body', 'like', '%'.addcslashes(mb_substr($query, 0, 100), '%_\\').'%')
            ->latest('id')
            ->limit(self::SEARCH_LIMIT)
            ->get(['id', 'body', 'direction', 'created_at'])
            ->map(fn (Message $message): array => [
                'id' => $message->id,
                'preview' => self::snippet($message->body, $query),
                'at' => $message->created_at->setTimezone(DisplayTimezone::name())->format('d.m.Y H:i'),
                'direction' => $message->direction->value,
            ])
            ->all());
    }

    /**
     * Loads history back to a message so the browser can scroll to it.
     */
    public function jumpTo(int $messageId): void
    {
        $this->authorizeAccess();
        $conversation = $this->conversation();

        if (! $conversation->messages()->whereKey($messageId)->exists()) {
            $this->skipRender();

            return;
        }

        $isRendered = $this->oldestLoadedId > 0 && $messageId >= $this->oldestLoadedId && ($this->windowEndId === null || $messageId <= $this->windowEndId);

        if (! $isRendered) {
            $contextId = $conversation->messages()
                ->where('id', '<', $messageId)
                ->latest('id')
                ->skip(self::JUMP_CONTEXT - 1)
                ->value('id');

            $this->oldestLoadedId = is_numeric($contextId) ? (int) $contextId : (int) $conversation->messages()->min('id');
            $this->windowEndId = null;

            if ($conversation->messages()->where('id', '>=', $this->oldestLoadedId)->count() > self::MAX_WINDOW) {
                $endId = $conversation->messages()->where('id', '>', $messageId)->orderBy('id')->skip(self::WINDOW_AFTER - 1)->value('id');
                $this->windowEndId = is_numeric($endId) ? (int) $endId : null;
            }
        }

        $this->dispatch('ftsc-scroll-to-message', messageId: $messageId);
    }

    /**
     * Leaves an older window and shows the newest messages again.
     */
    public function showLatest(): void
    {
        $this->authorizeAccess();
        $this->windowEndId = null;
        $recentIds = $this->conversation()->messages()->latest('id')->limit(self::PAGE_SIZE)->pluck('id');
        $this->oldestLoadedId = (int) ($recentIds->min() ?? 0);
        $this->dispatch('ftsc-sent');
    }

    public function assign(?string $userId): void
    {
        $this->authorizeAccess();
        $userId = $userId === null || $userId === '' ? null : $userId;

        if ($userId !== null && ! array_key_exists($userId, FilamentTelegramSupportChatPlugin::get()->getAssignableUsers())) {
            return;
        }

        resolve(AssignConversation::class)->handle($this->conversation(), $userId);
        $this->dispatch('ftsc-conversation-updated');
    }

    public function assignToMe(): void
    {
        $user = auth()->user();
        $this->assign($user === null ? null : (string) $user->getAuthIdentifier());
    }

    public function setStatus(string $status, ?string $snooze = null): void
    {
        $this->authorizeAccess();
        $status = ConversationStatus::tryFrom($status);

        if ($status === null) {
            return;
        }

        $until = $status === ConversationStatus::Snoozed ? self::snoozeUntil((string) $snooze) : null;

        if ($status === ConversationStatus::Snoozed && $until === null) {
            return;
        }

        resolve(SetConversationStatus::class)->handle($this->conversation(), $status, $until);
        $this->dispatch('ftsc-conversation-updated');
    }

    /**
     * @param  array<mixed>  $tags  tag ids (integers), or names for new tags (strings)
     */
    public function setTags(array $tags): void
    {
        $this->authorizeAccess();
        $tags = array_values(array_filter($tags, fn (mixed $tag): bool => is_int($tag) || (is_string($tag) && trim($tag) !== '')));

        resolve(SetConversationTags::class)->handle($this->conversation(), array_slice($tags, 0, 20));
        $this->dispatch('ftsc-conversation-updated');
    }

    public static function snoozeUntil(string $preset, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $now ??= CarbonImmutable::now(DisplayTimezone::name());

        return match ($preset) {
            '1h' => $now->addHour(),
            '3h' => $now->addHours(3),
            'tomorrow' => $now->addDay()->setTime(9, 0),
            'next_week' => $now->next(CarbonImmutable::MONDAY)->setTime(9, 0),
            default => null,
        };
    }

    public function switchBot(string $botKey): void
    {
        $this->authorizeAccess();
        $conversation = $this->conversation();

        foreach (resolve(BotProvider::class)->chatsFor($conversation->participantKey()) as $chat) {
            if ($chat->botKey === $botKey && $chat->botKey !== $conversation->bot_key && ! $chat->isBlocked) {
                $target = resolve(OpenConversation::class)->handle($conversation->participantKey(), $chat->botKey, $chat->chatId);
                $this->dispatch('ftsc-open-conversation', conversationId: $target->id);

                return;
            }
        }
    }

    /**
     * Every bot the participant can be reached through, the current one
     * included even when the provider no longer lists it. Blocked bots stay
     * visible but cannot be picked.
     *
     * @param  list<BotChatData>  $chats
     * @return list<array{key: string, label: string, disabled: bool}>
     */
    private function botOptions(array $chats, ?BotChatData $currentChat, string $currentBotKey): array
    {
        $options = array_map(fn (BotChatData $chat): array => [
            'key' => $chat->botKey,
            'label' => $chat->isBlocked
                ? __('filament-telegram-support-chat::support-chat.thread.bot_blocked', ['bot' => $chat->botLabel])
                : $chat->botLabel,
            'disabled' => $chat->isBlocked && $chat->botKey !== $currentBotKey,
        ], $chats);

        if (! $currentChat instanceof BotChatData) {
            array_unshift($options, [
                'key' => $currentBotKey,
                'label' => resolve(BotProvider::class)->label($currentBotKey),
                'disabled' => false,
            ]);
        }

        return $options;
    }

    public function render(): View
    {
        $conversation = $this->conversation();
        $participant = resolve(ParticipantProvider::class)->find($conversation->participantKey());
        $chats = resolve(BotProvider::class)->chatsFor($conversation->participantKey());
        $currentChat = collect($chats)->first(fn (BotChatData $chat): bool => $chat->botKey === $conversation->bot_key);

        $messages = $conversation->messages()
            ->with(['sender', 'replyTo.sender', 'editor', 'deleter'])
            ->where('id', '>=', $this->oldestLoadedId)
            ->where('id', '<=', $this->windowEndId ?? max($this->lastSeenId, $this->oldestLoadedId))
            ->orderBy('id')
            ->get();

        /** @var view-string $view */
        $view = 'filament-telegram-support-chat::livewire.conversation-thread';

        return view($view, [
            'conversation' => $conversation,
            'participant' => $participant,
            'chats' => $chats,
            'botOptions' => $this->botOptions($chats, $currentChat, $conversation->bot_key),
            'isBlocked' => ! $currentChat instanceof BotChatData || $currentChat->isBlocked,
            'items' => ThreadItems::build($messages, $this->unreadAfterId),
            'hasNewer' => $this->windowEndId !== null,
            'hasOlder' => $this->oldestLoadedId > 0 && $conversation->messages()->where('id', '<', $this->oldestLoadedId)->exists(),
            'maxLength' => $this->composerMaxLength($conversation),
            'canAttachImages' => $this->canAttachImages(),
            'imagePreviewUrl' => $this->imagePreviewUrl(),
            'pollSeconds' => FilamentTelegramSupportChatPlugin::get()->getThreadPollSeconds(),
            'sound' => FilamentTelegramSupportChatPlugin::get()->hasSound(),
            'replyTarget' => $this->replyToId === null ? null : $conversation->messages()->with('sender')->find($this->replyToId),
            'editingMessage' => $this->editingId === null ? null : $conversation->messages()->find($this->editingId),
            'savedReplies' => $this->savedReplies($participant?->name),
            'typingNames' => TypingPresence::others($conversation->id, auth()->user()?->getAuthIdentifier()),
            'assignableUsers' => FilamentTelegramSupportChatPlugin::get()->getAssignableUsers(),
            'allTags' => Tag::query()->orderBy('name')->get(['id', 'name', 'color']),
            'conversationTags' => $conversation->tags()->get(['id', 'name', 'color']),
            'effectiveStatus' => $conversation->effectiveStatus(),
            'snoozePresets' => self::SNOOZE_PRESETS,
        ]);
    }

    /**
     * Saved replies with placeholders filled for this conversation.
     *
     * @return list<array{id: int, title: string, shortcut: string, body: string}>
     */
    protected function savedReplies(?string $participantName): array
    {
        if (! FilamentTelegramSupportChatPlugin::get()->hasSavedReplies()) {
            return [];
        }

        $staffName = data_get(auth()->user(), 'name');

        return array_values(SavedReply::query()
            ->orderBy('sort_order')
            ->orderBy('title')
            ->limit(300)
            ->get()
            ->map(fn (SavedReply $reply): array => [
                'id' => $reply->id,
                'title' => $reply->title,
                'shortcut' => (string) $reply->shortcut,
                'body' => $reply->renderFor($participantName, is_string($staffName) ? $staffName : null),
            ])
            ->all());
    }

    protected function canAttachImages(): bool
    {
        return ImageStore::mediaTransport() instanceof MediaTransport;
    }

    protected function imageContents(): ?string
    {
        if (! $this->image instanceof TemporaryUploadedFile) {
            return null;
        }

        $contents = $this->image->get();

        return is_string($contents) && $contents !== '' ? $contents : null;
    }

    protected function imagePreviewUrl(): ?string
    {
        if (! $this->image instanceof TemporaryUploadedFile) {
            return null;
        }

        try {
            return $this->image->isPreviewable() ? $this->image->temporaryUrl() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function composerMaxLength(Conversation $conversation): int
    {
        $captionsOnly = $this->editingId !== null
            ? $conversation->messages()->whereKey($this->editingId)->first()?->hasImage() === true
            : $this->image instanceof TemporaryUploadedFile && $this->mode !== 'note';

        return $captionsOnly ? SendReply::MAX_CAPTION_LENGTH : SendReply::MAX_LENGTH;
    }

    protected function saveEdit(Conversation $conversation): void
    {
        $message = $conversation->messages()->whereKey($this->editingId)->first();

        if (! $message instanceof Message) {
            $this->cancelEdit();

            return;
        }

        try {
            resolve(EditMessage::class)->handle($message, $this->body, auth()->user());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $error) {
                    $this->addError($field, $error);
                }
            }

            return;
        }

        $this->editingId = null;
        $this->body = '';
        $this->stopTyping();
        $this->dispatch('ftsc-composer-filled');
        $this->dispatch('ftsc-conversation-updated');
    }

    protected function replyTarget(Conversation $conversation): ?Message
    {
        if ($this->replyToId === null) {
            return null;
        }

        $target = $conversation->messages()->find($this->replyToId);

        return $target instanceof Message ? $target : null;
    }

    protected function stateSignature(Conversation $conversation): string
    {
        return implode('|', [
            $conversation->updated_at?->getTimestamp(),
            implode(',', TypingPresence::others($conversation->id, auth()->user()?->getAuthIdentifier())),
        ]);
    }

    /**
     * A short excerpt around the first match.
     */
    protected static function snippet(string $body, string $query): string
    {
        $body = trim((string) preg_replace('/\s+/u', ' ', $body));
        $position = mb_stripos($body, $query);
        $start = $position === false ? 0 : max(0, $position - 40);
        $excerpt = mb_substr($body, $start, 140);

        return ($start > 0 ? '…' : '').$excerpt.(mb_strlen($body) > $start + 140 ? '…' : '');
    }

    protected function conversation(): Conversation
    {
        return Conversation::query()->findOrFail($this->conversationId);
    }

    /**
     * @return list<int>
     */
    protected function pendingMessageIds(): array
    {
        return array_values(Message::query()
            ->where('conversation_id', $this->conversationId)
            ->where('status', DeliveryStatus::Pending->value)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    protected function authorizeAccess(): void
    {
        abort_unless(FilamentTelegramSupportChatPlugin::get()->isAuthorized(), 403);
    }
}
