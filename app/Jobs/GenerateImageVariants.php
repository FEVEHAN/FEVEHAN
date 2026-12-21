<?php

namespace App\Jobs;

use App\Domain\Media\ImageVariants;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes the responsive copies of an uploaded image (App\Domain\Media\
 * ImageVariants) for the places it appears in, then records the
 * original's width and height on the record when it has those columns
 * (a product photo), so <x-media> reserves the right box.
 *
 * A record deleted before the job runs drops the job; an image replaced
 * in the meantime only gets its copies (the new one has its own job).
 */
class GenerateImageVariants implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public bool $deleteWhenMissingModels = true;

    /** Memory a 40-megapixel picture needs while it is resized, in bytes. */
    private const MEMORY = 1024 * 1024 * 1024;

    /**
     * @param  list<string>  $places  Media::PLACES names ("card", "gallery" …; "any" for no place)
     */
    public function __construct(
        public string $path,
        public array $places,
        public ?Model $record = null,
    ) {}

    public function handle(ImageVariants $variants): void
    {
        $previousLimit = (string) ini_get('memory_limit');
        $raise = $previousLimit !== '-1' && $this->bytes($previousLimit) < self::MEMORY;

        if ($raise) {
            ini_set('memory_limit', (string) self::MEMORY);
        }

        try {
            $size = $variants->generate($this->path, ImageVariants::widthsFor($this->places));
        } finally {
            if ($raise) {
                ini_set('memory_limit', $previousLimit);
            }
        }

        if ($size === null || $this->record === null) {
            return;
        }

        $attributes = $this->record->getAttributes();

        if (array_key_exists('width', $attributes) && array_key_exists('height', $attributes) && ($attributes['path'] ?? null) === $this->path) {
            $this->record->forceFill($size)->saveQuietly();
        }
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    /** "128M" → 134217728. */
    private function bytes(string $limit): int
    {
        $number = (int) $limit;

        return match (strtolower(substr(trim($limit), -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
