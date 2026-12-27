<?php

namespace App\Filament\Support;

use App\Domain\Product\SafetySheets;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * "Güvenlik Bilgi Formu": the safety data sheets of a record (a product's
 * own sheet, the sheets the Ürün Güvenliği page links to) uploaded, replaced
 * and removed as PDF files (SafetySheets, decision 0175). The sheets come
 * from the maker; a record that has no sheet to name shows no button. The
 * dialog is not part of the page's form: what is done in it starts no draft
 * (data-draft-ignore, read by the draft status script).
 */
final class SafetySheetsAction
{
    /**
     * @param  Closure(Model): array<string, string>  $sheets  the record's sheets, name => label
     * @param  string|null  $note  a sentence the dialog adds for this record
     */
    public static function make(Closure $sheets, ?string $label = null, ?string $note = null): Action
    {
        return Action::make('safetySheets')
            ->label($label ?? __('Güvenlik Bilgi Formu'))
            ->icon(Heroicon::OutlinedShieldCheck)
            ->color('gray')
            ->visible(fn (Model $record): bool => $sheets($record) !== [])
            ->modalDescription(trim(__('Formu ürünün imalatçısından ya da sertifikalı bir hazırlayıcıdan alın; yalnız PDF yüklenir. Yüklenen form mağazada hemen indirilebilir, kaldırılan formun bağlantısı kalkar.').' '.$note))
            ->modalSubmitActionLabel(__('Kaydet'))
            ->extraModalWindowAttributes(['data-draft-ignore' => 'true'])
            ->schema(fn (Model $record): array => self::fields($sheets($record)))
            ->action(function (array $data, Model $record) use ($sheets): void {
                $stored = 0;
                $removed = 0;

                foreach (array_keys($sheets($record)) as $index => $name) {
                    if (filled($data['files']["s{$index}"] ?? null)) {
                        $stored++;
                    } elseif (($data['remove']["s{$index}"] ?? false) && SafetySheets::exists((string) $name)) {
                        SafetySheets::delete((string) $name);
                        $removed++;
                    }
                }

                if ($stored + $removed === 0) {
                    return;
                }

                Notification::make()->success()->title(match (true) {
                    $removed === 0 => __('Güvenlik bilgi formu kaydedildi.'),
                    $stored === 0 => __('Güvenlik bilgi formu kaldırıldı.'),
                    default => __('Güvenlik bilgi formları güncellendi.'),
                })->send();
            });
    }

    /**
     * One group per sheet: the file, and a switch that removes the stored one.
     *
     * @param  array<string, string>  $sheets
     * @return list<Fieldset>
     */
    private static function fields(array $sheets): array
    {
        $fields = [];

        foreach (array_keys($sheets) as $index => $name) {
            $name = (string) $name;
            $info = SafetySheets::info($name);

            $fields[] = Fieldset::make($sheets[$name])
                ->columns(1)
                ->schema([
                    FileUpload::make("files.s{$index}")
                        ->label(__('PDF Dosyası'))
                        ->helperText($info === null
                            ? __('Henüz yüklenmedi.')
                            : __('Yüklü form: :date, :size. Yeni dosya eskisinin yerine geçer.', ['date' => date_text($info['at']), 'size' => Number::fileSize($info['bytes'])]))
                        ->hintAction(
                            Action::make("open-s{$index}")
                                ->label(__('Yüklü Formu Aç'))
                                ->url(route('product-safety', ['gbf' => $name]), shouldOpenInNewTab: true)
                                ->visible($info !== null),
                        )
                        ->disk(SafetySheets::DISK)
                        ->directory(SafetySheets::DIRECTORY)
                        ->visibility('private')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(SafetySheets::MAX_KILOBYTES)
                        ->preventFilePathTampering()
                        ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => SafetySheets::store($name, $file)),
                    Toggle::make("remove.s{$index}")
                        ->label(__('Yüklü Formu Kaldır'))
                        ->visible($info !== null),
                ]);
        }

        return $fields;
    }
}
