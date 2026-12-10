<?php

declare(strict_types=1);

use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConfigBotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Transports\TelegramBotSdkTransport;

return [

    /*
    |--------------------------------------------------------------------------
    | Integration classes
    |--------------------------------------------------------------------------
    |
    | Your app tells the plugin who can be chatted with (ParticipantProvider)
    | and through which bots (BotProvider). The transport sends replies.
    | You can also bind these contracts in a service provider instead.
    |
    */

    'participant_provider' => null,

    'bot_provider' => null,

    'transport' => TelegramBotSdkTransport::class,

    /*
    |--------------------------------------------------------------------------
    | Bundled Telegram transport
    |--------------------------------------------------------------------------
    |
    | Bot tokens keyed by the bot keys your BotProvider returns. Replace the
    | token resolver to look tokens up elsewhere, such as your database.
    |
    */

    'telegram' => [
        'token_resolver' => ConfigBotTokenResolver::class,
        'bots' => [
            'default' => env('TELEGRAM_BOT_TOKEN'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Table names
    |--------------------------------------------------------------------------
    */

    'tables' => [
        'conversations' => 'support_chat_conversations',
        'messages' => 'support_chat_messages',
        'tags' => 'support_chat_tags',
        'conversation_tag' => 'support_chat_conversation_tag',
        'saved_replies' => 'support_chat_saved_replies',
    ],

    /*
    |--------------------------------------------------------------------------
    | Staff user model
    |--------------------------------------------------------------------------
    |
    | The model of the panel users who send replies and read conversations.
    |
    */

    'user_model' => env('SUPPORT_CHAT_USER_MODEL', 'App\\Models\\User'),

    /*
    |--------------------------------------------------------------------------
    | Reply delivery
    |--------------------------------------------------------------------------
    |
    | Queue connection and name for the delivery job, and an optional named
    | rate limiter (RateLimiter::for(...)) to respect Telegram limits.
    |
    */

    'queue' => [
        'connection' => env('SUPPORT_CHAT_QUEUE_CONNECTION'),
        'name' => env('SUPPORT_CHAT_QUEUE'),
    ],

    'rate_limiter' => null,

    /*
    |--------------------------------------------------------------------------
    | Display timezone
    |--------------------------------------------------------------------------
    |
    | Times are stored in the application timezone (usually UTC). Staff see them
    | in this timezone, such as 'Europe/Kyiv'. Null shows the application timezone.
    |
    */

    'display_timezone' => env('SUPPORT_CHAT_TIMEZONE'),

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    |
    | Images people send and staff attach are re-encoded as JPEG to save space:
    | scaled down so the longest side is at most `max_dimension` pixels, with
    | metadata such as GPS location removed. They are kept on `disk`, which
    | should be private: the panel serves them to authorized staff only.
    |
    */

    'attachments' => [
        'disk' => env('SUPPORT_CHAT_ATTACHMENTS_DISK', 'local'),
        'directory' => 'support-chat',
        'max_upload_kb' => 10240,
        'max_dimension' => 1600,
        'quality' => 80,
    ],

];
