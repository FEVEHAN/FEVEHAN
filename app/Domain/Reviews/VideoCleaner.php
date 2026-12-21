<?php

namespace App\Domain\Reviews;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Takes the personal details out of a customer's video (MP4, MOV) without
 * re-encoding it: the metadata boxes (place, device, title) become empty
 * "free" boxes and the recording dates are zeroed. Every box keeps its
 * size, so the picture and the sound are untouched.
 */
class VideoCleaner
{
    /** The accepted types (the form's accept and the validation's mimetypes). */
    public const TYPES = ['video/mp4', 'application/mp4', 'video/x-m4v', 'video/quicktime'];

    /** Largest upload, kilobytes (50 MB). */
    public const MAX_KILOBYTES = 51200;

    /** Boxes that hold other boxes. */
    private const CONTAINERS = ['moov', 'trak', 'mdia'];

    /** Boxes that say who, where and with what. */
    private const PERSONAL = ['udta', 'meta', 'uuid', 'XMP_'];

    /** Boxes that start with a version byte, flags and two dates. */
    private const DATED = ['mvhd', 'tkhd', 'mdhd'];

    /**
     * Cleans the uploaded file in place.
     *
     * @throws ValidationException when the file is not an MP4 or MOV video
     */
    public function clean(UploadedFile $file): void
    {
        $handle = @fopen((string) $file->getRealPath(), 'r+b');

        if ($handle === false) {
            throw self::unreadable();
        }

        try {
            if (! $this->walk($handle, 0, (int) (fstat($handle)['size'] ?? 0))) {
                throw self::unreadable();
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Visits the boxes between two offsets; true when one of them is moov.
     *
     * @param  resource  $handle
     */
    private function walk($handle, int $offset, int $end, int $depth = 0): bool
    {
        $found = false;

        while ($offset + 8 <= $end) {
            fseek($handle, $offset);
            $header = (string) fread($handle, 16);

            if (strlen($header) < 8) {
                return $found;
            }

            $size = (int) unpack('N', $header)[1];
            $type = substr($header, 4, 4);
            $head = 8;

            if ($size === 1 && strlen($header) === 16) {
                $size = (int) unpack('J', substr($header, 8))[1];
                $head = 16;
            } elseif ($size === 0) {
                $size = $end - $offset;
            }

            // A size that does not fit: not a video, or a damaged one.
            if ($size < $head || $offset + $size > $end) {
                throw self::unreadable();
            }

            if (in_array($type, self::PERSONAL, true)) {
                $this->blank($handle, $offset, $head, $size);
            } elseif (in_array($type, self::DATED, true)) {
                $this->undate($handle, $offset + $head);
            } elseif (in_array($type, self::CONTAINERS, true) && $depth < 4) {
                $this->walk($handle, $offset + $head, $offset + $size, $depth + 1);
            }

            $found = $found || $type === 'moov';
            $offset += $size;
        }

        return $found;
    }

    /** @param  resource  $handle */
    private function blank($handle, int $offset, int $head, int $size): void
    {
        fseek($handle, $offset + 4);
        fwrite($handle, 'free');
        fseek($handle, $offset + $head);

        for ($left = $size - $head; $left > 0; $left -= 8192) {
            fwrite($handle, str_repeat("\0", min(8192, $left)));
        }
    }

    /** @param  resource  $handle */
    private function undate($handle, int $offset): void
    {
        fseek($handle, $offset);
        $long = ord((string) fread($handle, 1)) === 1;
        fseek($handle, $offset + 4);
        fwrite($handle, str_repeat("\0", $long ? 16 : 8));
    }

    private static function unreadable(): ValidationException
    {
        return ValidationException::withMessages(['reviews' => __('Video okunamadı. MP4 ya da MOV biçiminde bir video seçin.')]);
    }
}
