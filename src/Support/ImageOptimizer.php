<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use GdImage;

/**
 * Re-encodes an image as a smaller JPEG: turned upright from its EXIF
 * orientation, scaled so its longest side fits, transparency flattened onto
 * white, and all metadata (camera, GPS location) dropped.
 */
final class ImageOptimizer
{
    /** Larger images are refused instead of decoded, to bound memory use. */
    public const int MAX_PIXELS = 50_000_000;

    /** @var list<int> */
    private const array SUPPORTED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP];

    public function __construct(
        private readonly int $maxDimension = 1600,
        private readonly int $quality = 80,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            max(320, (int) config('support-chat.attachments.max_dimension', 1600)),
            min(95, max(40, (int) config('support-chat.attachments.quality', 80))),
        );
    }

    /**
     * @return array{contents: string, mime: string, width: int, height: int}|null null when the bytes are not a supported image
     */
    public function optimize(string $bytes): ?array
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], self::SUPPORTED_TYPES, true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        if (! function_exists('imagecreatefromstring')) {
            return $this->unchanged($bytes, $info);
        }

        $source = @imagecreatefromstring($bytes);

        if (! $source instanceof GdImage) {
            return null;
        }

        $source = $this->orient($source, $info[2] === IMAGETYPE_JPEG ? $this->exifOrientation($bytes) : 1);
        [$width, $height] = $this->fit(imagesx($source), imagesy($source));

        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        imageinterlace($canvas, true);

        ob_start();
        imagejpeg($canvas, null, $this->quality);
        $contents = (string) ob_get_clean();

        return ['contents' => $contents, 'mime' => 'image/jpeg', 'width' => $width, 'height' => $height];
    }

    /**
     * Without GD the image is kept as it is, when browsers and Telegram can show it.
     *
     * @param  array{0: int, 1: int, 2: int, mime: string}  $info
     * @return array{contents: string, mime: string, width: int, height: int}|null
     */
    private function unchanged(string $bytes, array $info): ?array
    {
        if (! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }

        return ['contents' => $bytes, 'mime' => $info['mime'], 'width' => $info[0], 'height' => $info[1]];
    }

    /**
     * @return array{int<1, max>, int<1, max>}
     */
    private function fit(int $width, int $height): array
    {
        $scale = min(1, $this->maxDimension / max($width, $height));

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    private function exifOrientation(string $bytes): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));

        return is_array($exif) && isset($exif['Orientation']) && is_numeric($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
