<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;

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
     * survive through DesignSystemRichContent).
     */
    public static function body(string $name): RichEditor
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

    /** An icon of the storefront's sprite, by name. */
    public static function icon(string $name = 'icon', ?string $label = null): Select
    {
        return Select::make($name)
            ->label($label ?? __('İkon'))
            ->options(fn (): array => Options::icons())
            ->searchable();
    }

    /** Questions and answers ("Sık Sorulan Sorular") at a path: [{question, answer}]. */
    public static function faq(string $path, bool $richAnswer = true): Repeater
    {
        return Repeater::make($path)
            ->label(__('Sık Sorulan Sorular'))
            ->schema([
                TextInput::make('question')->label(__('Soru'))->required()->maxLength(200),
                $richAnswer
                    ? self::richText('answer', __('Yanıt'))->required()
                    : Textarea::make('answer')->label(__('Yanıt'))->required()->rows(3)->maxLength(2000),
            ])
            ->itemLabel(fn (array $state): ?string => filled($state['question'] ?? null) ? Str::limit((string) $state['question'], 80) : null)
            ->collapsible()
            ->reorderable()
            ->defaultItems(0)
            ->addActionLabel(__('Soru Ekle'));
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

    /**
     * Questions and answers without empty rows, answers cleaned.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function cleanFaq(mixed $rows, bool $richAnswer = true): array
    {
        $clean = [];

        foreach ((array) $rows as $row) {
            $question = trim((string) data_get($row, 'question', ''));
            $answer = data_get($row, 'answer');
            $answer = $richAnswer ? (RichText::clean($answer) ?? '') : trim((string) $answer);

            if ($question !== '' && $answer !== '') {
                $clean[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $clean;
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
