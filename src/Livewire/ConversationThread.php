<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\MarkConversationRead;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\OpenConversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\RetryReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\ParticipantProvider;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\BotChatData;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ThreadItems;

/**
 * Right pane: one conversation's messages, the composer and delivery status.
 */
class ConversationThread extends Component
{
    public const int PAGE_SIZE = 50;

    #[Locked]
    public int $conversationId;

    /** Oldest loaded message id; older messages load on demand. */
    #[Locked]
    public int $oldestLoadedId = 0;

    /** Newest message id the browser has. */
    #[Locked]
    public int $lastSeenId = 0;

    /** Read pointer when the thread opened, for the "New messages" divider. */
    #[Locked]
    public ?int $unreadAfterId = null;

    /** @var list<int> */
    #[Locked]
    public array $pendingIds = [];

    public string $body = '';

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

        if ($newMessages->isEmpty() && ! $statusChanged) {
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

        try {
            $message = resolve(SendReply::class)->handle($this->conversation(), $this->body, auth()->user());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $error) {
                    $this->addError($field, $error);
                }
            }

            return;
        }

        $this->body = '';
        $this->lastSeenId = max($this->lastSeenId, $message->id);
        $this->oldestLoadedId = $this->oldestLoadedId === 0 ? $message->id : $this->oldestLoadedId;
        $this->pendingIds = $this->pendingMessageIds();

        $this->dispatch('ftsc-sent');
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
            ->with('sender')
            ->where('id', '>=', $this->oldestLoadedId)
            ->where('id', '<=', max($this->lastSeenId, $this->oldestLoadedId))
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
            'hasOlder' => $this->oldestLoadedId > 0 && $conversation->messages()->where('id', '<', $this->oldestLoadedId)->exists(),
            'maxLength' => SendReply::MAX_LENGTH,
            'pollSeconds' => FilamentTelegramSupportChatPlugin::get()->getThreadPollSeconds(),
            'sound' => FilamentTelegramSupportChatPlugin::get()->hasSound(),
        ]);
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
