<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Livewire\Livewire;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationThread;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\DisplayTimezone;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs($this->makeUser());

    $olena = $this->participants->add('1', 'Olena Petrenko', '+380 67 111 2233');
    $this->bots->addChat($olena->key(), 'news', '501');
    $this->conversation = SupportChat::conversationFor($olena, 'news', '501');
});

it('falls back to the application timezone', function (): void {
    config(['support-chat.display_timezone' => null, 'app.timezone' => 'UTC']);

    expect(DisplayTimezone::name())->toBe('UTC');
});

it('shows stored UTC times in the display timezone, with a clock', function (): void {
    config(['support-chat.display_timezone' => 'Europe/Kyiv']);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 22:45:00', 'UTC'));
    Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'body' => 'Late question',
        'created_at' => CarbonImmutable::parse('2026-12-10 22:30:00', 'UTC'),
    ]);

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->assertSeeHtml('title="11.12.2026 00:30">00:30</time>')
        ->assertSeeHtml('data-ftsc-clock')
        ->assertSee('Europe/Kyiv (UTC+02:00)')
        ->assertSee('00:45')
        ->assertSee('11 December');
});
