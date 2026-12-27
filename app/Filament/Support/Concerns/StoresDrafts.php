<?php

namespace App\Filament\Support\Concerns;

use App\Models\AdminDraft;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Autosave of a create or edit form as a draft (admin.html › Otomatik
 * Kaydetme). The page's script sends the typed state 3 seconds after the
 * typing stops, when a field is left and when the session is about to end;
 * the draft lives in admin_drafts and never touches the record. Publishing,
 * price and stock stay out of it (they are saved by a button only), and the
 * form is refilled from the draft the next time the page opens.
 *
 * @mixin EditRecord
 * @mixin CreateRecord
 */
trait StoresDrafts
{
    /** The page the draft belongs to: the path of the create or edit page. */
    public string $draftPage = '';

    /**
     * What a draft never carries: the fields that publish, price or count
     * stock (a size row holds both of the last two).
     *
     * @var list<string>
     */
    protected static array $draftExcept = [
        'status', 'published_at', 'available_at', 'availability', 'is_published', 'effective_at',
        'revised_at', 'version', 'is_featured', 'variants', 'price', 'compare_at_price', 'stock',
    ];

    /** Called by Filament after the form is filled: brings back a draft newer than the record. */
    protected function afterFill(): void
    {
        $this->draftPage = $this->draftKey();

        $draft = AdminDraft::query()
            ->where('user_id', auth()->id())
            ->where('page', $this->draftPage)
            ->first();

        if ($draft === null) {
            return;
        }

        $record = $this->getRecord();

        if ($record !== null && $record->updated_at !== null && $draft->updated_at->lt($record->updated_at)) {
            $draft->delete();

            return;
        }

        $this->form->fill([...$this->form->getRawState(), ...$draft->data]);

        Notification::make()
            ->title(__('Kaydedilmemiş Taslağınız Geri Yüklendi'))
            ->body(__(':time tarihinde yazdıklarınız forma getirildi; kaydedene kadar kayıtta bir şey değişmedi.', ['time' => $draft->updated_at->format('d.m.Y H:i')]))
            ->persistent()
            ->actions([
                Action::make('discardDraft')
                    ->label(__('Taslağı Sil'))
                    ->button()
                    ->close()
                    ->action(function (): void {
                        $this->forgetDraft();
                        $this->redirect(url($this->draftPage), navigate: true);
                    }),
            ])
            ->send();
    }

    /** The path of the create page, or of the record's edit page. */
    protected function draftKey(): string
    {
        $record = property_exists($this, 'record') ? $this->record : null;
        $url = $record instanceof Model
            ? static::getResource()::getUrl('edit', ['record' => $record])
            : static::getResource()::getUrl('create');

        return '/'.trim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    /** Livewire: the page's script calls this; it answers whether the draft was written. */
    public function saveDraft(): bool
    {
        if ($this->draftPage === '' || auth()->id() === null) {
            return false;
        }

        try {
            $state = self::withoutUploads(collect($this->form->getRawState())->except(static::$draftExcept)->all());

            AdminDraft::query()->updateOrCreate(
                ['user_id' => auth()->id(), 'page' => $this->draftPage],
                ['data' => $state],
            );
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /**
     * A file that is not saved yet lives only as long as its upload: kept in a
     * draft it would come back as a broken value that blocks the next save.
     *
     * @param  array<mixed>  $state
     * @return array<mixed>
     */
    private static function withoutUploads(array $state): array
    {
        $clean = [];

        foreach ($state as $key => $value) {
            if ($value instanceof TemporaryUploadedFile || (is_string($value) && str_starts_with($value, 'livewire-file:'))) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::withoutUploads($value) : $value;
        }

        return $clean;
    }

    protected function forgetDraft(): void
    {
        if ($this->draftPage !== '') {
            AdminDraft::query()->where('user_id', auth()->id())->where('page', $this->draftPage)->delete();
        }
    }

    /** "Kaydedildi · 14:32" under the title; the script keeps it up to date. */
    public function getSubheading(): string|Htmlable|null
    {
        return new HtmlString(view('filament.components.draft-status')->render());
    }
}
