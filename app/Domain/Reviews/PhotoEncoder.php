<?php

namespace App\Domain\Reviews;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Re-encodes a customer photo with GD (review and return photos): the
 * picture is read, turned upright by its EXIF orientation, made no larger
 * than MAX_EDGE on its long side, laid on white (a transparent PNG) and
 * written as a fresh JPEG. Nothing of the original file is kept: no EXIF
 * (location, device, date), no ICC or XMP block, no trailing bytes.
 */
class PhotoEncoder
{
    /** Longest side of a stored photo, pixels. */
    public const MAX_EDGE = 2000;

    public const QUALITY = 85;

    /** The accepted types (the form's accept and the validation's mimes). */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** Photos per product or per return. */
    public const MAX_FILES = 3;

    /** Largest upload, kilobytes (10 MB). */
    public const MAX_KILOBYTES = 10240;

    /**
     * The JPEG bytes of the cleaned photo.
     *
     * @throws ValidationException when the file is not a picture GD can read
     */
    public function encode(UploadedFile $file): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['photos' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.')]);
        }

        $image = $this->upright($image, $file);
        $image = $this->fit($image);

        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imageinterlace($canvas, true);

        ob_start();
        imagejpeg($canvas, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /** Turns the picture the way the camera held it (EXIF Orientation 3, 6, 8; mirrored ones too). */
    private function upright(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array(strtolower((string) $file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)) {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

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

    private function fit(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $edge = max($width, $height);

        if ($edge <= self::MAX_EDGE) {
            return $image;
        }

        $scale = self::MAX_EDGE / $edge;
        $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);

        return $resized instanceof GdImage ? $resized : $image;
    }
}
