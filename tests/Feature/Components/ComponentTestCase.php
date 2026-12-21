<?php

namespace Tests\Feature\Components;

use Illuminate\View\ViewException;
use Tests\TestCase;

/**
 * Renders the form, choice, feedback and overlay components as a page would
 * and compares them with the design system's markup (design-system/src/ui.py,
 * the templates and the styleguide), written here as the design system
 * writes it: icons as <use href="/assets/icons.svg#name"/>.
 */
abstract class ComponentTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    /** English. */
    protected function useEnglish(): void
    {
        app()->setLocale('en');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function render(string $template, array $data = []): string
    {
        return (string) $this->blade($template, $data);
    }

    /**
     * The design system's markup as Blade writes it: the sprite through
     * asset(), <use> with its end tag.
     */
    protected function ds(string $html): string
    {
        return (string) preg_replace(
            '#<use href="/assets/icons\.svg\#([a-z0-9-]+)"/>#',
            '<use href="'.asset('assets/icons.svg').'#$1"></use>',
            $html,
        );
    }

    /**
     * The template stops with the given exception (under the views' own
     * ViewException wrappers).
     *
     * @param  class-string<\Throwable>  $class
     */
    protected function assertRenderFails(string $template, string $class, string $message): void
    {
        try {
            $this->render($template);
        } catch (\Throwable $exception) {
            while ($exception instanceof ViewException && $exception->getPrevious() !== null) {
                $exception = $exception->getPrevious();
            }

            $this->assertInstanceOf($class, $exception);
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail("The template should have thrown {$class}.");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertRendersAs(string $expected, string $template, array $data = []): void
    {
        $this->assertSame($this->ds($expected), $this->render($template, $data));
    }
}
