<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\ProductType;
use App\Filament\Support\Fields;
use App\Models\Product;
use App\Models\ProductTypeOption;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

/** The product form's type box: pick, add, edit and delete types in place (decision 0157). */
class ProductTypeSelect
{
    public static function make(): Select
    {
        return Select::make('product_type_id')
            ->label(__('Ürün Türü'))
            ->options(fn (): array => ProductTypeOption::options())
            ->required(fn (Get $get): bool => blank($get('type')))
            ->markAsRequired()
            ->live()
            ->native(false)
            ->afterStateUpdated(fn (Set $set, mixed $state) => $set('type', ProductTypeOption::behaviorOf($state)))
            ->createOptionForm(self::fields())
            ->createOptionUsing(fn (array $data): int => ProductTypeOption::query()->create([
                ...$data,
                'sort' => (int) ProductTypeOption::query()->max('sort') + 1,
            ])->getKey())
            ->createOptionAction(fn (Action $action): Action => $action
                ->modalHeading(__('Ürün Türü Ekle'))
                ->after(fn (Set $set, Get $get) => $set('type', ProductTypeOption::behaviorOf($get('product_type_id')))))
            ->editOptionForm(self::fields())
            ->fillEditOptionActionFormUsing(function (Select $component): array {
                $option = ProductTypeOption::query()->findOrFail($component->getState());

                return ['name' => $option->getTranslations('name'), 'behavior' => $option->behavior->value, 'key' => $option->key];
            })
            ->updateOptionUsing(function (array $data, Select $component, Set $set): void {
                $option = ProductTypeOption::query()->findOrFail($component->getState());
                $option->update($option->key === null ? $data : ['name' => $data['name']]);
                $set('type', $option->behavior->value);
            })
            ->editOptionAction(fn (Action $action): Action => $action->modalHeading(__('Ürün Türünü Düzenle')))
            ->suffixAction(self::delete());
    }

    /** @return array<int, mixed> */
    private static function fields(): array
    {
        return [
            Fields::translatableText('name', __('Tür Adı'), 60, required: true),
            Select::make('behavior')
                ->label(__('Davranış'))
                ->options(collect(ProductType::cases())->mapWithKeys(fn (ProductType $type): array => [$type->value => __($type->labelKey())])->all())
                ->helperText(__('Yeni tür bu türün kurallarıyla çalışır: form alanları, teslim, iade ve filtre grubu. Hazır türlerde değiştirilemez.'))
                ->disabled(fn (Get $get): bool => filled($get('key')))
                ->required()
                ->native(false),
        ];
    }

    private static function delete(): Action
    {
        return Action::make('deleteProductType')
            ->label(__('Türü Sil'))
            ->icon(Heroicon::Trash)
            ->iconButton()
            ->color('danger')
            ->visible(fn (Select $component): bool => filled($component->getState()))
            ->requiresConfirmation()
            ->modalHeading(__('Ürün Türünü Sil'))
            ->action(function (Select $component, Set $set): void {
                $option = ProductTypeOption::query()->findOrFail($component->getState());
                $used = Product::withTrashed()->where('product_type_id', $option->getKey())->count();

                if ($used > 0) {
                    Notification::make()->danger()
                        ->title(__('Tür silinemedi.'))
                        ->body(__('Bu türde :count ürün var. Önce o ürünlerin türünü değiştirin.', ['count' => $used]))
                        ->send();

                    return;
                }

                $option->delete();
                $set('product_type_id', null);
                $set('type', null);

                Notification::make()->success()->title(__('Tür silindi.'))->send();
            });
    }
}
