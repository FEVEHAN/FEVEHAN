<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Renders the content components as a page would and compares them with
 * the design system's markup (design-system/src/ui.py and the templates).
 * Icons and buttons are drawn by their own components, so the expected
 * markup takes them from those components rather than restating them.
 */
abstract class ContentComponentTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');

        if (! View::exists('components.badge')) {
            View::addLocation(__DIR__.'/fixtures/views');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function render(string $template, array $data = []): string
    {
        return (string) $this->blade($template, $data);
    }

    protected function icon(string $name, ?string $size = null, ?string $class = null): string
    {
        $template = $class === null
            ? '<x-icon :name="$name" :size="$size" />'
            : '<x-icon :name="$name" :size="$size" :class="$class" />';

        return $this->render($template, ['name' => $name, 'size' => $size, 'class' => $class]);
    }
}
