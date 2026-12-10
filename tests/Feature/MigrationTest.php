<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

it('creates the support chat tables', function (): void {
    expect(Schema::hasTable('support_chat_conversations'))->toBeTrue()
        ->and(Schema::hasTable('support_chat_messages'))->toBeTrue()
        ->and(Schema::hasColumns('support_chat_conversations', ['participant_type', 'participant_id', 'bot_key', 'staff_read_message_id', 'last_reply_at']))->toBeTrue();
});

it('rolls the tables back', function (): void {
    (include __DIR__.'/../../database/migrations/create_support_chat_tables.php.stub')->down();

    expect(Schema::hasTable('support_chat_conversations'))->toBeFalse()
        ->and(Schema::hasTable('support_chat_messages'))->toBeFalse();
});

it('keeps index names within the MySQL and MariaDB 64 character limit', function (): void {
    $names = collect(['support_chat_conversations', 'support_chat_messages'])
        ->flatMap(fn (string $table): array => array_column(Schema::getIndexes($table), 'name'))
        ->reject(fn (string $name): bool => $name === 'primary');

    expect($names)->not->toBeEmpty()
        ->and($names->filter(fn (string $name): bool => strlen($name) > 64)->all())->toBe([]);
});

it('adds the hidden_at column and removes it on rollback', function (): void {
    expect(Schema::hasColumn('support_chat_conversations', 'hidden_at'))->toBeTrue();

    (include __DIR__.'/../../database/migrations/add_hidden_at_to_support_chat_conversations.php.stub')->down();

    expect(Schema::hasColumn('support_chat_conversations', 'hidden_at'))->toBeFalse();
});

it('adds the marked_unread_at column and removes it on rollback', function (): void {
    expect(Schema::hasColumn('support_chat_conversations', 'marked_unread_at'))->toBeTrue();

    (include __DIR__.'/../../database/migrations/add_marked_unread_at_to_support_chat_conversations.php.stub')->down();

    expect(Schema::hasColumn('support_chat_conversations', 'marked_unread_at'))->toBeFalse();
});

it('adds the edit and delete columns and removes them on rollback', function (): void {
    $columns = ['edit_history', 'edited_at', 'edited_by_id', 'deleted_at', 'deleted_by_id'];

    expect(Schema::hasColumns('support_chat_messages', $columns))->toBeTrue();

    (include __DIR__.'/../../database/migrations/add_edits_to_support_chat_messages.php.stub')->down();

    expect(collect($columns)->filter(fn (string $column): bool => Schema::hasColumn('support_chat_messages', $column))->all())->toBe([]);
});
