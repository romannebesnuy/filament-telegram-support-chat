<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Pages\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;

it('registers the plugin on the panel', function (): void {
    expect(Filament::getPanel('admin')->hasPlugin(FilamentTelegramSupportChatPlugin::ID))->toBeTrue();
});

it('serves the support chat page to authorized users', function (): void {
    $this->actingAs($this->makeUser())
        ->get(SupportChat::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('ftsc-scope', escape: false);
});

it('forbids users the authorize callback rejects', function (): void {
    $this->actingAs($this->makeUser('blocked@example.com'))
        ->get(SupportChat::getUrl(panel: 'admin'))
        ->assertForbidden();
});

it('uses the default slug', function (): void {
    expect(SupportChat::getSlug(Filament::getPanel('admin')))->toBe('support-chat');
});
