<?php

namespace Tests\Feature\Blueprints;

use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Countable claims of docs/30-operations/10-pages-inventory.md and
 * docs/00-vision.md that the code can be asked about.
 */
class DocClaimsBlueprintTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 4);
    }

    private function inventory(): string
    {
        return (string) file_get_contents($this->root().'/docs/30-operations/10-pages-inventory.md');
    }

    public function test_the_inventory_names_the_real_number_of_templates_in_both_languages(): void
    {
        preg_match('/\*\*(\d+) şablon\*\*/u', $this->inventory(), $match);

        $this->assertCount((int) $match[1], glob($this->root().'/design-system/templates/*.html'));
        $this->assertCount((int) $match[1], glob($this->root().'/design-system/templates/en/*.html'));
    }

    public function test_the_group_counts_in_the_table_add_up_to_the_template_count(): void
    {
        preg_match('/\*\*(\d+) şablon\*\*/u', $this->inventory(), $total);
        preg_match_all('/^\| [^|]+ \| (\d+) \|/mu', $this->inventory(), $rows);

        $this->assertSame((int) $total[1], array_sum(array_map('intval', $rows[1])));
    }

    public function test_the_inventory_names_the_real_number_of_emails(): void
    {
        preg_match('/(\d+) e-posta,/u', $this->inventory(), $match);
        $count = (int) $match[1];

        $this->assertCount($count, glob($this->root().'/design-system/emails/*.html'));
        $this->assertCount($count, glob($this->root().'/design-system/emails/en/*.html'));
        $this->assertCount($count, glob($this->root().'/design-system/emails/*.txt'));
    }

    public function test_the_generated_files_the_inventory_names_exist_or_are_routed(): void
    {
        foreach (['robots.txt', 'llms.txt', 'llms-full.txt'] as $file) {
            $this->assertFileExists($this->root().'/design-system/'.$file);
        }

        foreach (['/sitemap.xml', '/en/sitemap.xml', '/en/sitemap-products.xml'] as $path) {
            $this->assertNotNull(app('router')->getRoutes()->match(Request::create($path)), $path);
        }
    }
}
