<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/**
 * <x-media>: the image box whose ratio is known before the picture loads
 * (design-system/src/ui.py › media, mockup; styleguide › Görseller).
 *
 * With an image (a ProductImage, or any record with path, alt, width and
 * height, or a plain path): <picture> with AVIF and WebP sources and a JPEG
 * <img>, srcset and sizes from the image place (Görseller › Görsel
 * Yerleri), width and height, lazy loading; the first screen's largest
 * picture takes priority (fetchpriority="high", loading="eager").
 * The queue writes one file per width and format beside the upload:
 * "products/amber-ve-sedir-1.jpg" → "products/amber-ve-sedir-1-640.avif".
 *
 * Without an image: the CSS mockup (shape, tone, lit), named by alt when it
 * carries meaning, hidden from screen readers when it does not.
 */
class Media extends Component
{
    /**
     * Image places: sizes and srcset widths, from the layout tokens
     * (design-system/src/sg_imagery.py › SLOTS).
     *
     * @var array<string, array{sizes: string, widths: list<int>}>
     */
    public const PLACES = [
        'card' => [
            'sizes' => '(min-width: 1366px) 312px, (min-width: 1024px) calc(25vw - 30px), (min-width: 640px) calc(25vw - 38px), calc(50vw - 22px)',
            'widths' => [240, 360, 480, 640, 800],
        ],
        'gallery' => [
            'sizes' => '(min-width: 1366px) 760px, (min-width: 1024px) calc(59.5vw - 52px), (min-width: 640px) calc(50vw - 64px), calc(100vw - 32px)',
            'widths' => [320, 480, 640, 800, 1000, 1200, 1600, 2000],
        ],
        'gallery-grid' => [
            'sizes' => '(min-width: 1366px) 376px, (min-width: 1024px) calc(29.75vw - 30px), (min-width: 640px) calc(50vw - 64px), calc(100vw - 32px)',
            'widths' => [320, 480, 640, 800, 1000, 1200, 1600],
        ],
        'hero' => [
            'sizes' => '100vw',
            'widths' => [640, 960, 1280, 1600, 1920, 2560],
        ],
        'category' => [
            'sizes' => '(min-width: 1366px) 776px, (min-width: 1024px) calc(60vw - 43px), (min-width: 640px) calc(60vw - 72px), calc(100vw - 32px)',
            'widths' => [480, 640, 800, 1000, 1200, 1600],
        ],
        'category-side' => [
            'sizes' => '(min-width: 1366px) 518px, (min-width: 1024px) calc(40vw - 29px), (min-width: 640px) calc(40vw - 48px), calc(50vw - 22px)',
            'widths' => [320, 480, 640, 800, 1000],
        ],
        'thumb-80' => ['sizes' => '80px', 'widths' => [80, 160, 240]],
        'thumb-56' => ['sizes' => '56px', 'widths' => [56, 112, 168]],
        'thumb-40' => ['sizes' => '40px', 'widths' => [40, 80, 120]],
    ];

    /**
     * A box with no named place (an article picture, a customer photo): the
     * whole viewport as the upper bound, so the browser never picks a file
     * that is too small.
     *
     * @var array{sizes: string, widths: list<int>}
     */
    public const ANY_PLACE = [
        'sizes' => '100vw',
        'widths' => [320, 480, 640, 800, 1000, 1200, 1600, 2000],
    ];

    /** The width the <img> falls back to: the one nearest this. */
    public const FALLBACK_WIDTH = 640;

    /** Formats of the <source> elements, best first; JPEG is the <img>. */
    public const FORMATS = ['avif' => 'image/avif', 'webp' => 'image/webp'];

    /** The mockup when the record names neither shape nor tone. */
    public const DEFAULT_SHAPE = 'box';

    public const DEFAULT_TONE = 'stone';

    public ?string $src = null;

    /** @var array<string, string> format => srcset */
    public array $srcsets = [];

    public string $sizes = '';

    public ?int $width = null;

    public ?int $height = null;

    public string $altText = '';

    public string $mockupClass = '';

    public function __construct(
        public mixed $image = null,
        public ?string $alt = null,
        public string $ratio = '4x5',
        public ?string $place = null,
        public bool $priority = false,
        public ?string $focus = null,
        public ?string $shape = null,
        public ?string $tone = null,
        public bool $lit = false,
    ) {
        $path = is_string($image) ? $image : data_get($image, 'path');

        if (is_string($path) && $path !== '' && ! self::isPlaceholder($path)) {
            $this->picture($path);
        } else {
            $this->image = null;
            $this->mockup();
        }
    }

    /** The image's files: one per width and format. */
    private function picture(string $path): void
    {
        $place = self::PLACES[$this->place] ?? self::ANY_PLACE;
        $base = preg_replace('/\.[A-Za-z0-9]+$/', '', self::url($path));
        $srcset = fn (string $extension): string => collect($place['widths'])
            ->map(fn (int $width): string => "{$base}-{$width}.{$extension} {$width}w")
            ->implode(', ');

        foreach (array_keys(self::FORMATS) as $extension) {
            $this->srcsets[$extension] = $srcset($extension);
        }

        $this->srcsets['jpg'] = $srcset('jpg');
        $this->sizes = $place['sizes'];
        $this->width = collect($place['widths'])
            ->sortBy(fn (int $width): int => abs($width - self::FALLBACK_WIDTH))
            ->first();
        $this->src = "{$base}-{$this->width}.jpg";

        [$across, $down] = $this->proportions();
        $this->height = (int) round($this->width * $down / $across);
        $this->altText = $this->alt ?? (string) (is_string($this->image) ? '' : data_get($this->image, 'alt', ''));
    }

    /** The CSS mockup: shape, tone, and the lit candle's flame. */
    private function mockup(): void
    {
        $shape = $this->shape ?: self::DEFAULT_SHAPE;
        $tone = $this->tone ?: self::DEFAULT_TONE;

        // The "lit" shape is already the lit candle: no second mockup--lit.
        $this->mockupClass = "mockup mockup--{$shape} mockup--{$tone}".($this->lit && $shape !== 'lit' ? ' mockup--lit' : '');
        $this->altText = (string) $this->alt;
    }

    /**
     * Width and height proportions: the image's own when it has them,
     * otherwise the box ratio ("4x5").
     *
     * @return array{0: int|float, 1: int|float}
     */
    private function proportions(): array
    {
        $width = is_string($this->image) ? null : data_get($this->image, 'width');
        $height = is_string($this->image) ? null : data_get($this->image, 'height');

        if ($width > 0 && $height > 0) {
            return [$width, $height];
        }

        [$across, $down] = array_map('intval', explode('x', $this->ratio) + [1 => 0]);

        return $across > 0 && $down > 0 ? [$across, $down] : [1, 1];
    }

    /**
     * A drawn stand-in shipped with the code (public/assets/media, the demo
     * products): it has one small size for e-mails and feeds and no
     * responsive copies, so the page shows the mockup instead.
     */
    private static function isPlaceholder(string $path): bool
    {
        return Str::startsWith($path, 'assets/media/') && is_file(public_path($path));
    }

    /** A stored path's public address; an address is kept as it is. */
    private static function url(string $path): string
    {
        if (Str::startsWith($path, ['/', 'http://', 'https://'])) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    public function render(): View|Closure|string
    {
        return view('components.media');
    }
}
