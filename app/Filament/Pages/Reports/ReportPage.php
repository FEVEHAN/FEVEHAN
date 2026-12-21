<?php

namespace App\Filament\Pages\Reports;

use App\Domain\Reports\Period;
use App\Enums\UserRole;
use App\Filament\Clusters\ReportsCluster;
use App\Filament\Resources\Shared\Display;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Throwable;

/**
 * A report page (docs/40-blueprints/reports.md): the period field on top,
 * kept in the address so a report can be shared; the figures come from
 * App\Domain\Reports and the page only shows them. Only the administrator
 * opens reports.
 *
 * @property-read Schema $form
 */
abstract class ReportPage extends Page
{
    protected static ?string $cluster = ReportsCluster::class;

    #[Url]
    public string $preset = '30d';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin && $user->role === UserRole::Admin;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $period = $this->period();

        return __(':period; karşılaştırma: :previous.', [
            'period' => $period->label(),
            'previous' => $period->previous()->label(),
        ]);
    }

    public function mount(): void
    {
        if (! array_key_exists($this->preset, Period::PRESETS)) {
            $this->preset = '30d';
        }

        $this->form->fill([
            'preset' => $this->preset,
            'from' => $this->from,
            'until' => $this->until,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 3])
            ->components([
                Select::make('preset')
                    ->label(__('Dönem'))
                    ->options(collect(Period::PRESETS)->map(fn (string $label): string => __($label))->all())
                    ->selectablePlaceholder(false)
                    ->live(),
                DatePicker::make('from')
                    ->label(__('Başlangıç'))
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->maxDate(now())
                    ->visible(fn (Get $get): bool => $get('preset') === 'custom')
                    ->live(),
                DatePicker::make('until')
                    ->label(__('Bitiş'))
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->maxDate(now())
                    ->visible(fn (Get $get): bool => $get('preset') === 'custom')
                    ->live(),
            ]);
    }

    /** The chosen period; a broken address falls back to the last 30 days. */
    public function period(): Period
    {
        try {
            return Period::fromPreset($this->preset, $this->from, $this->until);
        } catch (Throwable) {
            return Period::fromPreset('30d');
        }
    }

    /**
     * A figure with its previous value and the change, for the cards.
     *
     * @param  array{current: int, previous: int, change: float|null}  $row
     * @return array{label: string, value: string, previous: string, change: float|null, good: bool|null}
     */
    protected function card(string $label, array $row, bool $money = true, bool $higherIsBetter = true): array
    {
        $format = fn (int $value): string => $money ? Display::money($value) : number_text($value);

        return [
            'label' => $label,
            'value' => $format($row['current']),
            'previous' => $format($row['previous']),
            'change' => $row['change'],
            'good' => $row['change'] === null || $row['change'] == 0.0 ? null : (($row['change'] > 0) === $higherIsBetter),
        ];
    }
}
