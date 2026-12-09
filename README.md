# Filament Telegram Support Chat

A two-way support chat for [Filament](https://filamentphp.com) v5 panels. Staff see an inbox of conversations with the people who wrote to your Telegram bots, and answer them through the same bot, all inside the panel.

> **Status:** early development (`0.x`). The API may change until `1.0`.

## Features

- An inbox split into **Active** and **Previous** conversations, with search, an unread filter, a bot filter (shown when more than one bot has conversations), unread badges and relative times.
- A thread header with the person's name, phone (`tel:` link) and Telegram `@username` (`t.me` link), each with a copy button, plus a quick-view modal: avatar, contacts, bot chats with blocked state and last seen time, extra details and a link to the full profile.
- A thread with day separators, grouped messages, delivery status (pending, sent, failed or blocked) and retry for failed replies.
- One conversation per person and bot. The bot is picked automatically, and staff can switch to another.
- A **New chat** action: pick a person, then one of their bots. The first 50 people are listed before you type, and the total is shown when your provider can count them.
- Updates by polling (no websockets needed). Works on mobile, follows dark mode and the panel's colours, and handles right-to-left text.
- The plugin stores messages in its own tables. Your app connects through three small contracts:
  - `ParticipantProvider`: who staff can chat with.
  - `BotProvider`: which bot chats each person has.
  - `MessageTransport`: how a message is sent. A default transport for `irazasyed/telegram-bot-sdk` is included.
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

### Connect your app

Anything that runs in queue workers is set in `config/support-chat.php`, or bound in a service provider. This is because Filament only builds panels when a request needs them.

| Contract | Purpose |
|---|---|
| `Contracts\ParticipantProvider` | Who staff can chat with: search, `find`, `findMany`, returning `ParticipantData` (name, subtitle, admin URL, avatar, and optionally `phone`, `username` and `details`). |
| `Contracts\CountsParticipants` | Optional. Implement it on your participant provider (`count(): int`) to show how many people staff can start a chat with in the New chat modal. |
| `Contracts\BotProvider` | A participant's bot chats (`BotChatData`: bot key, label, chat id, blocked flag, last seen), plus bot labels. |
| `Contracts\MessageTransport` | Sends one plain-text reply and returns `DeliveryResult::sent()`, `::blocked()` or `::failed()`. Defaults to `TelegramBotSdkTransport`, which reads tokens from `support-chat.telegram.bots`. |

```php
// config/support-chat.php
'participant_provider' => App\SupportChat\UserParticipantProvider::class,
'bot_provider' => App\SupportChat\SingleBotProvider::class,
'telegram' => ['bots' => ['default' => env('TELEGRAM_BOT_TOKEN')]],
'rate_limiter' => 'telegram-messages', // optional RateLimiter::for() name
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

SupportChat::recordInbound($user, 'default', $chatId, $text, externalId: (string) $messageId);

// Keep your bot's automatic replies quiet while staff are talking to this person:
if (SupportChat::isConversationActive($user, 'default', hours: 24)) {
    return;
}
```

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
