# Filament Telegram Support Chat

A two-way support chat for [Filament](https://filamentphp.com) v5 panels. Staff see an inbox of conversations with the people who wrote to your Telegram bots, and answer them through the same bot, all inside the panel.

> **Status:** early development (`0.x`). The API may change until `1.0`.

## Planned features

- An inbox split into **Active** and **Previous** conversations, with search, unread badges and relative times.
- A thread with day separators, grouped messages, delivery status (pending, sent, failed or blocked) and retry for failed replies.
- One conversation per person and bot. The bot is picked automatically, and staff can switch to another.
- A **New chat** action: pick a person, then one of their bots.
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
```

```php
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;

$panel->plugin(
    FilamentTelegramSupportChatPlugin::make()
        ->authorize(fn (): bool => auth()->user()?->can('View:SupportChat') ?? false),
);
```

Full setup docs will follow as the features land.

## Development

Composer and PHP run inside Docker, so the host PHP version doesn't matter:

```bash
make install   # composer install
make test      # pest
make check     # pint + phpstan + pest
```

Set `IMAGE=<image>` to use any Docker image that has PHP 8.3+ and Composer.

## Credits

The UI and UX ideas come from reviewing these MIT-licensed projects:

- [asignua/filament-chat](https://github.com/asignua/filament-chat)
- [munafio/chatify](https://github.com/munafio/chatify)
- [MiranSalehi/mks-support-chat](https://github.com/MiranSalehi/mks-support-chat)

## License

MIT. See [LICENSE](LICENSE).
