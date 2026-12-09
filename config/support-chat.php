<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Table names
    |--------------------------------------------------------------------------
    |
    | Rename the plugin's tables if they clash with tables in your app.
    |
    */

    'tables' => [
        'conversations' => 'support_chat_conversations',
        'messages' => 'support_chat_messages',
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
    | Reply delivery queue
    |--------------------------------------------------------------------------
    */

    'queue' => [
        'connection' => env('SUPPORT_CHAT_QUEUE_CONNECTION'),
        'name' => env('SUPPORT_CHAT_QUEUE'),
    ],

];
