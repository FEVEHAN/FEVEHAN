<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\MarkdownMirror;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PHP converter against the design system's mirrors: every public
 * template (design-system/templates/<page>.html and en/<page>.html)
 * converts to exactly its templates/<page>.md.
 *
 * The design system's links point at templates and its Links class guesses
 * the public address from the link text; Laravel links are real addresses.
 * So the links are replayed: fixtures/mirror-links.json holds what each link
 * (href, text) became in the design system (fixtures/mirror_links.py writes
 * it after a design system build), and a link the PHP converter asks about
 * that the design system never saw fails the test.
 */
class MarkdownMirrorConverterTest extends TestCase
{
    private static function designSystem(): string
    {
        return dirname(__DIR__, 4).'/design-system';
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/fixtures/mirror-links.json'), true, flags: JSON_THROW_ON_ERROR);

        return array_combine(array_keys($fixture), array_map(fn (string $page): array => [$page], array_keys($fixture)));
    }

    #[DataProvider('pages')]
    public function test_the_mirror_of_a_template_is_the_design_systems(string $page): void
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/fixtures/mirror-links.json'), true, flags: JSON_THROW_ON_ERROR)[$page];
        $html = (string) file_get_contents(self::designSystem()."/templates/{$page}.html");
        $expected = (string) file_get_contents(self::designSystem()."/templates/{$page}.md");

        preg_match('/<title>(.*?)<\/title>/s', $html, $title);
        preg_match('/<meta name="description" content="([^"]*)"/', $html, $description);

        $unknown = [];
        $links = function (string $href, string $text) use ($fixture, &$unknown): ?string {
            $key = $href."\n".$text;

            if (! array_key_exists($key, $fixture['links'])) {
                $unknown[] = $key;

                return null;
            }

            return $fixture['links'][$key];
        };

        $markdown = MarkdownMirror::markdown(
            $html,
            $links,
            $fixture['canonical'],
            html_entity_decode(trim($title[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            html_entity_decode($description[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        );

        if (str_starts_with($page, 'en/')) {
            $markdown = preg_replace('/\nKaynak: </', "\nSource: <", $markdown, 1);
        }

        $this->assertSame([], $unknown, 'Links the design system did not resolve: '.implode(' | ', $unknown));
        $this->assertSame($expected, $markdown);
    }

    public function test_the_fixture_covers_every_mirror(): void
    {
        $mirrors = array_map(
            fn (string $file): string => str_replace([self::designSystem().'/templates/', '.md'], '', $file),
            [...glob(self::designSystem().'/templates/*.md') ?: [], ...glob(self::designSystem().'/templates/en/*.md') ?: []],
        );

        sort($mirrors);
        $pages = array_keys(self::pages());
        sort($pages);

        $this->assertSame($mirrors, $pages);
    }
}
