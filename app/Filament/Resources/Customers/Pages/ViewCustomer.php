<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Widgets\CustomerOverview;
use App\Models\AdminNote;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    /** Consent channels and their columns. */
    private const CHANNELS = [
        'marketing_email' => 'E-posta',
        'marketing_sms' => 'SMS',
        'marketing_phone' => 'Telefon',
    ];

    protected function getHeaderWidgets(): array
    {
        return [CustomerOverview::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return ['default' => 1, 'sm' => 2, 'lg' => 4];
    }

    public function getTitle(): string|Htmlable
    {
        /** @var User $customer */
        $customer = $this->getRecord();

        return $customer->full_name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        /** @var User $customer */
        $customer = $this->getRecord();

        return $customer->customer_number;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('withdrawConsent')
                ->label(__('İzinleri Geri Çek'))
                ->icon(Heroicon::OutlinedBellSlash)
                ->color('gray')
                ->authorize(fn (): bool => CustomerResource::allows('withdrawConsent'))
                ->visible(fn (User $record): bool => $record->marketing_email || $record->marketing_sms || $record->marketing_phone)
                ->modalHeading(__('Ticari İleti İznini Geri Çek'))
                ->modalDescription(__('Müşteri telefonla ya da yazılı olarak istediğinde kullanılır. İzin panelden verilemez; müşteri hesabından yeniden verebilir.'))
                ->modalSubmitActionLabel(__('Geri Çek'))
                ->schema([
                    CheckboxList::make('channels')
                        ->label(__('Kanallar'))
                        ->options(fn (User $record): array => collect(self::CHANNELS)
                            ->filter(fn (string $label, string $column): bool => (bool) $record->getAttribute($column))
                            ->map(fn (string $label): string => __($label))
                            ->all())
                        ->required(),
                ])
                ->action(function (array $data, User $record): void {
                    $channels = array_values(array_intersect($data['channels'], array_keys(self::CHANNELS)));
                    $record->forceFill(array_fill_keys($channels, false))->save();

                    AdminNote::query()->create([
                        'notable_type' => $record->getMorphClass(),
                        'notable_id' => $record->getKey(),
                        'user_id' => auth()->id(),
                        'body' => __('Ticari ileti izni geri çekildi: :channels.', [
                            'channels' => collect($channels)->map(fn (string $column): string => __(self::CHANNELS[$column]))->implode(', '),
                        ]),
                    ]);

                    Notification::make()->success()->title(__('İzin geri çekildi.'))->send();
                }),
        ];
    }
}
