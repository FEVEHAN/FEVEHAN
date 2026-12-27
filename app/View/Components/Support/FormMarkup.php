<?php

namespace App\View\Components\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ComponentAttributeBag;

/**
 * What the form components share: a field name as Laravel reads it
 * (validation key, old input), the id made from it, and which attributes
 * belong to the control when the component's root is a wrapper
 * (docs/10-design-system/35-component-api.md › Checkbox ve Radio: wire:model*,
 * x-model and wire:change go to the control; class and data-* to the root).
 */
final class FormMarkup
{
    /**
     * Attributes that always belong to the control, never to a wrapper. The
     * data-* among them are the hooks enhance.js reads from the control
     * itself (design-system/src/sg_pages.py › JS hooks): the conditional
     * requirement, the check digit, the control's own empty message, and the
     * amounts a choice carries (shipping fee, instalment total, bundle price,
     * points value).
     *
     * @var list<string>
     */
    private const CONTROL_ATTRIBUTES = [
        'id', 'required', 'disabled', 'form', 'autofocus', 'autocomplete', 'formaction', 'formnovalidate', 'readonly',
        'tabindex', 'accept', 'pattern', 'min', 'max', 'step', 'maxlength', 'minlength', 'inputmode', 'spellcheck',
        'autocapitalize', 'enterkeyhint', 'placeholder', 'list', 'multiple', 'capture', 'size',
        'data-required-if', 'data-validate', 'data-error', 'data-fee', 'data-total', 'data-price', 'data-points-value',
    ];

    /**
     * Attribute prefixes that always belong to the control.
     *
     * @var list<string>
     */
    private const CONTROL_PREFIXES = ['wire:model', 'x-model', 'wire:change', 'aria-', 'x-on:', '@'];

    /**
     * The validation and old-input key of a field name:
     * "email" → "email", "shipping[city_id]" → "shipping.city_id",
     * "photos[]" → "photos", "reviews[amber-ve-sedir][photos][]" → "reviews.amber-ve-sedir.photos".
     */
    public static function key(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $key = preg_replace('/\[([^\]]*)\]/', '.$1', $name);

        return rtrim((string) $key, '.');
    }

    /**
     * The control's id when none is given: the name itself when it is a plain
     * name ("email", "first_name"), brackets turned into hyphens otherwise
     * ("shipping[city_id]" → "shipping-city_id", "photos[]" → "photos").
     * Deterministic: a field and the control in its slot make the same id.
     */
    public static function id(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $id = str_replace(['[', ']'], ['-', ''], $name);

        return trim((string) preg_replace('/-+/', '-', $id), '-');
    }

    /**
     * The first validation message of a field (arrays also look at name.*).
     */
    public static function error(?string $name, mixed $errors = null): ?string
    {
        $key = self::key($name);

        if ($key === null || ! ($errors instanceof ViewErrorBag || $errors instanceof MessageBag)) {
            return null;
        }

        $message = $errors->first($key);

        if ($message === '' && str_ends_with((string) $name, '[]')) {
            $message = $errors->first($key.'.*');
        }

        return $message === '' ? null : $message;
    }

    /**
     * The value the customer sent with the failed request (a scalar only).
     */
    public static function old(?string $name, mixed $default = null): mixed
    {
        $key = self::key($name);

        if ($key === null) {
            return $default;
        }

        $value = old($key, $default);

        return is_array($value) ? $default : $value;
    }

    /** Whether the page comes back with the form this field belongs to; the field itself may have been empty. */
    public static function sent(string $name): bool
    {
        return Arr::has((array) old(), (string) self::key($name));
    }

    /**
     * Whether a checkbox or radio is checked: after a failed request the
     * value the customer sent wins (a list for name[] checkboxes; a box
     * without a value sends "on"), otherwise the component's own state.
     * The browser sends nothing for an empty box: sentWith names a field of
     * the same form that is always sent, so an unticked box stays unticked.
     */
    public static function isChecked(?string $name, mixed $value, bool $default = false, ?string $sentWith = null): bool
    {
        $key = self::key($name);
        $sent = $key === null ? null : old($key);

        if ($sent === null) {
            return $default && ($sentWith === null || ! self::sent($sentWith));
        }

        $value = $value === null ? 'on' : (string) $value;

        return is_array($sent)
            ? in_array($value, array_map(strval(...), array_filter($sent, is_scalar(...))), true)
            : is_scalar($sent) && (string) $sent === $value;
    }

    /**
     * The id of a choice's tip, made from its name and value the way
     * design-system/src/ui.py choice() makes it: "billing_type corporate"
     * → "billing-type-corporate-tip".
     */
    public static function tipId(string $name, mixed $value = null): string
    {
        $base = (string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name.' '.($value ?? '')));

        return trim($base, '-').'-tip';
    }

    /**
     * The country field of a phone number: "phone" → "phone_country",
     * "shipping[phone]" → "shipping[phone_country]".
     */
    public static function countryName(string $name): string
    {
        return str_ends_with($name, ']') ? substr($name, 0, -1).'_country]' : $name.'_country';
    }

    /**
     * Split the attributes of a component whose root is not the control:
     * [root, control]. The root keeps class, data-* and everything that
     * describes the element itself (wire:key, wire:ignore, x-data …); the
     * control takes Livewire and Alpine bindings and the form attributes.
     *
     * @return array{0: ComponentAttributeBag, 1: ComponentAttributeBag}
     */
    public static function split(ComponentAttributeBag $attributes): array
    {
        return [
            $attributes->filter(fn (mixed $value, string $key): bool => ! self::belongsToControl($key)),
            $attributes->filter(fn (mixed $value, string $key): bool => self::belongsToControl($key)),
        ];
    }

    private static function belongsToControl(string $key): bool
    {
        if (in_array($key, self::CONTROL_ATTRIBUTES, true)) {
            return true;
        }

        foreach (self::CONTROL_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
