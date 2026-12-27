<?php

namespace App\Domain\Product;

use App\Domain\Seo\SeoCache;
use App\Models\Page;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Safety data sheets (Güvenlik Bilgi Formu, GBF): PDF files on the private
 * disk, each under its name. A product's sheet is named after the code of
 * its default size in lowercase ("oda-amber"); a sheet of the Ürün Güvenliği
 * page after the word in its link (?gbf=<name>). The shop offers a sheet
 * only while its file is there. The sheets come from the maker; the panel
 * only stores them (SafetySheetsAction, decision 0175).
 */
final class SafetySheets
{
    public const DISK = 'local';

    public const DIRECTORY = 'legal/gbf';

    /** A sheet's name as a link carries it: a product code in lowercase, or a word. */
    public const NAME = '[a-z0-9]+(?:[._-][a-z0-9]+)*';

    /** The largest file the panel takes, in kilobytes. */
    public const MAX_KILOBYTES = 10240;

    public static function valid(?string $name): bool
    {
        return $name !== null && preg_match('/^'.self::NAME.'$/', $name) === 1;
    }

    public static function path(string $name): string
    {
        return self::DIRECTORY.'/'.$name.'.pdf';
    }

    public static function exists(?string $name): bool
    {
        return self::valid($name) && Storage::disk(self::DISK)->exists(self::path((string) $name));
    }

    /** Whether any sheet is there (the card of Malzemelerimiz ve Güvenlik). */
    public static function any(): bool
    {
        return collect(Storage::disk(self::DISK)->files(self::DIRECTORY))
            ->contains(fn (string $file): bool => str_ends_with($file, '.pdf'));
    }

    /** The name of a product's sheet: the code of its default size. */
    public static function nameFor(Product $product): ?string
    {
        return self::nameOf($product->defaultVariant()?->sku);
    }

    /** A product code as a sheet's name, or null when it cannot be written in a link. */
    public static function nameOf(?string $sku): ?string
    {
        $name = mb_strtolower(trim((string) $sku));

        return self::valid($name) ? $name : null;
    }

    /**
     * The sheets the Ürün Güvenliği page links to, each with the heading of
     * its row (or the text of its link), in the panel's language first.
     *
     * @return array<string, string> name => label
     */
    public static function inPage(Page $page): array
    {
        $bodies = array_filter($page->getTranslations('body'), is_string(...));
        $sheets = [];

        foreach (array_unique([app()->getLocale(), 'tr', ...array_keys($bodies)]) as $locale) {
            $body = (string) ($bodies[$locale] ?? '');

            if (! str_contains($body, 'gbf=')) {
                continue;
            }

            preg_match_all('#<tr\b(?:(?!</tr>).)*</tr>#s', $body, $rows);

            foreach ($rows[0] as $row) {
                if (preg_match('#[?&]gbf=('.self::NAME.')"#', $row, $link) === 1 && preg_match('#<t[hd]\b[^>]*>(.*?)</t[hd]>#s', $row, $cell) === 1) {
                    $sheets[$link[1]] ??= self::text($cell[1]) ?: $link[1];
                }
            }

            preg_match_all('#<a\b[^>]*href="[^"]*[?&]gbf=('.self::NAME.')"[^>]*>(.*?)</a>#s', $body, $links, PREG_SET_ORDER);

            foreach ($links as $link) {
                $sheets[$link[1]] ??= self::text($link[2]) ?: $link[1];
            }
        }

        return $sheets;
    }

    /**
     * When the sheet was stored and how large it is.
     *
     * @return array{at: CarbonImmutable, bytes: int}|null
     */
    public static function info(string $name): ?array
    {
        if (! self::exists($name)) {
            return null;
        }

        $disk = Storage::disk(self::DISK);

        return [
            'at' => CarbonImmutable::createFromTimestamp($disk->lastModified(self::path($name)), config('app.timezone')),
            'bytes' => (int) $disk->size(self::path($name)),
        ];
    }

    /** Stores an uploaded PDF as the sheet, in place of the one that was there; returns its path. */
    public static function store(string $name, UploadedFile $file): string
    {
        if (! self::valid($name)) {
            throw new InvalidArgumentException("Not a safety data sheet's name: {$name}");
        }

        $path = (string) $file->storeAs(self::DIRECTORY, $name.'.pdf', ['disk' => self::DISK]);

        SeoCache::flush();

        return $path;
    }

    public static function delete(string $name): void
    {
        if (! self::exists($name)) {
            return;
        }

        Storage::disk(self::DISK)->delete(self::path($name));
        SeoCache::flush();
    }

    /** A size whose code changed takes its sheet along, unless the new code already has one. */
    public static function rename(?string $from, ?string $to): void
    {
        $from = self::nameOf($from);
        $to = self::nameOf($to);

        if ($from === null || $to === null || $from === $to || ! self::exists($from) || self::exists($to)) {
            return;
        }

        Storage::disk(self::DISK)->move(self::path($from), self::path($to));
        SeoCache::flush();
    }

    private static function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }
}
