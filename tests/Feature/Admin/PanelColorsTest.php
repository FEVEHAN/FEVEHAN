<?php

namespace Tests\Feature\Admin;

use App\Providers\Filament\AdminPanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The panel's colours are the design tokens: shade 600 of each status colour
 * is the role (--color-success …), shade 50 its -subtle background; primary
 * 600 is the accent.
 */
class PanelColorsTest extends TestCase
{
    /** @return array<string, array{array<int, string>, string, string}> */
    public static function scales(): array
    {
        return [
            'primary' => [AdminPanelProvider::FOREST, '--color-accent', '--color-accent-faint'],
            'success' => [AdminPanelProvider::SUCCESS, '--color-success', '--color-success-subtle'],
            'danger' => [AdminPanelProvider::DANGER, '--color-danger', '--color-danger-subtle'],
            'warning' => [AdminPanelProvider::WARNING, '--color-warning', '--color-warning-subtle'],
            'info' => [AdminPanelProvider::INFO, '--color-info', '--color-info-subtle'],
        ];
    }

    /**
     * @param  array<int, string>  $scale
     */
    #[DataProvider('scales')]
    public function test_the_scale_is_anchored_on_the_design_tokens(array $scale, string $strong, string $subtle): void
    {
        $tokens = $this->tokens();

        $this->assertSame($this->oklch($this->resolve($strong, $tokens)), $this->round($scale[600]), $strong);
        $this->assertSame($this->oklch($this->resolve($subtle, $tokens)), $this->round($scale[50]), $subtle);
    }

    /** @return array<string, string> */
    private function tokens(): array
    {
        $tokens = [];

        foreach (['primitives', 'themes', 'semantic'] as $file) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', File::get(resource_path("css/storefront/tokens/{$file}.css")));
            preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $css, $matches, PREG_SET_ORDER);

            foreach ($matches as [, $name, $value]) {
                $tokens[$name] ??= trim($value);
            }
        }

        return $tokens;
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private function resolve(string $name, array $tokens): string
    {
        $value = $tokens[$name];

        return preg_match('/^var\((--[a-z0-9-]+)\)$/', $value, $match) === 1 ? $this->resolve($match[1], $tokens) : $value;
    }

    private function oklch(string $hex): string
    {
        return $this->round(Color::convertToOklch($hex));
    }

    private function round(string $oklch): string
    {
        sscanf($oklch, 'oklch(%f %f %f)', $lightness, $chroma, $hue);

        return sprintf('oklch(%.3f %.3f %.3f)', $lightness, $chroma, $hue);
    }
}
