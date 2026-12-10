<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;
use Throwable;

/**
 * Optimizes images and keeps them on the configured attachments disk.
 */
final class ImageStore
{
    public const string TYPE = 'image';

    /**
     * Optimizes and stores an image. Returns the message attributes that
     * describe it, or null when the bytes are not a supported image.
     *
     * @return array{attachment_type: string, attachment_disk: string, attachment_path: string, attachment_mime: string, attachment_size: int, attachment_width: int, attachment_height: int}|null
     */
    public function store(string $bytes): ?array
    {
        $image = ImageOptimizer::fromConfig()->optimize($bytes);

        if ($image === null) {
            return null;
        }

        $disk = self::disk();
        $directory = trim((string) config('support-chat.attachments.directory', 'support-chat'), '/');
        $extension = $image['mime'] === 'image/jpeg' ? 'jpg' : Str::after($image['mime'], '/');
        $path = ltrim($directory.'/'.now()->format('Y/m').'/'.Str::ulid()->toBase32().'.'.$extension, '/');

        if (! Storage::disk($disk)->put($path, $image['contents'])) {
            return null;
        }

        return [
            'attachment_type' => self::TYPE,
            'attachment_disk' => $disk,
            'attachment_path' => $path,
            'attachment_mime' => $image['mime'],
            'attachment_size' => strlen($image['contents']),
            'attachment_width' => min(65535, $image['width']),
            'attachment_height' => min(65535, $image['height']),
        ];
    }

    /**
     * Attributes of an image that was expected but could not be stored.
     *
     * @return array{attachment_type: string}
     */
    public static function missing(): array
    {
        return ['attachment_type' => self::TYPE];
    }

    public function contents(Message $message): ?string
    {
        if (! $message->hasStoredImage()) {
            return null;
        }

        try {
            return Storage::disk((string) $message->attachment_disk)->get((string) $message->attachment_path);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes  as returned by store()
     */
    public function discard(array $attributes): void
    {
        if (is_string($attributes['attachment_disk'] ?? null) && is_string($attributes['attachment_path'] ?? null)) {
            Storage::disk($attributes['attachment_disk'])->delete($attributes['attachment_path']);
        }
    }

    /**
     * The configured transport, when it can send and download images.
     */
    public static function mediaTransport(): ?MediaTransport
    {
        /** @var object $transport */
        $transport = app()->make(MessageTransport::class);

        return $transport instanceof MediaTransport ? $transport : null;
    }

    public static function disk(): string
    {
        $disk = config('support-chat.attachments.disk');

        return is_string($disk) && $disk !== '' ? $disk : (string) config('filesystems.default', 'local');
    }

    public static function maxUploadKilobytes(): int
    {
        return max(1, (int) config('support-chat.attachments.max_upload_kb', 10240));
    }
}
