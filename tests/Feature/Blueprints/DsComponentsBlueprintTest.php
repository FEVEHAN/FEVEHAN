<?php

namespace Tests\Feature\Blueprints;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * docs/10-design-system/30-components.md lists every documented component
 * with its styleguide page, status and summary. Each row is checked
 * against the rendered styleguide page it points to, and the naming rules
 * against the stylesheet.
 */
class DsComponentsBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $api = null;

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    public static function rows(): array
    {
        $cases = [];

        foreach (explode("\n", (string) file_get_contents(dirname(__DIR__, 4).'/docs/10-design-system/30-components.md')) as $line) {
            if (preg_match('/^\| `([\w-]+)` \((.*?)\) \| \[(.*?)\]\(\.\.\/\.\.\/(design-system\/_styleguide\/[\w-]+\.html)#([\w-]+)\) \| (.*?) \| (.*) \|$/u', $line, $m)) {
                $cases[$m[1]] = [$m[1], $m[4], $m[5], $m[6], $m[7]];
            }
        }

        return $cases;
    }

    private static function api(): array
    {
        if (self::$api === null) {
            $root = dirname(__DIR__, 4).'/design-system';
            $process = new Process(['python3', '-I', '-c', 'import sys,json; sys.path.insert(0, sys.argv[1]); from component_api import API; print(json.dumps(API))', $root.'/src']);
            $process->mustRun();
            self::$api = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        }

        return self::$api;
    }

    #[DataProvider('rows')]
    public function test_the_listed_component_is_documented_on_its_styleguide_page_with_the_same_status_and_summary(string $id, string $page, string $anchor, string $status, string $summary): void
    {
        $path = dirname(base_path()).'/'.$page;
        $this->assertFileExists($path);
        $html = $this->file($path);

        $this->assertStringContainsString('id="'.$anchor.'"', $html, "{$page} has no section {$anchor}");
        $this->assertContains($status, ['Kararlı', 'Beta', 'Yeni']);
        $this->assertArrayHasKey($id, self::api(), "{$id} has no Blade API entry");

        $text = html_entity_decode(strip_tags(str_replace(['<code>', '</code>'], '`', $html)), ENT_QUOTES);
        $text = preg_replace('/\s+/u', ' ', $text);
        $plain = trim(preg_replace('/\s+/u', ' ', str_replace('`', '', $summary)));
        $this->assertStringContainsString(mb_substr($plain, 0, 40), str_replace('`', '', $text), "the page does not carry the summary of {$id}");
    }

    public function test_the_page_is_generated_from_the_styleguide_sources_and_points_to_the_api_page(): void
    {
        $doc = $this->file($this->docPath('10-design-system/30-components.md'));

        $this->assertStringContainsString('`src/sg_*.py`', $doc);
        $this->assertStringContainsString('python3 tools/build.py', $doc);
        $this->assertStringContainsString('35-component-api.md', $doc);
        $this->assertGreaterThan(0, count(glob($this->ds('src/sg_*.py'))));
        $this->assertFileExists($this->docPath('10-design-system/35-component-api.md'));
    }

    public function test_names_are_bem_like_block_element_modifier_and_state_by_aria_or_data_state(): void
    {
        $css = $this->css();

        foreach (['.product-card__title', '.button--primary'] as $selector) {
            $this->assertStringContainsString($selector, $css, $selector);
        }
        foreach (['aria-pressed', 'aria-busy', 'data-state="done"'] as $state) {
            $this->assertStringContainsString($state, $css, $state);
        }
    }
}
