<?php

namespace App\View\Components\Support;

use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;

/**
 * Writes a component's remaining attributes after the ones it writes itself,
 * so the markup keeps design-system/src/ui.py's order (class, the
 * component's own attributes, then the caller's: ui.py's attrs="").
 *
 * Unlike the attribute bag's own rendering, a boolean attribute stays bare
 * (data-wishlist, data-submit-once, hidden), as the design system writes
 * it, instead of data-wishlist="data-wishlist"; and nothing at all is
 * written for an empty bag, so no stray space is left before ">".
 */
final class Attributes
{
    /**
     * ' key="value" flag' for every attribute in the bag, in its order;
     * values are already escaped by the bag (bound values) or written in
     * the template (static ones).
     */
    public static function tail(ComponentAttributeBag $attributes): HtmlString
    {
        $html = '';

        foreach ($attributes->getAttributes() as $key => $value) {
            if ($value === false || $value === null) {
                continue;
            }

            if ($value === true) {
                $html .= ' '.$key;

                continue;
            }

            $html .= ' '.$key.'="'.str_replace('"', '\\"', trim((string) $value)).'"';
        }

        return new HtmlString($html);
    }

    /**
     * ' key="value" flag' for the component's own attributes, in the given
     * order: null and false are left out, true is a bare attribute, every
     * other value is escaped.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function of(array $attributes): HtmlString
    {
        $html = '';

        foreach ($attributes as $key => $value) {
            if ($value === false || $value === null) {
                continue;
            }

            $html .= $value === true ? ' '.$key : ' '.$key.'="'.e($value).'"';
        }

        return new HtmlString($html);
    }

    /**
     * 'class="own extra" rest' for a root element that writes no attributes
     * of its own besides its classes.
     *
     * @param  array<array-key, mixed>  $classes
     */
    public static function root(ComponentAttributeBag $attributes, array $classes): HtmlString
    {
        return new HtmlString('class="'.e(self::classes($attributes, $classes), false).'"'.self::tail($attributes->except('class'))->toHtml());
    }

    /**
     * The class list a component writes first: its own classes, then the
     * caller's (ui.py cls(base, extra)).
     *
     * @param  array<array-key, mixed>  $classes
     */
    public static function classes(ComponentAttributeBag $attributes, array $classes): string
    {
        return (string) $attributes->class($classes)->get('class');
    }
}
