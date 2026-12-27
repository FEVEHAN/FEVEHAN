<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Support\CatalogRoles;
use App\Models\Setting;
use App\Support\Localization\Locales;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

/**
 * A page of settings (docs/40-blueprints/settings.md): a form whose top
 * level paths are App\Models\Setting keys. It is filled from the stored
 * values (or the defaults the page gives), and saving writes each key
 * (Setting::put; an empty value deletes the key, so the default returns).
 * Pages turn stored values into form state and back with toForm/toSetting.
 * Only administrators open the settings.
 *
 * @property-read Schema $form
 */
abstract class SettingsPage extends Page
{
    protected static ?string $cluster = SettingsCluster::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The setting keys the page writes (dotted keys nest in the form:
     * "automations.reviews" is the state at automations › reviews).
     *
     * @return list<string>
     */
    abstract protected function settingKeys(): array;

    abstract protected function components(): array;

    public static function canAccess(): bool
    {
        return CatalogRoles::has(CatalogRoles::ADMIN);
    }

    public function mount(): void
    {
        $state = [];

        foreach ($this->settingKeys() as $key) {
            data_set($state, $key, $this->toForm($key, Setting::get($key)));
        }

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components($this->components())
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label(__('Kaydet'))
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        DB::transaction(function () use ($state): void {
            foreach ($this->settingKeys() as $key) {
                $value = $this->toSetting($key, data_get($state, $key));

                if ($value === null || $value === []) {
                    Setting::query()->where('key', $key)->get()->each->delete();
                } else {
                    Setting::put($key, $value);
                }
            }
        });

        $this->afterSave();

        Notification::make()->success()->title(__('Ayarlar kaydedildi.'))->send();
    }

    /** A stored value as the form shows it; null when the key is not stored. */
    protected function toForm(string $key, mixed $value): mixed
    {
        return $value;
    }

    /** The form state of a key as it is stored; null or [] removes the key. */
    protected function toSetting(string $key, mixed $state): mixed
    {
        return $state;
    }

    protected function afterSave(): void {}

    /**
     * A per-language text as stored: {"tr": …, "en": …} without empty
     * languages; null when there is nothing.
     *
     * @return array<string, string>|null
     */
    public static function text(mixed $value): ?array
    {
        $clean = array_filter(
            array_map(fn (mixed $text): string => trim((string) $text), (array) $value),
            fn (string $text): bool => $text !== '',
        );

        return $clean === [] ? null : $clean;
    }

    /**
     * A stored text (one string, or one per language) as the form's
     * {"tr": …, "en": …}: one entry for every language the shop has, on or
     * off, so a language that is off keeps its text through a save.
     *
     * @return array<string, ?string>
     */
    public static function textForm(mixed $value): array
    {
        $state = array_fill_keys(Locales::known(), null);

        if (is_string($value)) {
            return [...$state, 'tr' => $value];
        }

        foreach ($state as $locale => $unused) {
            $state[$locale] = data_get($value, $locale);
        }

        return $state;
    }
}
