<?php

namespace App\Domain\Media;

use App\Jobs\GenerateImageVariants;
use App\View\Components\Media;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The responsive copies of an uploaded image that <x-media> asks for
 * (App\View\Components\Media): beside "products/abc.jpg" one file per
 * width and format, "products/abc-640.avif", "-640.webp", "-640.jpg".
 * Widths come from the image places (Media::PLACES, from sg_imagery.py ›
 * SLOTS) where the image can appear.
 *
 * Written with GD: EXIF orientation applied, metadata dropped, never
 * enlarged (a width above the original gets the original size, so every
 * srcset entry exists), JPEG flattened on white.
 */
final class ImageVariants
{
    /** The disk uploads and their copies live on (Media resolves paths there). */
    public const DISK = 'public';

    /** Places of a product photo: card, gallery, gallery grid, thumbnails, the lightbox. */
    public const PRODUCT_PLACES = ['card', 'gallery', 'gallery-grid', 'thumb-80', 'thumb-56', 'thumb-40', 'any'];

    /** Places of a cover or portrait: article and editorial cards, collection cards. */
    public const COVER_PLACES = ['any', 'card', 'category', 'category-side'];

    /** Encoder quality per format. */
    public const QUALITY = ['avif' => 52, 'webp' => 76, 'jpg' => 80];

    /** Largest picture decoded, in pixels (about 40 megapixels). */
    public const MAX_PIXELS = 40_000_000;

    /**
     * Widths of the given places, smallest first.
     *
     * @param  list<string>  $places
     * @return list<int>
     */
    public static function widthsFor(array $places): array
    {
        $widths = [];

        foreach ($places as $place) {
            $widths = [...$widths, ...(Media::PLACES[$place] ?? Media::ANY_PLACE)['widths']];
        }

        $widths = array_values(array_unique($widths));
        sort($widths);

        return $widths;
    }

    /**
     * Every width any place uses: what is looked for when an image goes.
     *
     * @return list<int>
     */
    public static function allWidths(): array
    {
        return self::widthsFor([...array_keys(Media::PLACES), 'any']);
    }

    /** "products/abc.jpg", 640, "avif" → "products/abc-640.avif". */
    public static function variantPath(string $path, int $width, string $extension): string
    {
        return preg_replace('/\.[A-Za-z0-9]+$/', '', $path)."-{$width}.{$extension}";
    }

    /** Whether the path is an upload on the media disk (not an address or a file in public/). */
    public static function isStored(?string $path): bool
    {
        return filled($path)
            && ! Str::startsWith($path, ['/', 'http://', 'https://'])
            && self::disk()->exists($path);
    }

    /**
     * An address to preview the image in the panel: the copy nearest the
     * width when it exists, else the original, also for the demo pictures
     * kept in public/.
     */
    public static function previewUrl(?string $path, ?int $width = null): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (Str::startsWith($path, ['/', 'http://', 'https://'])) {
            return $path;
        }

        $disk = self::disk();

        if ($width !== null && $disk->exists($variant = self::variantPath($path, $width, 'jpg'))) {
            return $disk->url($variant);
        }

        if ($disk->exists($path)) {
            return $disk->url($path);
        }

        return is_file(public_path($path)) ? asset($path) : null;
    }

    /**
     * Writes the copies of a stored image.
     *
     * @param  list<int>  $widths
     * @return array{width: int, height: int}|null the original's size, null when the file is gone
     */
    public function generate(string $path, array $widths): ?array
    {
        $disk = self::disk();

        if (! $disk->exists($path)) {
            return null;
        }

        $source = $this->decode((string) $disk->get($path));
        $originalWidth = imagesx($source);
        $originalHeight = imagesy($source);

        foreach ($widths as $width) {
            $targetWidth = min($width, $originalWidth);
            $targetHeight = max(1, (int) round($targetWidth * $originalHeight / $originalWidth));
            $resized = $targetWidth === $originalWidth ? $source : $this->resize($source, $targetWidth, $targetHeight);

            foreach (self::QUALITY as $extension => $quality) {
                $disk->put(self::variantPath($path, $width, $extension), $this->encode($resized, $extension, $quality), 'public');
            }

            unset($resized);
        }

        unset($source);

        return ['width' => $originalWidth, 'height' => $originalHeight];
    }

    /** Removes the copies of an image (every width any place uses). */
    public function deleteVariants(string $path): void
    {
        $files = [];

        foreach (self::allWidths() as $width) {
            foreach (array_keys(self::QUALITY) as $extension) {
                $files[] = self::variantPath($path, $width, $extension);
            }
        }

        self::disk()->delete($files);
    }

    /** Removes an upload and its copies, unless another record still shows it. */
    public function discard(string $path, bool $stillUsed = false): void
    {
        if ($stillUsed || ! self::isStored($path)) {
            return;
        }

        $this->deleteVariants($path);
        self::disk()->delete($path);
    }

    /**
     * After a record with an image attribute is saved: a new image gets its
     * copies (queued), a replaced one goes with its copies.
     *
     * @param  list<string>  $places
     */
    public function track(Model $record, string $attribute, array $places): void
    {
        if (! $record->wasRecentlyCreated && ! $record->wasChanged($attribute)) {
            return;
        }

        $old = $record->wasRecentlyCreated ? null : $record->getOriginal($attribute);
        $new = $record->getAttribute($attribute);

        if (is_string($old) && $old !== $new) {
            $this->discard($old, $record::query()->where($attribute, $old)->whereKeyNot($record->getKey())->exists());
        }

        if (is_string($new) && self::isStored($new)) {
            GenerateImageVariants::dispatch($new, $places, $record)->afterCommit();
        }
    }

    /** After a record with an image attribute is deleted. */
    public function forget(Model $record, string $attribute): void
    {
        $path = $record->getAttribute($attribute);

        if (is_string($path)) {
            $this->discard($path, $record::query()->where($attribute, $path)->exists());
        }
    }

    private static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    private function decode(string $bytes): GdImage
    {
        $size = @getimagesizefromstring($bytes);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new RuntimeException('The file is not an image GD can read.');
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new RuntimeException("The image is too large to resize ({$size[0]}×{$size[1]}).");
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw new RuntimeException('The file is not an image GD can read.');
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $this->orient($image, $bytes, $size[2]);
    }

    /** Turns a camera picture upright by its EXIF orientation. */
    private function orient(GdImage $image, string $bytes, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if (! $rotated instanceof GdImage) {
            return $image;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($rotated, IMG_FLIP_HORIZONTAL);
        }

        return $rotated;
    }

    private function resize(GdImage $source, int $width, int $height): GdImage
    {
        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $target;
    }

    private function encode(GdImage $image, string $extension, int $quality): string
    {
        ob_start();

        try {
            match ($extension) {
                'avif' => $this->withAlpha($image, fn (GdImage $frame): bool => imageavif($frame, null, $quality, 6)),
                'webp' => $this->withAlpha($image, fn (GdImage $frame): bool => imagewebp($frame, null, $quality)),
                default => $this->onWhite($image, fn (GdImage $frame): bool => imagejpeg($frame, null, $quality)),
            };

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @param  callable(GdImage): bool  $write */
    private function withAlpha(GdImage $image, callable $write): void
    {
        imagesavealpha($image, true);

        if (! $write($image)) {
            throw new RuntimeException('The image could not be encoded.');
        }
    }

    /** @param  callable(GdImage): bool  $write */
    private function onWhite(GdImage $image, callable $write): void
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imageinterlace($flat, true);

        if (! $write($flat)) {
            throw new RuntimeException('The image could not be encoded.');
        }
    }
}
