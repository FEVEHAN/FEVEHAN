<?php

namespace App\Domain\Content\ServicePages;

use App\Models\Page;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\App;
use Illuminate\Support\HtmlString;
use Illuminate\Translation\MessageSelector;
use InvalidArgumentException;

/**
 * A service page's words as the page prints them: the panel's text
 * (pages.sections and the record's title, description, lead) over the
 * page's own (ServicePageTexts), in the page's language, with the tokens
 * filled in. Everything returned is plain text for {{ }}; body() is the
 * extra text written in the panel, cleaned.
 *
 *     $content = ServicePage::of('refill-program', $record, ['points' => '50']);
 *     $content->heading('steps'); $content->rows('steps'); $content->shows('faq');
 */
final class ServicePage
{
    /** The fields of a row that hold a text in every language. */
    public const TEXTS = ['title', 'text', 'extra', 'note'];

    /**
     * @param  array<string, mixed>  $page  ServicePageTexts
     * @param  array<string, string|null>  $tokens
     */
    private function __construct(private array $page, private ?Page $record, private array $tokens) {}

    /** @param  array<string, string|int|null>  $tokens  what the :tokens stand for; null: not now, its lines are left out */
    public static function of(string $key, ?Page $record = null, array $tokens = []): self
    {
        return new self(
            ServicePageTexts::of($key) ?? throw new InvalidArgumentException("“{$key}” is not a service page."),
            $record ?? Page::findByKey($key),
            array_map(fn (string|int|null $value): ?string => $value === null ? null : (string) $value, $tokens),
        );
    }

    public function title(): string
    {
        return (string) ($this->own('title') ?? $this->text($this->page['title']));
    }

    public function description(): ?string
    {
        return $this->own('description') ?? $this->text($this->page['description']);
    }

    public function lead(): ?string
    {
        return $this->own('lead') ?? $this->text($this->page['lead']);
    }

    public function heading(string $section): string
    {
        return (string) $this->part($section, 'heading');
    }

    public function intro(string $section): ?string
    {
        return $this->part($section, 'intro');
    }

    public function button(string $section): string
    {
        return (string) $this->part($section, 'button');
    }

    /** Whether the section is printed: not hidden in the panel and, when it is a list, not empty. */
    public function shows(string $section): bool
    {
        return ! (bool) ($this->stored($section)['hidden'] ?? false)
            && (! isset($this->page['sections'][$section]['rows']) || $this->rows($section) !== []);
    }

    /**
     * The section's lines, each with its values in the order of the
     * section's fields. A line without a value the section names as optional
     * is left out.
     *
     * @return list<list<string>>
     */
    public function rows(string $section): array
    {
        $definition = $this->page['sections'][$section];
        $stored = $this->stored($section)['rows'] ?? null;
        $rows = is_array($stored)
            ? array_map(fn (array $row): array => array_map(fn (string $field): mixed => $row[$field] ?? null, $definition['fields']), $stored)
            : $definition['rows'];
        $printed = [];

        foreach ($rows as $row) {
            $line = [];

            foreach ($definition['fields'] as $position => $field) {
                $line[] = in_array($field, self::TEXTS, true) ? $this->text($row[$position] ?? '') : (string) ($row[$position] ?? '');
            }

            $empty = array_filter($definition['optional'] ?? [], fn (string $field): bool => $line[array_search($field, $definition['fields'], true)] === '');

            if (! in_array(null, $line, true) && $empty === []) {
                $printed[] = $line;
            }
        }

        return $printed;
    }

    /** @return list<string> the first value of each line, for a plain list */
    public function lines(string $section): array
    {
        return array_column($this->rows($section), 0);
    }

    /** The extra text written in the panel, or null. */
    public function body(): ?HtmlString
    {
        return blank(strip_tags((string) $this->record?->body)) ? null : $this->record?->body_html;
    }

    /**
     * A text with <0>links</0>: escaped, only the numbered tags are markup.
     *
     * @param  list<string>  $links  opening tags
     */
    public static function linked(?string $text, array $links): HtmlString
    {
        return tagged((string) preg_replace('/&lt;(\/?\d+)&gt;/', '<$1>', e((string) $text)), $links);
    }

    private function own(string $attribute): ?string
    {
        $value = $this->record?->getTranslations($attribute) ?? [];

        return $value === [] ? null : $this->text($value);
    }

    private function part(string $section, string $part): ?string
    {
        return $this->text($this->stored($section)[$part] ?? $this->page['sections'][$section][$part] ?? '');
    }

    /** @return array<string, mixed> */
    private function stored(string $section): array
    {
        return (array) ($this->record->sections[$section] ?? []);
    }

    /**
     * A text (the translation key, or one text per language) in the page's
     * language with its tokens; null when one of them has no value now.
     *
     * @param  string|array<string, ?string>|null  $text
     */
    private function text(string|array|null $text): ?string
    {
        $locale = App::getLocale();
        $line = is_array($text)
            ? (($text[$locale] ?? null) ?: $this->line((string) ($text[Locales::DEFAULT] ?? '')))
            : $this->line((string) $text);

        /* An English “:days day|:days days”: the number decides. */
        if ($locale !== Locales::DEFAULT && str_contains($line, '|')) {
            $number = collect($this->tokens)->first(fn (?string $value, string $token): bool => str_contains($line, ':'.$token) && ctype_digit((string) $value));
            $line = (new MessageSelector)->choose($line, (int) ($number ?? 1), $locale);
        }

        $replace = [];

        foreach ($this->tokens as $token => $value) {
            if ($value !== null) {
                $replace[':'.$token] = $value;
            } elseif (preg_match('/:'.preg_quote($token, '/').'(?![a-z_])/', $line) === 1) {
                return null;
            }
        }

        return strtr($line, $replace);
    }

    /**
     * The page's language of a Turkish text; the text itself when it has no
     * translation. A text that is only a value to fill in (":founding",
     * "+:label_price") has no words to translate and is not looked up.
     */
    private function line(string $text): string
    {
        if (preg_match('/^[^\p{L}\p{N}]*:[a-z_]+$/u', $text) === 1) {
            return $text;
        }

        $line = $text === '' ? '' : __($text);

        return is_string($line) ? $line : $text;
    }
}
