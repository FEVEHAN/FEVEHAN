<?php

namespace App\Filament\Resources\ServicePages\Pages;

use App\Filament\Resources\ServicePages\Schemas\ServicePageForm;
use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Filament\Resources\ServicePages\ServicePageSettings;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\SavesEditsSafely;
use App\Filament\Support\StorefrontAction;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditServicePage extends EditRecord
{
    use CleansFormData, SavesEditsSafely;

    protected static string $resource = ServicePageResource::class;

    public function getTitle(): string|Htmlable
    {
        return static::getResource()::getRecordTitle($this->getRecord()) ?? parent::getTitle();
    }

    protected function getHeaderActions(): array
    {
        return [
            StorefrontAction::make(fn (Page $record): ?string => static::getResource()::storefrontUrl($record)),
            Action::make('resetTexts')
                ->label(__('İlk Metinlere Dön'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Bu sayfada yazdığınız metinler silinir ve sayfanın ilk metinleri geri gelir. Paketler, mağazalar ve duyurular gibi listeler değişmez.'))
                ->visible(fn (Page $record): bool => self::changed($record))
                ->action(function (Page $record): void {
                    abort_unless(static::getResource()::canEdit($record), 403);

                    $record->update(['title' => [], 'description' => null, 'lead' => null, 'body' => null, 'sections' => null]);
                    $this->forgetDraft();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $record]), navigate: true);
                }),
        ];
    }

    private static function changed(Page $page): bool
    {
        return array_filter([
            $page->getTranslations('title'), $page->getTranslations('description'), $page->getTranslations('lead'),
            $page->getTranslations('body'), $page->sections,
        ]) !== [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Page $page */
        $page = $this->getRecord();

        return ServicePageForm::state((clone $page)->setRawAttributes([...$page->getAttributes(), ...self::raw($data)]));
    }

    /**
     * The record's values as the columns hold them: the conflict window
     * compares with a fresh copy, which comes in as an array.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, ?string>
     */
    private static function raw(array $data): array
    {
        return array_map(
            fn (mixed $value): ?string => $value === null ? null : (is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE)),
            array_intersect_key($data, array_flip(['title', 'description', 'lead', 'body', 'sections'])),
        );
    }

    protected function prepareFormData(array $data): array
    {
        /** @var Page $page */
        $page = $this->getRecord();

        return ServicePageForm::prepare($data, $page);
    }

    /** The texts on the record; the settings, the administrator's alone, under their own keys. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $settings = CatalogRoles::has(CatalogRoles::ADMIN) ? (array) ($data['settings'] ?? []) : [];
        unset($data['settings']);
        $data['title'] ??= [];

        return DB::transaction(function () use ($record, $data, $settings): Model {
            $record->update($data);
            $saved = array_filter(array_map(ServicePageSettings::save(...), array_keys($settings), $settings));

            if ($saved !== [] && ! $record->wasChanged()) {
                $record->touch();
            }

            return $record;
        });
    }
}
