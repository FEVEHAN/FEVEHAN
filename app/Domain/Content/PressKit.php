<?php

namespace App\Domain\Content;

use App\Domain\Media\ImageVariants;
use App\Domain\Settings\LocalizedText;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * The press kit (pages_info.py › press): the logo and the app icon as
 * files, and the picture sets as ZIP archives built from the folders the
 * pictures uploaded in the panel, else from a folder the site serves:
 * product pictures (public/assets/media) and workshop photos. A set without
 * pictures is not offered.
 */
final class PressKit
{
    /** Picture sets: key => [folder under public/, title, mockup shape, tone, lit]. */
    public const SETS = [
        'products' => ['assets/media', 'Ürün Görselleri', 'jar', 'wax', false],
        'workshop' => ['assets/press/workshop', 'Atölye Fotoğrafları', 'jar', 'clay', true],
    ];

    /** The setting the panel saves its sets in. */
    public const SETTING = 'press_sets';

    /** File types a set may hold. */
    private const PICTURES = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

    /**
     * The sets: key => [folder, title in the page's language, mockup shape,
     * tone, lit, uploaded files].
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: list<string>}>
     */
    public static function sets(): array
    {
        $stored = Setting::get(self::SETTING);
        $sets = [];

        foreach (is_array($stored) ? $stored : [] as $set) {
            $key = is_array($set) ? (string) ($set['key'] ?? '') : '';
            $folder = is_array($set) ? trim((string) ($set['folder'] ?? ''), '/') : '';
            $title = is_array($set) ? LocalizedText::of($set['title'] ?? '') : '';

            $files = is_array($set) ? array_values(array_filter((array) ($set['files'] ?? []), 'is_string')) : [];
            $served = preg_match('#^assets/[A-Za-z0-9_/-]+$#', $folder) === 1 && ! str_contains($folder, '//');

            if ($key !== '' && $title !== '' && ($served || $files !== [])) {
                $sets[$key] = [$served ? $folder : '', $title, 'jar', 'wax', false, $files];
            }
        }

        if ($sets !== []) {
            return $sets;
        }

        return array_map(fn (array $set): array => [$set[0], __($set[1]), $set[2], $set[3], $set[4], []], self::SETS);
    }

    /**
     * The kit's cards: title, what the file is, its address, and the
     * picture drawn on the card.
     *
     * @return list<array{title: string, meta: string, href: string, shape: string, tone: string, lit: bool}>
     */
    public function items(): array
    {
        $logo = (string) (config('shop.logo.src') ?: '/assets/icons/icon.svg');
        $items = [
            ['title' => __('Logo'), 'meta' => __('SVG, açık ve koyu zemin için'), 'href' => $logo, 'shape' => 'card', 'tone' => 'ink', 'lit' => false],
            ['title' => __('Uygulama İkonu'), 'meta' => __('PNG, :size × :size px', ['size' => 512]), 'href' => '/assets/icons/icon-512.png', 'shape' => 'box', 'tone' => 'stone', 'lit' => false],
        ];

        foreach (self::sets() as $key => [$folder, $title, $shape, $tone, $lit]) {
            $count = count($this->pictures($key));

            if ($count > 0) {
                $items[] = [
                    'title' => $title,
                    'meta' => trans_choice('ZIP, :count görsel', $count, ['count' => number_text($count)]),
                    'href' => route('press.kit', ['set' => $key]),
                    'shape' => $shape,
                    'tone' => $tone,
                    'lit' => $lit,
                ];
            }
        }

        return $items;
    }

    /**
     * The pictures of a set, sorted by name.
     *
     * @return list<string> absolute paths
     */
    public function pictures(string $key): array
    {
        $set = self::sets()[$key] ?? null;

        if ($set === null) {
            return [];
        }

        if ($set[5] !== []) {
            $disk = Storage::disk(ImageVariants::DISK);
            $paths = collect($set[5])->filter(fn (string $file): bool => $disk->exists($file))->map(fn (string $file): string => $disk->path($file));
        } elseif ($set[0] !== '' && File::isDirectory($folder = public_path($set[0]))) {
            $paths = collect(File::files($folder))->map(fn (\SplFileInfo $file): string => $file->getPathname());
        } else {
            return [];
        }

        return $paths
            ->filter(fn (string $path): bool => in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::PICTURES, true))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * A set as a ZIP archive in the temporary folder; the caller sends and
     * deletes it.
     */
    public function archive(string $key): string
    {
        $pictures = $this->pictures($key);

        if ($pictures === []) {
            throw new RuntimeException("The press kit set [{$key}] has no pictures.");
        }

        $path = tempnam(sys_get_temp_dir(), 'press-kit-');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The press kit archive could not be created.');
        }

        foreach ($pictures as $picture) {
            $zip->addFile($picture, basename($picture));
        }

        $zip->close();

        return $path;
    }
}
