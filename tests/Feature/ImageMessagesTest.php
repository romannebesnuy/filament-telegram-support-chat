<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\ParticipantKey;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Facades\SupportChat;
use RomanNebesnuy\FilamentTelegramSupportChat\Jobs\DeliverReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Livewire\ConversationThread;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ImageOptimizer;

/**
 * A PNG with a transparent area, as bytes.
 */
function pngBytes(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height - 1, (int) imagecolorallocate($image, 200, 30, 30));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('support-chat.attachments.disk', 'local');

    $this->participant = new ParticipantKey('contact', '7');
    $this->bots->addChat($this->participant, 'news', '555');
    $this->conversation = SupportChat::conversationFor($this->participant, 'news', '555');
    $this->staff = $this->makeUser();
});

describe('optimizing', function (): void {
    it('scales an image down, flattens it onto white and re-encodes it as JPEG', function (): void {
        $image = (new ImageOptimizer(maxDimension: 800, quality: 80))->optimize(pngBytes(2400, 1200));

        expect($image)->not->toBeNull()
            ->and($image['mime'])->toBe('image/jpeg')
            ->and($image['width'])->toBe(800)
            ->and($image['height'])->toBe(400);

        $decoded = imagecreatefromstring($image['contents']);
        $transparentCorner = imagecolorsforindex($decoded, imagecolorat($decoded, 799, 0));

        expect($transparentCorner['red'])->toBeGreaterThan(240)
            ->and(getimagesizefromstring($image['contents'])[2])->toBe(IMAGETYPE_JPEG);
    });

    it('keeps small images at their size', function (): void {
        $image = (new ImageOptimizer(maxDimension: 1600))->optimize(pngBytes(300, 200));

        expect([$image['width'], $image['height']])->toBe([300, 200]);
    });

    it('refuses bytes that are not an image', function (): void {
        expect((new ImageOptimizer)->optimize('<svg xmlns="http://www.w3.org/2000/svg"/>'))->toBeNull()
            ->and((new ImageOptimizer)->optimize('not an image'))->toBeNull();
    });
});

