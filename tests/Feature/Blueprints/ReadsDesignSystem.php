<?php

namespace Tests\Feature\Blueprints;

use Symfony\Component\Process\Process;

/**
 * What the design-system document tests read: the bundled stylesheet, the
 * token files, the generated pages, and the output of tools/check.py (run
 * once per process; each rule test asserts that no error of its kind is in it).
 */
trait ReadsDesignSystem
{
    private static ?array $checkErrors = null;

    private static array $fileCache = [];

    protected function ds(string $path = ''): string
    {
        return dirname(base_path()).'/design-system'.($path === '' ? '' : '/'.$path);
    }

    protected function docPath(string $path): string
    {
        return dirname(base_path()).'/docs/'.$path;
    }

    protected function file(string $path): string
    {
        return self::$fileCache[$path] ??= str_replace("\u{a0}", ' ', (string) file_get_contents($path));
    }

    protected function css(): string
    {
        return $this->file($this->ds('css/design-system.css'));
    }

    protected function tokens(): string
    {
        return $this->file($this->ds('css/tokens/primitives.css')).$this->file($this->ds('css/tokens/semantic.css')).$this->file($this->ds('css/tokens/themes.css'));
    }

    /** The value of a custom property in the token files (first definition). */
    protected function token(string $name): string
    {
        preg_match('/^\s*'.preg_quote($name, '/').':\s*([^;]+);/m', $this->tokens(), $match);

        return trim($match[1] ?? '');
    }

    /** All files of a folder under the design system, concatenated. */
    protected function dsFiles(string $folder, string $extension): string
    {
        $key = $folder.'|'.$extension;

        return self::$fileCache[$key] ??= collect(glob($this->ds($folder).'/*.'.$extension) ?: [])->merge(glob($this->ds($folder).'/*/*.'.$extension) ?: [])->map(fn (string $path): string => (string) file_get_contents($path))->implode("\n");
    }

    /** @return list<string> */
    protected function checkErrors(): array
    {
        if (self::$checkErrors === null) {
            $process = new Process(['python3', 'tools/check.py'], $this->ds());
            $process->setTimeout(300)->run();
            $lines = array_filter(array_map('trim', explode("\n", $process->getOutput().$process->getErrorOutput())));
            self::$checkErrors = array_values(array_filter($lines, fn (string $line): bool => ! str_starts_with($line, 'OK:')));
        }

        return self::$checkErrors;
    }

    protected function assertNoCheckError(string $pattern, string $message = ''): void
    {
        $found = array_values(array_filter($this->checkErrors(), fn (string $line): bool => (bool) preg_match($pattern, $line)));

        $this->assertSame([], array_slice($found, 0, 5), $message ?: 'tools/check.py reports '.$pattern);
    }

    protected function assertCssHas(string $needle, string $message = ''): void
    {
        $this->assertStringContainsString($needle, $this->css(), $message);
    }

    /** The design system's styles, scripts, sources and pages with the Laravel views, scripts and code: where a documented mechanism can live. */
    protected function everything(): string
    {
        return self::$fileCache['everything'] ??= $this->css()
            .$this->dsFiles('js', 'js').$this->dsFiles('src', 'py').$this->dsFiles('templates', 'html')
            .collect([resource_path('views'), resource_path('js'), app_path()])->map(function (string $dir): string {
                $text = '';

                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (in_array($file->getExtension(), ['php', 'js'], true)) {
                        $text .= (string) file_get_contents($file->getPathname());
                    }
                }

                return $text;
            })->implode("\n");
    }

    /** @param  list<string>  $needles */
    protected function assertEverythingHas(array $needles): void
    {
        foreach ($needles as $needle) {
            $this->assertStringContainsString($needle, $this->everything(), "{$needle} is named in the document but found in no style, script, page or view");
        }
    }
}
