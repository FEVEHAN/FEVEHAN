<?php

namespace App\Filament\Support;

use App\Domain\Content\EditorText;
use Closure;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Content blocks the catalog and content forms share: short rich text
 * (paragraphs, lists, links: RichEditor), questions and answers, and the
 * tidying of both before they are saved.
 */
final class ContentFields
{
    /** A short rich text: paragraphs, emphasis, lists and links, in the design system's markup (classes and anchors survive). */
    public static function richText(string $name, string $label): RichEditor
    {
        return RichEditor::make($name)
            ->label($label)
            ->plugins([DesignSystemRichContent::make()])
            ->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'orderedList', 'h3', 'undo', 'redo'])
            ->preventFileAttachmentPathTampering();
    }

    /**
     * A page or article body: headings, emphasis, lists, quotes, tables and
     * links, in the design system's markup (classes, anchors and table roles
     * survive through DesignSystemRichContent). A stored text holding markup
     * the rich editor would drop (icons, buttons, switches, callouts) opens
     * as HTML instead, so saving never loses it.
     */
    public static function body(string $name, bool|Closure $required = false): Group
    {
        return Group::make(fn (?Model $record): array => [
            self::needsSource($record, $name)
                ? CodeEditor::make($name)
                    ->hiddenLabel()
                    ->language(Language::Html)
                    ->wrap()
                    ->helperText(__('Bu metinde ikon, düğme ya da anahtar gibi düzenleyicinin tutamadığı öğeler var; kaybolmamaları için HTML olarak düzenlenir.'))
                    ->required($required)
                : self::editor($name)->required($required),
        ]);
    }

    /** The rich editor of a body, for a field that has no stored markup to protect. */
    public static function editor(string $name): RichEditor
    {
        return RichEditor::make($name)
            ->hiddenLabel()
            ->plugins([DesignSystemRichContent::make()])
            ->toolbarButtons([
                ['h2', 'h3'],
                ['bold', 'italic', 'underline', 'strike', 'link'],
                ['bulletList', 'orderedList', 'blockquote', 'horizontalRule'],
                ['table'],
                ['undo', 'redo'],
            ])
            ->extraInputAttributes(['style' => 'min-height: 24rem;'])
            ->preventFileAttachmentPathTampering();
    }

    /** Whether the stored text of a "body.tr" field holds elements TipTap has no node for. */
    public static function needsSource(?Model $record, string $name): bool
    {
        if ($record === null || ! method_exists($record, 'translate') || ! str_contains($name, '.')) {
            return false;
        }

        [$attribute, $locale] = explode('.', $name, 2);
        $html = $record->getAttributes()[$attribute] ?? null;
        $html = $html === null ? null : data_get(json_decode((string) $html, true), $locale);

        return is_string($html) && preg_match('/<(svg|button|input|label|select|aside|details|figure|picture|video|iframe)\b|<caption[^>]*\sid=/i', $html) === 1;
    }

    /** An icon of the storefront's sprite, by name. */
    public static function icon(string $name = 'icon', ?string $label = null): Select
    {
        return Select::make($name)
            ->label($label ?? __('İkon'))
            ->options(fn (): array => Options::icons())
            ->searchable();
    }

    /**
     * A whole text in one editor whose second-level headings are its sections
     * (a category's guide). The store keeps the sections apart
     * (App\Domain\Content\EditorText).
     */
    public static function sections(string $path, string $label): RichEditor
    {
        return self::editor($path)
            ->hiddenLabel(false)
            ->label($label)
            ->helperText(__('Her “Başlık 2” yeni bir bölüm başlatır ve içindekilerde görünür; ilk başlıktan önceki metin giriştir.'));
    }

    /**
     * Questions and answers ("Sık Sorulan Sorular") in one editor: each
     * second-level heading is a question, the text under it its answer.
     */
    public static function faq(string $path, bool $richAnswer = true): RichEditor
    {
        return RichEditor::make($path)
            ->label(__('Sık Sorulan Sorular'))
            ->plugins([DesignSystemRichContent::make()])
            ->toolbarButtons($richAnswer
                ? ['h2', 'bold', 'italic', 'link', 'bulletList', 'orderedList', 'h3', 'undo', 'redo']
                : ['h2', 'undo', 'redo'])
            ->helperText(__('Her soruyu “Başlık 2” yapın; altına yanıtını yazın.'))
            ->preventFileAttachmentPathTampering();
    }

    /** Short lines in one editor: a bullet list, or a text of paragraphs. Only the words are kept. */
    public static function lines(string $path, string $label, bool $bullets = true): RichEditor
    {
        return RichEditor::make($path)
            ->label($label)
            ->toolbarButtons($bullets ? ['bulletList', 'undo', 'redo'] : ['undo', 'redo'])
            ->helperText($bullets ? __('Her madde ayrı bir satırdır.') : null)
            ->preventFileAttachmentPathTampering();
    }

    /** Rows of icon, title and text ("Kısaca", rooms, home use). */
    public static function iconRows(string $path, string $label, int $max = 12): Repeater
    {
        return Repeater::make($path)
            ->label($label)
            ->schema([
                self::icon(),
                TextInput::make('title')->label(__('Başlık'))->required()->maxLength(80),
                Textarea::make('text')->label(__('Metin'))->required()->rows(2)->maxLength(400),
            ])
            ->table([
                TableColumn::make(__('İkon'))->width('8rem'),
                TableColumn::make(__('Başlık'))->markAsRequired(),
                TableColumn::make(__('Metin'))->markAsRequired(),
            ])
            ->compact()
            ->reorderable()
            ->maxItems($max)
            ->defaultItems(0)
            ->addActionLabel(__('Satır Ekle'));
    }

    /** Stored questions and answers as the one text the editor opens. */
    public static function faqText(mixed $rows): string
    {
        return EditorText::join(null, array_map(
            fn (mixed $row): array => ['title' => data_get($row, 'question'), 'html' => data_get($row, 'answer')],
            is_array($rows) ? array_values($rows) : [],
        ));
    }

    /**
     * The questions and answers of the editor's text, answers cleaned. A
     * text without a question, a question without an answer and one that is
     * too long are told to the editor instead of being left out.
     *
     * @return list<array{question: string, answer: string}>
     *
     * @throws ValidationException
     */
    public static function cleanFaq(mixed $text, string $path, bool $richAnswer = true): array
    {
        $parts = EditorText::split(is_string($text) ? $text : null);
        $fail = fn (string $message): ValidationException => ValidationException::withMessages(["data.{$path}" => $message]);

        if (RichText::clean($parts['intro']) !== null) {
            throw $fail(__('İlk sorudan önce metin var. Soruyu “Başlık 2” yapın, yanıtını altına yazın.'));
        }

        return array_map(function (array $section) use ($richAnswer, $fail): array {
            $answer = $richAnswer ? (RichText::clean($section['html']) ?? '') : implode("\n\n", EditorText::lines($section['html']));

            if ($answer === '') {
                throw $fail(__('“:question” sorusunun yanıtı yok.', ['question' => $section['title']]));
            }

            if (mb_strlen($section['title']) > 200) {
                throw $fail(__('Soru en çok 200 karakter olabilir: “:question”', ['question' => Str::limit($section['title'], 60)]));
            }

            return ['question' => $section['title'], 'answer' => $answer];
        }, $parts['sections']);
    }

    /**
     * The lines of the editor's text; too many or too long ones are told
     * to the editor.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public static function cleanLines(mixed $text, string $path, int $length, ?int $max = null): array
    {
        $lines = EditorText::lines(is_string($text) ? $text : null);

        if ($max !== null && count($lines) > $max) {
            throw ValidationException::withMessages(["data.{$path}" => __('En çok :count madde yazılabilir.', ['count' => $max])]);
        }

        foreach ($lines as $line) {
            if (mb_strlen($line) > $length) {
                throw ValidationException::withMessages(["data.{$path}" => __('Bir madde en çok :count karakter olabilir: “:line”', ['count' => $length, 'line' => Str::limit($line, 60)])]);
            }
        }

        return $lines;
    }

    /**
     * Icon rows without empty ones.
     *
     * @return list<array{icon: string, title: string, text: string}>
     */
    public static function cleanIconRows(mixed $rows): array
    {
        $clean = [];

        foreach ((array) $rows as $row) {
            $title = trim((string) data_get($row, 'title', ''));
            $text = trim((string) data_get($row, 'text', ''));

            if ($title !== '' || $text !== '') {
                $clean[] = ['icon' => trim((string) data_get($row, 'icon', '')), 'title' => $title, 'text' => $text];
            }
        }

        return $clean;
    }

    /**
     * Drops empty values of a per-language map; a language left with
     * nothing goes, and nothing at all is null.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public static function prune(?array $values): ?array
    {
        $clean = [];

        foreach ((array) $values as $locale => $value) {
            if (is_array($value)) {
                $value = array_filter($value, fn (mixed $part): bool => ! self::blank($part));
            }

            if (! self::blank($value)) {
                $clean[$locale] = $value;
            }
        }

        return $clean === [] ? null : $clean;
    }

    /** Nothing written: empty text, or arrays holding only that. */
    public static function blank(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $part) {
                if (! self::blank($part)) {
                    return false;
                }
            }

            return true;
        }

        return blank($value);
    }
}
