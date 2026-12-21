<?php

namespace App\View\Components\Support;

use Illuminate\Contracts\Support\Htmlable;

/**
 * The control inside an <x-field>, as markup: the field finds it by its id
 * and does what design-system/src/ui.py field() does to it, whatever the
 * slot holds (x-input, x-select, x-textarea, x-input-group, x-phone-input,
 * x-date-input, x-file-input or hand-written markup):
 *
 *  - points aria-describedby at the tip, hint, error, success, suggestion
 *    and counter, keeping the ids already there (_describe);
 *  - marks it aria-invalid="true" when the field has an error;
 *  - tells whether it is required (required or data-required-if);
 *  - tells whether the label can float in it (_floatable, decision 0107)
 *    and adds the empty placeholder (" ") that drives :placeholder-shown;
 *  - puts the label right before it inside an input group.
 */
final class FieldControl implements Htmlable
{
    /**
     * Input types the label cannot sit in (ui.FLOAT_SKIP).
     *
     * @var list<string>
     */
    private const FLOAT_SKIP = ['checkbox', 'radio', 'file', 'range', 'hidden', 'color'];

    /**
     * Types that always show their format: no placeholder allowed, label always up.
     *
     * @var list<string>
     */
    private const DATE_TYPES = ['date', 'time', 'datetime-local', 'month', 'week'];

    private function __construct(private readonly string $html, private readonly string $id) {}

    public static function make(string $html, string $id): self
    {
        return new self(trim($html), $id);
    }

    /**
     * Point aria-describedby at the given ids (after the ones already
     * written) and mark the control invalid.
     *
     * @param  list<string>  $ids
     */
    public function describedBy(array $ids, bool $invalid): self
    {
        $match = $this->match();

        if ($match === null) {
            return $this;
        }

        [$tag, $offset] = $match;
        $merged = preg_match('/\saria-describedby="([^"]*)"/', $tag, $current)
            ? preg_split('/\s+/', trim($current[1]), -1, PREG_SPLIT_NO_EMPTY)
            : [];

        foreach ($ids as $id) {
            if (! in_array($id, $merged, true)) {
                $merged[] = $id;
            }
        }

        $body = self::openBody((string) preg_replace('/\saria-describedby="[^"]*"/', '', $tag));

        if ($merged !== []) {
            $body .= ' aria-describedby="'.e(implode(' ', $merged)).'"';
        }

        if ($invalid && ! str_contains($body, 'aria-invalid')) {
            $body .= ' aria-invalid="true"';
        }

        return $this->replace($offset, $tag, $body.'>');
    }

    /**
     * Required, or required under a condition (data-required-if): the label
     * gets its asterisk from the control itself.
     */
    public function isRequired(): bool
    {
        $tag = $this->match()[0] ?? '';

        return (bool) preg_match('/\s(required|data-required-if)[\s=>]/', $tag);
    }

    /**
     * A text-like control the label can sit in: input.input (not a choice,
     * file or code), textarea.textarea, select.select; not beside a text
     * addon ("TL").
     */
    public function canFloat(): bool
    {
        $match = $this->match();

        if ($match === null || str_contains($this->html, 'input-group__addon')) {
            return false;
        }

        $tag = $match[0];
        $name = $this->tagName($tag);
        $classes = preg_match('/\sclass="([^"]*)"/', $tag, $class)
            ? preg_split('/\s+/', trim($class[1]), -1, PREG_SPLIT_NO_EMPTY)
            : [];

        if ($name === 'input') {
            $type = preg_match('/\stype="([^"]*)"/', $tag, $found) ? $found[1] : 'text';

            return in_array('input', $classes, true)
                && ! in_array('code-input', $classes, true)
                && ! in_array($type, self::FLOAT_SKIP, true);
        }

        return in_array($name, $classes, true);
    }

    /**
     * The empty placeholder of a floating label: CSS reads :placeholder-shown
     * to keep the label down while the control is empty. Not on a select,
     * nor on date and time fields (they always show their format).
     */
    public function withEmptyPlaceholder(): self
    {
        $match = $this->match();

        if ($match === null) {
            return $this;
        }

        [$tag, $offset] = $match;
        $name = $this->tagName($tag);

        if (! in_array($name, ['input', 'textarea'], true)
            || str_contains($tag, 'placeholder=')
            || preg_match('/\stype="('.implode('|', self::DATE_TYPES).')"/', $tag)) {
            return $this;
        }

        return $this->replace($offset, $tag, '<'.$name.' placeholder=" "'.substr($tag, strlen($name) + 1));
    }

    /**
     * An input group (an icon, an action, the phone's country): the
     * floating label sits on the input's own column, right before it.
     */
    public function isGrouped(): bool
    {
        return str_contains($this->html, 'class="input-group');
    }

    /**
     * Put markup right before the control (the floating label in a group).
     */
    public function withBefore(Htmlable|string $markup): self
    {
        $match = $this->match();

        if ($match === null) {
            return $this;
        }

        $markup = $markup instanceof Htmlable ? $markup->toHtml() : $markup;

        return new self(substr($this->html, 0, $match[1]).$markup.substr($this->html, $match[1]), $this->id);
    }

    public function toHtml(): string
    {
        return $this->html;
    }

    /**
     * The control's start tag and its offset: the input, select or
     * textarea carrying the field's id.
     *
     * @return array{0: string, 1: int}|null
     */
    private function match(): ?array
    {
        $pattern = '/<(input|select|textarea)\b[^>]*\bid="'.preg_quote(e($this->id), '/').'"[^>]*>/';

        return preg_match($pattern, $this->html, $found, PREG_OFFSET_CAPTURE) ? [$found[0][0], $found[0][1]] : null;
    }

    private function tagName(string $tag): string
    {
        return preg_match('/^<([a-z]+)/', $tag, $name) ? $name[1] : '';
    }

    /**
     * A start tag without its closing ">" (or "/>") and trailing space.
     */
    private static function openBody(string $tag): string
    {
        return rtrim(rtrim(rtrim(substr($tag, 0, -1)), '/'));
    }

    private function replace(int $offset, string $tag, string $replacement): self
    {
        return new self(substr($this->html, 0, $offset).$replacement.substr($this->html, $offset + strlen($tag)), $this->id);
    }
}
