<?php

declare(strict_types=1);

use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConversationListQuery;

beforeEach(function (): void {
    $this->olena = $this->participants->add('1', 'Olena Petrenko');
    SupportChat::recordInbound($this->olena, 'news', '501', 'news question');
    SupportChat::recordInbound($this->olena, 'events', '601', 'events question');
});

it('lists the distinct bot keys used by conversations', function (): void {
    expect(resolve(ConversationListQuery::class)->botKeys())->toBe(['events', 'news']);
});

it('filters a section by bot key', function (): void {
    $query = resolve(ConversationListQuery::class);

    expect($query->section('active', '', false, 7, 50, botKey: 'events')->pluck('bot_key')->all())->toBe(['events'])
        ->and($query->section('active', '', false, 7, 50)->count())->toBe(2)
        ->and(Conversation::query()->count())->toBe(2);
});
