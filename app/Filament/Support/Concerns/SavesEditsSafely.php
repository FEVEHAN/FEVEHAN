<?php

namespace App\Filament\Support\Concerns;

use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;

/**
 * An edit page that keeps a draft (StoresDrafts) and never overwrites what
 * somebody else saved meanwhile (admin.html › Otomatik Kaydetme): when the
 * record changed since the page opened, the save stops and a window shows
 * the two versions side by side; the user keeps theirs or loads the other.
 * A save clears the draft.
 *
 * @mixin EditRecord
 */
trait SavesEditsSafely
{
    use StoresDrafts {
        StoresDrafts::afterFill as protected fillDraft;
    }

    /** The record's updated_at when the page was filled (with microseconds). */
    public ?string $loadedAt = null;

    /** @var list<array{field: string, mine: string, theirs: string}> */
    public array $conflict = [];

    public bool $overwrite = false;

    protected function afterFill(): void
    {
        $this->loadedAt = $this->getRecord()->updated_at?->format('Y-m-d H:i:s.u');

        $this->fillDraft();
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        if (! $this->overwrite && $this->changedByAnother()) {
            $this->conflict = $this->differences();

            if ($this->conflict !== []) {
                $this->mountAction('resolveConflict');

                return;
            }
        }

        parent::save($shouldRedirect, $shouldSendSavedNotification);

        $this->overwrite = false;
        $this->conflict = [];
        $this->forgetDraft();
        $this->loadedAt = $this->getRecord()->refresh()->updated_at?->format('Y-m-d H:i:s.u');
    }

    private function changedByAnother(): bool
    {
        $fresh = $this->getRecord()->newQuery()->whereKey($this->getRecord()->getKey())->first();

        return $fresh !== null && $this->loadedAt !== null && $fresh->updated_at?->format('Y-m-d H:i:s.u') !== $this->loadedAt;
    }

    /** @return list<array{field: string, mine: string, theirs: string}> */
    private function differences(): array
    {
        /** @var Model $fresh */
        $fresh = $this->getRecord()->newQuery()->whereKey($this->getRecord()->getKey())->firstOrFail();
        $theirs = $this->mutateFormDataBeforeFill($fresh->attributesToArray());
        $mine = $this->form->getRawState();
        $fields = $this->form->getFlatFields();
        $rows = [];

        foreach ($mine as $key => $value) {
            if (! array_key_exists($key, $theirs) || in_array($key, ['variants', 'images'], true)) {
                continue;
            }

            if (json_encode($value) === json_encode($theirs[$key])) {
                continue;
            }

            $rows[] = [
                'field' => (string) ($fields[$key] ?? null)?->getLabel() ?: (string) $key,
                'mine' => $this->show($value),
                'theirs' => $this->show($theirs[$key]),
            ];
        }

        return $rows;
    }

    private function show(mixed $value): string
    {
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return mb_strimwidth(strip_tags((string) $value), 0, 300, '…');
    }

    public function resolveConflictAction(): Action
    {
        return Action::make('resolveConflict')
            ->modalHeading(__('Bu Kayıt Siz Düzenlerken Değişti'))
            ->modalDescription(__('Başka biri aynı kaydı kaydetti; üzerine yazılmadı. İki sürüm yan yana: hangisini tutacağınızı seçin.'))
            ->modalWidth(Width::FiveExtraLarge)
            ->modalContent(fn () => view('filament.components.edit-conflict', ['rows' => $this->conflict]))
            ->modalSubmitActionLabel(__('Benimkini Kaydet'))
            ->modalCancelActionLabel(__('Vazgeç'))
            ->extraModalFooterActions([
                Action::make('loadTheirs')
                    ->label(__('Diğerini Yükle'))
                    ->color('gray')
                    ->action(function (): void {
                        $this->forgetDraft();
                        $this->redirect(url($this->draftPage), navigate: true);
                    })
                    ->cancelParentActions(),
            ])
            ->action(function (): void {
                $this->overwrite = true;
                $this->save();
            });
    }
}
