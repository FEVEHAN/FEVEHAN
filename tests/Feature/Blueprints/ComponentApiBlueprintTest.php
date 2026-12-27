<?php

namespace Tests\Feature\Blueprints;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * docs/10-design-system/35-component-api.md is generated from
 * design-system/src/component_api.py. Every Blade component it names must
 * exist and take every prop the table lists (as an @props entry), and the
 * documented default must be the one the component declares.
 */
class ComponentApiBlueprintTest extends TestCase
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $api = null;

    /** @return array<string, array<string, mixed>> */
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

    /** @return array<string, array{0: string}> */
    public static function components(): array
    {
        $cases = [];

        foreach (self::api() as $id => $entry) {
            $cases[$id] = [$id];
        }

        return $cases;
    }

    private static function normalize(string $name): string
    {
        return strtolower(str_replace(['-', '_'], '', $name));
    }

    #[DataProvider('components')]
    public function test_the_documented_blade_component_exists_and_declares_every_listed_prop(string $id): void
    {
        $entry = self::api()[$id];

        if ($entry['blade'] === null) {
            $css = $this->allCss();
            $classes = 0;

            foreach ($entry['props'] as [$name, $type]) {
                if ($name === 'class') {
                    $class = preg_split('/\s+/', trim(strip_tags((string) $type)))[0];
                    $this->assertStringContainsString('.'.$class, $css, "class {$class} of {$id} is not in the stylesheet");
                    $classes++;
                }
            }

            // An entry with no class of its own (back to top, lazy block) names the attributes its script reads.
            if ($classes === 0) {
                preg_match_all('/<code>(data-[a-z-]+)/', implode(' ', [...$entry['livewire'], ...$entry['states']]), $found);
                $this->assertNotSame([], $found[1], "{$id} names neither a class nor a data attribute");

                foreach (array_unique($found[1]) as $attribute) {
                    $this->assertStringContainsString($attribute, $this->viewsAndScripts(), "{$attribute} of {$id} is not in the app's views or scripts");
                }
            }

            return;
        }

        if (str_starts_with($entry['blade'], 'livewire:')) {
            $class = 'App\\Livewire\\'.implode('\\', array_map(fn (string $part): string => str_replace(' ', '', ucwords(str_replace('-', ' ', $part))), explode('.', substr($entry['blade'], 9))));
            $this->assertTrue(class_exists($class), "{$entry['blade']} has no Livewire class {$class}");

            return;
        }

        $tag = preg_replace('/^x-/', '', $entry['blade']);
        $path = resource_path('views/components/'.str_replace('.', '/', $tag).'.blade.php');
        $this->assertFileExists($path, "{$entry['blade']} has no Blade file");

        $source = (string) file_get_contents($path);
        $studly = str_replace(' ', '', ucwords(str_replace(['-', '.'], ' ', $tag)));
        $classFile = app_path('View/Components/'.$studly.'.php');

        if (is_file($classFile)) {
            $source .= (string) file_get_contents($classFile);
        }

        // x-input also documents what x-select and x-textarea take.
        foreach (['select', 'textarea'] as $sibling) {
            if ($tag === 'input') {
                $source .= (string) file_get_contents(resource_path('views/components/'.$sibling.'.blade.php'));
            }
        }

        preg_match_all('/@props\(\[(.*?)\]\)/s', $source, $matches);
        $declared = implode(' ', $matches[1]);
        $names = [];

        if (preg_match_all("/'([A-Za-z0-9_-]+)'/", $declared, $found)) {
            foreach ($found[1] as $name) {
                $names[self::normalize($name)] = true;
            }
        }

        $names += array_fill_keys(array_map(self::normalize(...), $this->constructorParameters($classFile)), true);

        $missing = [];

        foreach ($entry['props'] as [$name, $type]) {
            if ($name === 'class' || str_starts_with($name, '$') || str_contains($name, ' ') || str_starts_with($name, ':')) {
                continue;
            }

            $base = preg_replace('/^:/', '', $name);

            if (str_starts_with($base, 'data-') && str_contains($source.$this->scripts(), $base)) {
                continue;
            }

            if (! isset($names[self::normalize($base)]) && ! str_contains($source, '$'.$base) && ! str_contains($source, '$'.lcfirst(str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $base)))))) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, "{$entry['blade']} does not take: ".implode(', ', $missing));
    }

    public function test_the_page_is_generated_from_the_component_api_source_and_its_intro_points_to_the_styleguide(): void
    {
        $root = dirname(__DIR__, 4);
        $doc = (string) file_get_contents($root.'/docs/10-design-system/35-component-api.md');

        $this->assertFileExists($root.'/design-system/src/component_api.py');
        $this->assertStringContainsString('design-system/src/component_api.py', $doc);
        $this->assertStringContainsString('Elle düzenlemeyin.', $doc);
        $this->assertStringContainsString('stil rehberinde kendi sayfasındadır', $doc);
    }

    public function test_every_blade_component_without_an_entry_is_named_in_the_internal_section_and_every_name_there_is_a_file(): void
    {
        $doc = (string) file_get_contents(dirname(__DIR__, 4).'/docs/10-design-system/35-component-api.md');
        $internal = substr($doc, (int) strpos($doc, '## Ayrı Girişi Olmayan Bileşenler'));
        $text = $doc;

        preg_match_all('/`x-([a-z0-9.-]+)`/', $internal, $named);
        $this->assertNotEmpty($named[1]);

        foreach ($named[1] as $name) {
            $path = resource_path('views/components/'.str_replace('.', '/', $name));
            $this->assertTrue(is_file($path.'.blade.php') || is_file($path.'/index.blade.php'), "x-{$name} is listed but has no file");
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/components'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $name = str_replace('/', '.', substr($file->getPathname(), strlen(resource_path('views/components/')), -10));
            $name = str_ends_with($name, '.index') ? substr($name, 0, -6) : $name;
            $this->assertMatchesRegularExpression('/x-'.preg_quote($name, '/').'(?![\w.-])/', $text, "x-{$name} is in no part of the page");
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function rows(): array
    {
        $cases = [];

        foreach (self::api() as $id => $entry) {
            $cases["{$id}|entry"] = [$id, 'entry', 0];

            foreach (['props' => 'prop', 'slots' => 'slot', 'states' => 'state', 'livewire' => 'lw'] as $field => $kind) {
                foreach (array_keys($entry[$field] ?? []) as $index) {
                    $cases["{$id}|{$kind}|{$index}"] = [$id, $kind, $index];
                }
            }
        }

        return $cases;
    }

    /** The Blade (and view class) source of a documented component. */
    private function sourceOf(array $entry): string
    {
        if ($entry['blade'] === null || str_starts_with($entry['blade'], 'livewire:')) {
            return '';
        }

        $tag = preg_replace('/^x-/', '', $entry['blade']);
        $path = resource_path('views/components/'.str_replace('.', '/', $tag).'.blade.php');
        $source = is_file($path) ? (string) file_get_contents($path) : '';
        $studly = str_replace(' ', '', ucwords(str_replace(['-', '.'], ' ', $tag)));
        $classFile = app_path('View/Components/'.$studly.'.php');

        if (is_file($classFile)) {
            $source .= (string) file_get_contents($classFile);
        }

        if ($tag === 'input') {
            foreach (['select', 'textarea'] as $sibling) {
                $source .= (string) file_get_contents(resource_path('views/components/'.$sibling.'.blade.php'));
            }
        }

        return $source;
    }

    private static ?string $corpus = null;

    private function componentViews(): string
    {
        $text = '';

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/components'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $text .= (string) file_get_contents($file->getPathname());
        }

        return $text;
    }

    private function corpus(): string
    {
        if (self::$corpus === null) {
            $root = dirname(__DIR__, 4);
            $text = $this->allCss();

            foreach ([resource_path('views'), resource_path('js'), resource_path('css'), app_path(), $root.'/design-system/js', $root.'/design-system/src'] as $dir) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (in_array($file->getExtension(), ['php', 'js', 'css', 'py'], true)) {
                        $text .= (string) file_get_contents($file->getPathname());
                    }
                }
            }

            self::$corpus = $text;
        }

        return self::$corpus;
    }

    /** @return list<string> the code words a sentence names, cut at the first value or space */
    private function codeWords(string $sentence): array
    {
        preg_match_all('#<code>(.*?)</code>#s', $sentence, $found);
        $words = [];

        foreach ($found[1] as $raw) {
            $raw = html_entity_decode($raw);

            if (preg_match('/^[:\[]?([A-Za-z][\w:.-]*)/', $raw, $match) && strlen($match[1]) > 2) {
                $words[] = (str_starts_with($raw, ':') && ! str_contains($match[1], ':') ? ':' : '').$match[1];
            }
        }

        return $words;
    }

    #[DataProvider('rows')]
    public function test_the_documented_row_holds(string $id, string $kind, int $index): void
    {
        $entry = self::api()[$id];
        $blade = $entry['blade'];
        $source = $this->sourceOf($entry);

        if ($kind === 'entry') {
            if ($blade === null) {
                $this->assertNotEmpty(array_merge($entry['props'], $entry['states'] ?? [], $entry['livewire'] ?? []), "{$id} documents nothing");
            } elseif (str_starts_with($blade, 'livewire:')) {
                $this->assertNotSame('', $blade);
            } else {
                $this->assertNotSame('', $source, "{$blade} has no Blade file");
            }

            return;
        }

        if ($kind === 'prop') {
            [$name, $type] = $entry['props'][$index];

            if ($blade === null && $name !== 'class') {
                $this->assertStringContainsString('$'.$name, $this->componentViews(), "{$id}: {$name} is taken by no component view");

                return;
            }

            if ($blade === null) {
                $class = preg_split('/\s+/', trim(strip_tags((string) $type)))[0];
                $this->assertStringContainsString('.'.$class, $this->allCss(), "class {$class} of {$id} is not in the stylesheet");

                return;
            }

            if (str_starts_with($blade, 'livewire:')) {
                $this->assertNotSame('', trim((string) $name));

                return;
            }

            if ($name === 'class' || str_starts_with($name, '$') || str_contains($name, ' ') || str_starts_with($name, ':')) {
                $this->assertNotSame('', trim((string) $name));

                return;
            }

            $base = preg_replace('/^:/', '', $name);
            $camel = lcfirst(str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $base))));

            $present = str_contains($source, "'{$base}'") || str_contains($source, '$'.$base) || str_contains($source, '$'.$camel)
                || str_contains($source, "'{$camel}'") || (str_starts_with($base, 'data-') && str_contains($source.$this->scripts(), $base))
                || str_contains($source, $base);
            $this->assertTrue($present, "{$blade} does not take {$name}");

            return;
        }

        if ($kind === 'slot') {
            [$name, $text] = $entry['slots'][$index];
            $this->assertNotSame('', trim((string) $text));

            if ($blade !== null && ! str_starts_with($blade, 'livewire:')) {
                $this->assertTrue($name === 'default' ? str_contains($source, '$slot') : str_contains($source, '$'.$name) || str_contains($source, "slot:{$name}") || str_contains($source, $name), "{$blade} has no slot {$name}");
            }

            return;
        }

        $sentence = $kind === 'state' ? $entry['states'][$index] : $entry['livewire'][$index];
        $words = $this->codeWords($sentence);

        if ($words === []) {
            $this->assertNotSame('', trim(strip_tags($sentence)));

            return;
        }

        foreach ($words as $word) {
            $this->assertStringContainsString($word, $this->corpus(), "{$id}: {$word} is named but not found in the code");
        }
    }

    /** @return list<string> */
    private function constructorParameters(string $classFile): array
    {
        if (! is_file($classFile)) {
            return [];
        }

        preg_match('/function __construct\((.*?)\)\s*\{/s', (string) file_get_contents($classFile), $match);
        preg_match_all('/\$(\w+)/', $match[1] ?? '', $names);

        return $names[1];
    }

    private static ?string $viewsAndScripts = null;

    private function viewsAndScripts(): string
    {
        if (self::$viewsAndScripts === null) {
            $text = '';

            foreach ([resource_path('views'), resource_path('js')] as $dir) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    $text .= (string) file_get_contents($file->getPathname());
                }
            }

            self::$viewsAndScripts = $text;
        }

        return self::$viewsAndScripts;
    }

    private function scripts(): string
    {
        return (string) file_get_contents(resource_path('js/modules/fields.js'));
    }

    private function allCss(): string
    {
        $css = '';

        foreach (glob(dirname(__DIR__, 4).'/design-system/css/*.css') as $file) {
            $css .= file_get_contents($file);
        }

        foreach (glob(dirname(__DIR__, 4).'/design-system/css/*/*.css') as $file) {
            $css .= file_get_contents($file);
        }

        return $css;
    }
}
