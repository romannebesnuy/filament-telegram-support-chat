<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Support chat',
    'title' => 'Support chat',
    'empty' => [
        'no_conversations' => 'No conversations yet.',
        'nothing_found' => 'Nothing found.',
        'select_title' => 'Select a conversation',
        'select_text' => 'Pick a conversation on the left, or start a new chat.',
    ],
    'new_chat' => [
        'label' => 'New chat',
        'heading' => 'Start a new chat',
        'participant' => 'Person',
        'participant_placeholder' => 'Search by name, phone or username',
        'bot' => 'Bot',
        'submit' => 'Open chat',
    ],
    'list' => [
        'search' => 'Search',
        'unread_only' => 'Unread only',
        'active' => 'Active',
        'previous' => 'Previous',
        'you' => 'You:',
        'no_messages' => 'No messages yet',
        'unknown_participant' => 'Unknown person',
        'load_more' => 'Load more',
        'unread_count' => '{1} :count unread message|[2,*] :count unread messages',
    ],
    'thread' => [
        'back' => 'Back to conversations',
        'bot' => 'Bot',
        'send_via' => 'Send via',
        'switch_bot' => 'Switch the bot you reply through',
        'only_bot' => 'The only bot this person uses',
        'bot_blocked' => ':bot (blocked)',
        'blocked' => 'Blocked',
        'blocked_notice' => 'This person blocked the bot or can no longer be reached through it.',
        'load_older' => 'Load older messages',
        'new_messages' => 'New messages',
        'no_messages' => 'No messages yet. Write the first one.',
        'jump_to_latest' => 'Jump to latest messages',
        'placeholder' => 'Write a message…',
        'send' => 'Send',
        'retry' => 'Retry',
    ],
    'status' => [
        'received' => 'Received',
        'pending' => 'Sending',
        'sent' => 'Sent',
        'failed' => 'Failed',
        'blocked' => 'Blocked',
    ],
    'time' => [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
    ],
    'validation' => [
        'empty' => 'Write a message first.',
        'too_long' => 'The message is too long. Telegram allows up to :max characters.',
        'chat_unavailable' => 'This person cannot be reached through this bot. They may have blocked it.',
    ],
];
