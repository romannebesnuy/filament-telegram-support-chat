<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a message's image to staff who may use the support chat. Images
 * live on a private disk, so they are never reachable without this check.
 */
final class ShowAttachment
{
    public function __invoke(int $message): StreamedResponse
    {
        abort_unless(FilamentTelegramSupportChatPlugin::get()->isAuthorized(), 403);

        $model = Message::query()->findOrFail($message);
        abort_unless($model->hasStoredImage(), 404);

        $disk = Storage::disk((string) $model->attachment_disk);
        abort_unless($disk->exists((string) $model->attachment_path), 404);

        return $disk->response((string) $model->attachment_path, null, [
            'Content-Type' => (string) $model->attachment_mime,
            'Cache-Control' => 'private, max-age=604800, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
