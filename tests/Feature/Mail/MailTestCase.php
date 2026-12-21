<?php

namespace Tests\Feature\Mail;

use App\Mail\ShopMailable;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Localization\Locales;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\SettingsSeeder;
use Dom\Comment;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The e-mails against the design system (design-system/emails/<name>.html
 * and .txt, Turkish; en/<name>.* English): the shop at
 * https://fevehan.com, the sample catalogue and customers.
 *
 * The comparison is structural: the same elements, attributes and text in
 * the same order, whitespace between tags ignored (the design system's
 * files are indented). Signed links compare as the design system writes
 * them (?t=ornek), product images by their path.
 */
abstract class MailTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SITE = 'https://fevehan.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        Locales::reset();

        config(['app.url' => self::SITE, 'shop.url' => self::SITE]);
        URL::forceRootUrl(self::SITE);
        URL::forceScheme('https');
    }

    protected function tearDown(): void
    {
        Locales::reset();

        parent::tearDown();
    }

    /** The catalogue and the sample customers (Elif, her orders, returns, subscription, gift card). */
    protected function seedShop(): void
    {
        DB::table('cities')->insertOrIgnore([['id' => 34, 'name' => 'İstanbul']]);
        DB::table('districts')->insertOrIgnore([
            ['id' => 1421, 'city_id' => 34, 'name' => 'Kadıköy'],
            ['id' => 1663, 'city_id' => 34, 'name' => 'Beşiktaş'],
        ]);
        DB::table('places')->insertOrIgnore([
            ['id' => 40512, 'district_id' => 1421, 'name' => 'Caferağa', 'postal_code' => '34710'],
            ['id' => 40691, 'district_id' => 1663, 'name' => 'Sinanpaşa', 'postal_code' => '34353'],
        ]);

        $this->seed([SettingsSeeder::class, CatalogSeeder::class, CustomerSeeder::class]);
    }

    /** A sample product by its Turkish address (amber-ve-sedir). */
    protected function product(string $slug): Product
    {
        return Product::query()->whereSlug($slug, 'tr')->firstOrFail();
    }

    /** A size of a sample product: by size code (medium) or Turkish name (20 çubuk); the first without either. */
    protected function variant(string $slug, ?string $size = null): ProductVariant
    {
        $variants = $this->product($slug)->variants()->orderBy('sort')->orderBy('id')->get();

        $variant = $size === null
            ? $variants->first()
            : $variants->first(fn (ProductVariant $variant): bool => $variant->size_code === $size || $variant->translate('name', 'tr') === $size);

        $this->assertInstanceOf(ProductVariant::class, $variant, "{$slug} has the size {$size}.");

        return $variant;
    }

    /** The design system's file for an e-mail, or the test is skipped where the design system is not checked out. */
    protected function design(string $template, string $locale, string $extension): string
    {
        $path = dirname(base_path()).'/design-system/emails/'.($locale === 'tr' ? '' : $locale.'/').$template.'.'.$extension;

        if (! is_file($path)) {
            $this->markTestSkipped("The design system's {$template}.{$extension} is not here.");
        }

        return File::get($path);
    }

    /** The e-mail renders as the design system's sample: the HTML structure and the plain text. */
    protected function assertMatchesDesign(ShopMailable $mail, ?string $locale = null): void
    {
        $locale ??= 'tr';
        $mail->locale($locale);
        $template = $mail::template();

        $this->assertSame(
            $this->structure($this->design($template, $locale, 'html')),
            $this->structure($mail->render()),
            "{$template} ({$locale}): the HTML differs from the design system.",
        );

        $this->assertSame(
            $this->normalizeText($this->design($template, $locale, 'txt')),
            $this->normalizeText($mail->renderText()),
            "{$template} ({$locale}): the plain text differs from the design system.",
        );
    }

    /**
     * The document as one line per node: element with its attributes in
     * order, text with collapsed whitespace, comments as written.
     */
    protected function structure(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR | LIBXML_HTML_NOIMPLIED);
        $lines = [];
        $this->walk($document, 0, $lines);

        return implode("\n", $lines);
    }

    /** @param  list<string>  $lines */
    private function walk(Node $node, int $depth, array &$lines): void
    {
        foreach ($node->childNodes as $child) {
            $indent = str_repeat('  ', $depth);

            if ($child instanceof Element) {
                $attributes = [];

                foreach ($child->attributes as $attribute) {
                    $value = in_array($attribute->name, ['href', 'src'], true) ? $this->normalizeUrl($attribute->value) : $attribute->value;
                    $attributes[] = $attribute->name.'="'.$this->collapse($value).'"';
                }

                $lines[] = $indent.'<'.strtolower($child->tagName).($attributes === [] ? '' : ' '.implode(' ', $attributes)).'>';
                $this->walk($child, $depth + 1, $lines);
            } elseif ($child instanceof Text) {
                $text = $this->collapse($child->data);

                if ($text !== '') {
                    $lines[] = $indent.$this->normalizeUrls($text);
                }
            } elseif ($child instanceof Comment) {
                $lines[] = $indent.'<!--'.$this->collapse($child->data).'-->';
            }
        }
    }

    private function collapse(string $text): string
    {
        return trim((string) preg_replace('/[ \t\n\r\f]+/', ' ', $text));
    }

    /** The plain text with its links normalised and without trailing spaces. */
    protected function normalizeText(string $text): string
    {
        return rtrim(implode("\n", array_map('rtrim', explode("\n", $this->normalizeUrls($text)))))."\n";
    }

    private function normalizeUrls(string $text): string
    {
        return (string) preg_replace_callback('~(?:https://fevehan\.com|/assets/)[^\s)"<]*~u', fn (array $match): string => $this->normalizeUrl($match[0]), $text);
    }

    /**
     * A link as the design system writes it: images by their path; a
     * signed link's signature and expiry become its sample token ?t=ornek.
     */
    protected function normalizeUrl(string $url): string
    {
        if (str_starts_with($url, self::SITE.'/assets/')) {
            $url = substr($url, strlen(self::SITE));
        }

        $parts = parse_url($url);

        if (! isset($parts['query'])) {
            return $url;
        }

        parse_str($parts['query'], $query);
        $signed = isset($query['signature']);
        unset($query['signature'], $query['expires']);

        /* The design system writes the payment page's link without its signature. */
        $payment = preg_match('~^/(?:en/)?(?:odeme|checkout)/~', $parts['path'] ?? '') === 1;

        if (($signed || isset($query['t'])) && ! $payment) {
            $query['t'] = 'ornek';
        }

        ksort($query);
        $base = (string) strstr($url, '?', true);

        return $query === [] ? $base : $base.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
