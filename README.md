# Filament Telegram Support Chat

A two-way support chat for [Filament](https://filamentphp.com) v5 panels. Staff see an inbox of conversations with the people who wrote to your Telegram bots, and answer them through the same bot, all inside the panel.

> **Status:** early development (`0.x`). The API may change until `1.0`.

## Features

- An inbox split into **Active** and **Previous** conversations, with search, an unread filter, a bot filter (shown when more than one bot has conversations), unread badges and relative times.
- A thread header with the person's name, phone (`tel:` link) and Telegram `@username` (`t.me` link), each with a copy button, plus a quick-view modal: avatar, contacts, bot chats with blocked state and last seen time, extra details and a link to the full profile.
- A thread with day separators, grouped messages, delivery status (pending, sent, failed or blocked) and retry for failed replies.
- One conversation per person and bot. The bot is picked automatically, and staff can switch to another.
- A **New chat** action: pick a person, then one of their bots. The first 50 people are listed before you type, and the total is shown when your provider can count them.
- **Team inbox**:
  - **Saved replies**: a page to prepare shared answers, inserted in the chat by typing `/` or with the bookmark button. `{name}`, `{first_name}` and `{staff_name}` are filled in.
  - **Internal notes**: staff-only messages in the thread, never sent and not counted as unread. Notes are written in a larger multi-line field: Enter adds a line, Ctrl+Enter (⌘+Enter) saves.
  - **Images** both ways: photos people send are shown in the thread, and staff attach an image (button, paste or drag and drop) with an optional caption. Every image is re-encoded as a JPEG of at most 1600 px with its metadata (such as GPS location) removed, kept on a private disk and shown only to staff.
  - **Replies to a message**: a reply button on each message and in its right-click menu. Replies are sent as native Telegram replies, and replies people send back are linked to your message.
  - **Assignment and status**: assign a conversation to a staff member, resolve it, or snooze it for an hour, 3 hours, until tomorrow or next week. A new message from the person reopens it. Filter the list by status, assignee and tag.
  - **Tags** on conversations, created inline.
  - **"Is typing"**: shows when another staff member is writing in the same conversation.
  - **Search in a conversation**: jumps to a match and loads older messages around it.
  - **Alerts**: a bell turns on a sound and desktop notifications for new messages in conversations that are yours or unassigned.
- A **Reports** page: messages received and sent, median and average first response time, answered within an hour, resolved, waiting now, a daily chart, and numbers per staff member and per bot.
- Updates by polling (no websockets needed). Works on mobile, follows dark mode and the panel's colours, and handles right-to-left text.
- The plugin stores messages in its own tables. Your app connects through three small contracts:
  - `ParticipantProvider`: who staff can chat with.
  - `BotProvider`: which bot chats each person has.
  - `MessageTransport`: how a message is sent. A default transport for `irazasyed/telegram-bot-sdk` is included. Implement `MediaTransport` too to send and receive images; the default transport does.
- `SupportChat::recordInbound()` stores incoming messages from your webhook handler.
- `SupportChat::isConversationActive()` lets your bot stay quiet while staff are talking to that person.
- English and Ukrainian translations.

## Installation

```bash
composer require romannebesnuy/filament-telegram-support-chat
php artisan vendor:publish --tag="filament-telegram-support-chat-migrations"
php artisan vendor:publish --tag="filament-telegram-support-chat-config"
php artisan migrate
```

Register the plugin on your panel. The plugin only holds page and UI settings:

```php
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;

$panel->plugin(
    FilamentTelegramSupportChatPlugin::make()
        ->authorize(fn (): bool => auth()->user()?->can('View:SupportChat') ?? false)
        ->navigationGroup('Telegram'),
);
```

More options:

```php
FilamentTelegramSupportChatPlugin::make()
    // Who conversations can be assigned to. Defaults to the first 200 users of the user model.
    ->assignableUsers(fn () => User::role('support')->orderBy('name')->get())
    ->savedReplies(false) // hide the Saved replies page
    ->reports(false);     // hide the Reports page
```

### Connect your app

Anything that runs in queue workers is set in `config/support-chat.php`, or bound in a service provider. This is because Filament only builds panels when a request needs them.

| Contract | Purpose |
|---|---|
| `Contracts\ParticipantProvider` | Who staff can chat with: search, `find`, `findMany`, returning `ParticipantData` (name, subtitle, admin URL, avatar, and optionally `phone`, `username` and `details`). |
| `Contracts\CountsParticipants` | Optional. Implement it on your participant provider (`count(): int`) to show how many people staff can start a chat with in the New chat modal. |
| `Contracts\BotProvider` | A participant's bot chats (`BotChatData`: bot key, label, chat id, blocked flag, last seen), plus bot labels. |
| `Contracts\MessageTransport` | Sends one plain-text reply, optionally as a reply to a Telegram message id, and returns `DeliveryResult::sent($telegramMessageId)`, `::blocked()` or `::failed()`. Defaults to `TelegramBotSdkTransport`, which reads tokens from `support-chat.telegram.bots`. |

```php
// config/support-chat.php
'participant_provider' => App\SupportChat\UserParticipantProvider::class,
'bot_provider' => App\SupportChat\SingleBotProvider::class,
'telegram' => ['bots' => ['default' => env('TELEGRAM_BOT_TOKEN')]],
'rate_limiter' => 'telegram-messages', // optional RateLimiter::for() name
'display_timezone' => 'Europe/Kyiv', // optional; times are stored in app.timezone and shown in this one
```

`ParticipantData` only needs a type, id and name. The other fields are optional and add to the UI when you fill them:

```php
new ParticipantData(
    type: 'user',
    id: (string) $user->id,
    name: $user->name,
    subtitle: $user->phone,                // shown under the name unless it repeats the phone or username
    url: UserResource::getUrl('view', ['record' => $user]),
    avatarUrl: $user->avatar_url,
    phone: $user->phone,                   // tel: link and copy button
    username: $user->telegram_username,    // without the leading @; linked to t.me when valid
    details: ['City' => 'Kyiv'],           // label => value rows in the quick view
);
```

Record what people write to your bot from your webhook handler:

```php
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;

SupportChat::recordInbound(
    $user, 'default', $chatId, $text,
    externalId: (string) $messageId,
    // Optional, for replies in both directions:
    telegramMessageId: (string) $message['message_id'],
    replyToTelegramMessageId: isset($message['reply_to_message']) ? (string) $message['reply_to_message']['message_id'] : null,
);

// A photo: pass its caption as the text and the file id of the largest size.
SupportChat::recordInbound(
    $user, 'default', $chatId, $message['caption'] ?? '',
    externalId: (string) $messageId,
    photoFileId: end($message['photo'])['file_id'],
);

// Keep your bot's automatic replies quiet while staff are talking to this person:
if (SupportChat::isConversationActive($user, 'default', hours: 24)) {
    return;
}
```

### Upgrading to 0.3

- Publish and run the new migration (`add_attachments_to_support_chat_messages`).
- Images are stored on `support-chat.attachments.disk` (default `local`). Keep it private: the panel serves images to authorized staff through its own route. Add the `attachments` block from the package config if you published it.
- The optimizer uses the GD extension (and `exif` to turn phone photos upright). Without GD, JPEG, PNG and WebP images are stored as they are.
- Run `php artisan filament:assets` for the new styles.

### Upgrading to 0.2

- Publish and run the new migration (`add_team_inbox_to_support_chat_tables`).
- Custom transports: `MessageTransport::send()` takes a fourth argument, `?string $replyToMessageId = null`. Return the Telegram message id from `DeliveryResult::sent()` so people's replies can be linked.
- Run `php artisan filament:assets` for the new styles.

### Events

- `InboundRecorded`
- `ReplySent`
- `ReplyBlocked`: for example, mark the chat as blocked in your app.
- `ReplyFailed`
- `ConversationRead`: carries the read-up-to message id and time.

### Render hooks

Use `Enums\SupportChatRenderHook` with `FilamentView::registerRenderHook()` to add your own markup in these places:

- `ThreadHeaderActions`
- `ComposerBefore`
- `ComposerAfter`
- `ListRowAfterName`

### Assets

The stylesheet uses plain CSS built on your panel's colour variables, so you don't need a custom theme. Run `php artisan filament:assets` after installing or updating the package.

## Development

Composer and PHP run inside Docker, so the host PHP version doesn't matter:

```bash
make install   # composer install
make test      # pest
make check     # pint + phpstan + pest
make serve     # demo panel with seeded chats: http://localhost:8123/demo-login
```

Set `IMAGE=<image>` to use any Docker image that has PHP 8.5 and Composer.

## Credits

The UI and UX ideas come from reviewing these MIT-licensed projects:

- [asignua/filament-chat](https://github.com/asignua/filament-chat)
- [munafio/chatify](https://github.com/munafio/chatify)
- [MiranSalehi/mks-support-chat](https://github.com/MiranSalehi/mks-support-chat)

## License

MIT. See [LICENSE](LICENSE).
