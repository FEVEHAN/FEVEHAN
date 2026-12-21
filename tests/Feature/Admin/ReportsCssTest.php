<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * resources/css/filament/admin/reports.css holds resolved copies of the
 * design tokens: the panel does not load the storefront's :root.
 */
class ReportsCssTest extends TestCase
{
    public function test_every_variable_the_charts_use_has_the_token_value(): void
    {
        $tokens = [...$this->variables(resource_path('css/storefront/tokens/primitives.css')), ...$this->variables(resource_path('css/storefront/tokens/semantic.css')), ...$this->variables(resource_path('css/storefront/tokens/themes.css'))];
        $panel = $this->variables(resource_path('css/filament/admin/reports.css'));

        preg_match_all('/var\((--[a-z0-9-]+)/', File::get(resource_path('css/reports.css')).File::get(resource_path('css/filament/admin/reports.css')), $used);

        foreach (array_unique($used[1]) as $name) {
            $this->assertArrayHasKey($name, $panel);
            $this->assertSame($this->resolve($tokens[$name], $tokens), $panel[$name], $name);
        }
    }

    /** @return array<string, string> the first (default) value of each variable */
    private function variables(string $file): array
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', File::get($file));
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $css, $matches, PREG_SET_ORDER);
        $variables = [];

        foreach ($matches as [, $name, $value]) {
            $variables[$name] ??= trim((string) preg_replace('/\s+/', ' ', $value));
        }

        return $variables;
    }

    /** @param  array<string, string>  $tokens */
    private function resolve(string $value, array $tokens): string
    {
        while (str_contains($value, 'var(')) {
            $value = (string) preg_replace_callback('/var\((--[a-z0-9-]+)\)/', fn (array $match): string => $tokens[$match[1]], $value);
        }

        return $value;
    }
}
