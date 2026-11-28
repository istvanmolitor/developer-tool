<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Turns an uploaded picture into the square the avatars are shown in. The
 * cropper in the browser already hands over a square file; this is the safety
 * net for everything that does not go through it, so a stored picture is never
 * stretched or cut off-centre by the layout.
 */
class AvatarImageService
{
    /**
     * The side of a stored picture, in pixels. Smaller pictures are kept at
     * their own size rather than blown up.
     */
    public const SIZE = 512;

    /**
     * Crop the picture to a centred square and scale it down to {@see SIZE}.
     * Returns the encoded bytes with the extension they should be stored
     * under, or null when GD cannot read the file — the caller then stores the
     * upload as it arrived.
     *
     * @return array{bytes: string, extension: string}|null
     */
    public function square(UploadedFile $file): ?array
    {
        $path = $file->getRealPath();

        if ($path === false || ! is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        $image = @imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            return null;
        }

        $image = $this->uprighted($image, $path);

        // Transparency only survives in PNG, so a picture that has it stays one.
        $transparent = ($file->getMimeType() ?? '') !== 'image/jpeg';

        $square = $this->crop($image, $transparent);

        imagedestroy($image);

        if ($square === null) {
            return null;
        }

        $bytes = $this->encode($square, $transparent);

        imagedestroy($square);

        if ($bytes === null) {
            return null;
        }

        return ['bytes' => $bytes, 'extension' => $transparent ? 'png' : 'jpg'];
    }

    /**
     * The centred square of the picture, scaled to at most {@see SIZE}.
     */
    private function crop(GdImage $image, bool $transparent): ?GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $side = min($width, $height);
        $size = min(self::SIZE, $side);

        $square = imagecreatetruecolor($size, $size);

        if (! $square instanceof GdImage) {
            return null;
        }

        if ($transparent) {
            imagealphablending($square, false);
            imagesavealpha($square, true);
            imagefilledrectangle($square, 0, 0, $size, $size, (int) imagecolorallocatealpha($square, 0, 0, 0, 127));
        } else {
            // JPEG has no transparency: fill what the picture does not cover.
            imagefilledrectangle($square, 0, 0, $size, $size, (int) imagecolorallocate($square, 255, 255, 255));
        }

        imagecopyresampled(
            $square,
            $image,
            0,
            0,
            (int) (($width - $side) / 2),
            (int) (($height - $side) / 2),
            $size,
            $size,
            $side,
            $side,
        );

        return $square;
    }

    /**
     * Apply the EXIF orientation a camera wrote into the file, so a picture
     * taken sideways is cropped the way it is displayed.
     */
    private function uprighted(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 0) : 0;

        $degrees = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($degrees === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $degrees, 0);

        if (! $rotated instanceof GdImage) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * The picture's bytes, as PNG when it may carry transparency, as JPEG
     * otherwise.
     */
    private function encode(GdImage $image, bool $transparent): ?string
    {
        ob_start();

        $written = $transparent ? imagepng($image) : imagejpeg($image, null, 90);

        $bytes = ob_get_clean();

        if (! $written || ! is_string($bytes) || $bytes === '') {
            return null;
        }

        return $bytes;
    }
}