describe('inbound', function (): void {
    it('downloads, optimizes and stores a photo a person sends', function (): void {
        config()->set('support-chat.attachments.max_dimension', 1000);
        $this->transport->files['photo-1'] = pngBytes(2000, 1000);

        $message = SupportChat::recordInbound($this->participant, 'news', '555', 'Our poster', 'ext-1', photoFileId: 'photo-1');

        expect($message->hasStoredImage())->toBeTrue()
            ->and($message->body)->toBe('Our poster')
            ->and($message->attachment_mime)->toBe('image/jpeg')
            ->and([$message->attachment_width, $message->attachment_height])->toBe([1000, 500])
            ->and($this->conversation->fresh()->last_message_preview)->toBe('📷 Our poster');

        Storage::disk('local')->assertExists($message->attachment_path);
    });

    it('describes a photo without a caption', function (): void {
        $this->transport->files['photo-1'] = pngBytes(100, 100);

        SupportChat::recordInbound($this->participant, 'news', '555', '', 'ext-1', photoFileId: 'photo-1');

        expect($this->conversation->fresh()->last_message_preview)->toBe('📷 Photo');
    });

    it('keeps the message when the photo cannot be downloaded', function (): void {
        $message = SupportChat::recordInbound($this->participant, 'news', '555', 'Caption', 'ext-1', photoFileId: 'missing');

        expect($message->exists)->toBeTrue()
            ->and($message->hasImage())->toBeTrue()
            ->and($message->hasStoredImage())->toBeFalse()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('does not download a re-delivered photo again', function (): void {
        $this->transport->files['photo-1'] = pngBytes(100, 100);
        $first = SupportChat::recordInbound($this->participant, 'news', '555', '', 'ext-1', photoFileId: 'photo-1');
        unset($this->transport->files['photo-1']);

        $again = SupportChat::recordInbound($this->participant, 'news', '555', '', 'ext-1', photoFileId: 'photo-1');

        expect($again->id)->toBe($first->id)
            ->and(Message::query()->count())->toBe(1)
            ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
    });
});

describe('outbound', function (): void {
    it('stores an optimized image and sends it with the caption', function (): void {
        $message = resolve(SendReply::class)->handle($this->conversation, ' Poster ', $this->staff, image: pngBytes(3000, 1500))->fresh();

        expect($message->status)->toBe(DeliveryStatus::Sent)
            ->and($message->attachment_width)->toBe(1600)
            ->and($this->transport->sent)->toBe([])
            ->and($this->transport->photos)->toHaveCount(1)
            ->and($this->transport->photos[0]['caption'])->toBe('Poster')
            ->and($this->transport->photos[0]['filename'])->toBe('image.jpg')
            ->and($this->transport->photos[0]['contents'])->toBe(Storage::disk('local')->get($message->attachment_path))
            ->and($this->conversation->fresh()->last_message_preview)->toBe('📷 Poster');
    });

    it('sends an image without a caption', function (): void {
        Queue::fake();

        $message = resolve(SendReply::class)->handle($this->conversation, '', $this->staff, image: pngBytes(10, 10));

        expect($message->hasStoredImage())->toBeTrue();
    });

    it('limits the caption to what Telegram allows under an image', function (): void {
        resolve(SendReply::class)->handle($this->conversation, str_repeat('a', SendReply::MAX_CAPTION_LENGTH + 1), $this->staff, image: pngBytes(10, 10));
    })->throws(ValidationException::class, 'The caption is too long');

    it('refuses a file that is not an image and stores nothing', function (): void {
        expect(fn () => resolve(SendReply::class)->handle($this->conversation, 'Hi', $this->staff, image: '%PDF-1.4'))
            ->toThrow(ValidationException::class, 'not an image');

        expect(Message::query()->count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('fails the delivery when the stored image is gone', function (): void {
        Queue::fake();
        $message = resolve(SendReply::class)->handle($this->conversation, '', $this->staff, image: pngBytes(10, 10));
        Storage::disk('local')->delete($message->attachment_path);

        (new DeliverReply($message->id))->handle($this->transport);

        expect($message->fresh()->status)->toBe(DeliveryStatus::Failed)
            ->and($this->transport->photos)->toBe([]);
    });
});

describe('thread', function (): void {
    beforeEach(function (): void {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff);
    });

    it('sends an attached image from the composer and clears it', function (): void {
        Queue::fake();

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->set('image', UploadedFile::fake()->image('poster.png', 2000, 1000))
            ->assertHasNoErrors()
            ->set('body', 'Our poster')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('image', null);

        $message = Message::query()->sole();

        expect($message->hasStoredImage())->toBeTrue()
            ->and($message->body)->toBe('Our poster');
    });

    it('rejects an attachment that is not an image', function (): void {
        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->set('image', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
            ->assertHasErrors('image')
            ->assertSet('image', null);
    });

    it('drops the attachment when switching to a note', function (): void {
        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->set('image', UploadedFile::fake()->image('poster.png', 10, 10))
            ->call('setMode', 'note')
            ->assertSet('image', null);
    });

    it('shows images in the thread through the panel', function (): void {
        $this->transport->files['photo-1'] = pngBytes(100, 50);
        $message = SupportChat::recordInbound($this->participant, 'news', '555', 'Look', 'ext-1', photoFileId: 'photo-1');

        Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
            ->assertSeeHtml('data-ftsc-image="'.$message->id.'"')
            ->assertSeeHtml($message->imageUrl())
            ->assertSeeHtml('openImage($el)')
            ->assertSeeHtml('data-ftsc-lightbox');

        $this->get($message->imageUrl())
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    });
});

describe('serving images', function (): void {
    it('keeps images from staff who may not use the support chat', function (): void {
        $this->transport->files['photo-1'] = pngBytes(10, 10);
        $message = SupportChat::recordInbound($this->participant, 'news', '555', '', 'ext-1', photoFileId: 'photo-1');
        $url = Filament::getPanel('admin')->route('support-chat.attachment', ['message' => $message->id]);

        $this->actingAs($this->makeUser('blocked@example.com'))->get($url)->assertForbidden();
    });

    it('requires a signed-in user', function (): void {
        $this->transport->files['photo-1'] = pngBytes(10, 10);
        $message = SupportChat::recordInbound($this->participant, 'news', '555', '', 'ext-1', photoFileId: 'photo-1');

        $this->get(Filament::getPanel('admin')->route('support-chat.attachment', ['message' => $message->id]))->assertRedirect();
    });

    it('returns not found for a message without an image', function (): void {
        $message = SupportChat::recordInbound($this->participant, 'news', '555', 'Text only', 'ext-1');

        $this->actingAs($this->staff)
            ->get(Filament::getPanel('admin')->route('support-chat.attachment', ['message' => $message->id]))
            ->assertNotFound();
    });
});
