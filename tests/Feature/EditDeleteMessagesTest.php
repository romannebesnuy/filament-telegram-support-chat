<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\DeleteMessage;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\EditMessage;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationThread;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->staff = $this->makeUser();
    $this->actingAs($this->staff);

    $this->olena = $this->participants->add('1', 'Olena Petrenko', '+380 67 111 2233');
    $this->bots->addChat($this->olena->key(), 'news', '501');
    $this->conversation = SupportChat::conversationFor($this->olena, 'news', '501');

    $this->reply = fn (array $attributes = []): Message => Message::factory()->outbound()->create([
        'conversation_id' => $this->conversation->id,
        'body' => 'See you on Sunday',
        'telegram_message_id' => '900',
        'sent_by_id' => $this->staff->getKey(),
        ...$attributes,
    ]);
});

describe('editing', function (): void {
    it('edits a sent reply in Telegram and keeps the earlier text', function (): void {
        $reply = ($this->reply)();

        resolve(EditMessage::class)->handle($reply, ' See you on Saturday ', $this->staff);

        $reply->refresh();

        expect($this->transport->changes)->toBe([['kind' => 'text', 'botKey' => 'news', 'chatId' => '501', 'messageId' => '900', 'text' => 'See you on Saturday']])
            ->and($reply->body)->toBe('See you on Saturday')
            ->and($reply->isEdited())->toBeTrue()
            ->and((string) $reply->edited_by_id)->toBe((string) $this->staff->getKey())
            ->and(array_column($reply->editHistory(), 'body'))->toBe(['See you on Sunday'])
            ->and($this->conversation->fresh()->last_message_preview)->toBe('See you on Saturday');
    });

    it('edits the caption of a reply with an image', function (): void {
        $reply = ($this->reply)(['attachment_type' => 'image', 'body' => 'Old caption']);

        resolve(EditMessage::class)->handle($reply, 'New caption', $this->staff);

        expect($this->transport->changes[0]['kind'])->toBe('caption')
            ->and($reply->fresh()->body)->toBe('New caption');
    });

    it('edits a note without Telegram', function (): void {
        $note = Message::factory()->note()->create(['conversation_id' => $this->conversation->id, 'body' => 'Call her back']);

        resolve(EditMessage::class)->handle($note, 'Called, all good', $this->staff);

        expect($this->transport->changes)->toBe([])
            ->and($note->fresh()->body)->toBe('Called, all good');
    });

    it('keeps the text when Telegram refuses the change', function (): void {
        $reply = ($this->reply)();
        $this->transport->willReturn(DeliveryResult::failed('Bad Request: message to edit not found'));

        expect(fn () => resolve(EditMessage::class)->handle($reply, 'Changed', $this->staff))->toThrow(ValidationException::class);

        expect($reply->fresh()->body)->toBe('See you on Sunday')
            ->and($reply->fresh()->isEdited())->toBeFalse();
    });

    it('does not edit a reply Telegram never received', function (): void {
        $reply = ($this->reply)(['status' => DeliveryStatus::Failed, 'telegram_message_id' => null]);

        expect($reply->canBeEdited())->toBeFalse()
            ->and(fn () => resolve(EditMessage::class)->handle($reply, 'Changed', $this->staff))->toThrow(ValidationException::class);
    });

    it('edits from the composer and shows the message as edited', function (): void {
        $reply = ($this->reply)();

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('data-ftsc-edit="'.$reply->id.'"')
            ->call('startEdit', $reply->id)
            ->assertSet('editingId', $reply->id)
            ->assertSet('body', 'See you on Sunday')
            ->assertSeeHtml('data-ftsc-editing="'.$reply->id.'"')
            ->set('body', 'See you on Saturday')
            ->call('send')
            ->assertSet('editingId', null)
            ->assertSet('body', '')
            ->assertSee('See you on Saturday')
            ->assertSeeHtml('data-ftsc-edit-history="'.$reply->id.'"');

        expect(Message::query()->where('conversation_id', $this->conversation->id)->count())->toBe(1);
    });
});

describe('deleting', function (): void {
    it('deletes a sent reply in Telegram and keeps it for staff, marked deleted', function (): void {
        $reply = ($this->reply)();

        resolve(DeleteMessage::class)->handle($reply, $this->staff);

        $reply->refresh();

        expect($this->transport->changes)->toBe([['kind' => 'delete', 'botKey' => 'news', 'chatId' => '501', 'messageId' => '900', 'text' => null]])
            ->and($reply->isDeleted())->toBeTrue()
            ->and((string) $reply->deleted_by_id)->toBe((string) $this->staff->getKey())
            ->and($reply->body)->toBe('See you on Sunday');
    });

    it('refuses to delete a reply older than Telegram allows', function (): void {
        $reply = ($this->reply)(['sent_at' => now()->subHours(Message::DELETE_WINDOW_HOURS + 1)]);

        expect(fn () => resolve(DeleteMessage::class)->handle($reply, $this->staff))->toThrow(ValidationException::class);

        expect($this->transport->changes)->toBe([])
            ->and($reply->fresh()->isDeleted())->toBeFalse();
    });

    it('keeps the reply when Telegram refuses to delete it', function (): void {
        $reply = ($this->reply)();
        $this->transport->willReturn(DeliveryResult::failed("Bad Request: message can't be deleted"));

        expect(fn () => resolve(DeleteMessage::class)->handle($reply, $this->staff))->toThrow(ValidationException::class);

        expect($reply->fresh()->isDeleted())->toBeFalse();
    });

    it('deletes a reply that never reached the person without asking Telegram', function (): void {
        $reply = ($this->reply)(['status' => DeliveryStatus::Failed, 'telegram_message_id' => null]);

        resolve(DeleteMessage::class)->handle($reply, $this->staff);

        expect($this->transport->changes)->toBe([])
            ->and($reply->fresh()->isDeleted())->toBeTrue();
    });

    it('shows a deleted message greyed out with who deleted it, without reply or edit buttons', function (): void {
        $reply = ($this->reply)();

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('deleteMessage', $reply->id)
            ->assertSeeHtml('data-ftsc-deleted="'.$reply->id.'"')
            ->assertSee('See you on Sunday')
            ->assertDontSeeHtml('data-ftsc-edit="'.$reply->id.'"')
            ->assertDontSeeHtml('data-ftsc-delete="'.$reply->id.'"')
            ->assertDontSeeHtml('data-ftsc-reply="'.$reply->id.'"');
    });

    it('stops editing a message that gets deleted', function (): void {
        $reply = ($this->reply)();

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->call('startEdit', $reply->id)
            ->call('deleteMessage', $reply->id)
            ->assertSet('editingId', null)
            ->assertSet('body', '');
    });
});
