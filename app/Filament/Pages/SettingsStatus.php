<?php

namespace App\Filament\Pages;

use App\Domain\Status\Health;
use App\Domain\Status\IncidentState;
use App\Domain\Status\StatusBoard;
use App\Filament\Support\Fields;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/**
 * Ayarlar › Sistem Durumu (docs/40-blueprints/settings.md): the setting
 * "status" the status page reads (App\Domain\Status\StatusBoard): each
 * service's state, its problem days of the last 30 and uptime, the notice
 * at the top, incidents with their updates, planned maintenance. Times
 * are local, "Y-m-d H:i".
 */
class SettingsStatus extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'status';

    public static function getNavigationLabel(): string
    {
        return __('Sistem Durumu');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Sistem Durumu');
    }

    protected function settingKeys(): array
    {
        return ['status'];
    }

    protected function components(): array
    {
        $services = [];

        foreach (StatusBoard::SERVICES as $key => [$name, $description]) {
            $services[] = Section::make(__($name))
                ->description(__($description))
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible()
                ->schema([
                    Select::make("status.services.{$key}.state")
                        ->label(__('Durum'))
                        ->options(self::states())
                        ->placeholder(__('Canlı denetime göre')),
                    TextInput::make("status.services.{$key}.uptime")
                        ->label(__('Son 30 Günde Çalışma (%)'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->placeholder(__('Sorunsuz günlerden hesaplanır'))
                        ->helperText(__('Yazarsanız siz silene kadar bu oran görünür.')),
                    Repeater::make("status.services.{$key}.problems")
                        ->label(__('Sorunlu Günler'))
                        ->schema([
                            DatePicker::make('day')
                                ->label(__('Gün'))
                                ->native(false)
                                ->displayFormat('d.m.Y')
                                ->minDate(fn (): string => now()->subDays(StatusBoard::DAYS - 1)->toDateString())
                                ->maxDate(fn (): string => now()->toDateString())
                                ->required()
                                ->distinct(),
                            Select::make('level')
                                ->label(__('Etki'))
                                ->options(['minor' => __('Kısmi'), 'major' => __('Büyük')])
                                ->default('minor')
                                ->required(),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel(__('Gün Ekle'))
                        ->columnSpanFull(),
                ]);
        }

        return [
            Group::make()->columnSpanFull()->schema([
                Group::make()->key('services-tab')->schema([
                    Section::make(__('Uyarı'))
                        ->description(__('Aşağıda bir servis “Gecikmeli” ya da “Kesinti” seçiliyken sayfanın başında gösterilir. Boş bırakılırsa başlık kendiliğinden yazılır; servislerin hepsi düzelince bu metin silinir.'))
                        ->schema([
                            Fields::translatableText('status.notice.title', __('Başlık'), 120),
                            Fields::translatableTextarea('status.notice.text', __('Metin'), 600, 2),
                        ]),
                    ...$services,
                ]),
                Section::make(__('Olaylar'))->columnSpanFull()->key('incidents-tab')->schema([
                    Repeater::make('status.incidents')
                        ->hiddenLabel()
                        ->schema([
                            Hidden::make('id'),
                            Fields::translatableText('title', __('Başlık'), 120, required: true)->columnSpanFull(),
                            Fields::translatableTextarea('text', __('Açıklama'), 600, 2)->columnSpanFull(),
                            Select::make('state')
                                ->label(__('Durum'))
                                ->options(collect(IncidentState::cases())->mapWithKeys(fn (IncidentState $state): array => [$state->value => $state->label()])->all())
                                ->live()
                                ->required(),
                            DateTimePicker::make('started_at')->label(__('Başlangıç'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->maxDate(fn (): CarbonImmutable => CarbonImmutable::now())->validationMessages(['before_or_equal' => __('Gelecekteki bir zaman seçilemez.')])->required(),
                            DateTimePicker::make('resolved_at')->label(__('Çözüm'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->afterOrEqual('started_at')->maxDate(fn (): CarbonImmutable => CarbonImmutable::now())->validationMessages(['before_or_equal' => __('Gelecekteki bir zaman seçilemez.'), 'after_or_equal' => __('Çözüm, başlangıçtan önce olamaz.')])
                                ->visible(fn (Get $get): bool => self::isResolved($get('state')))
                                ->required(),
                            Repeater::make('updates')
                                ->label(__('Güncellemeler'))
                                ->schema([
                                    DateTimePicker::make('at')->label(__('Zaman'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->maxDate(fn (): CarbonImmutable => CarbonImmutable::now())->validationMessages(['before_or_equal' => __('Gelecekteki bir zaman seçilemez.')])->required(),
                                    Fields::translatableText('text', __('Metin'), 300, required: true),
                                ])
                                ->defaultItems(0)
                                ->addActionLabel(__('Güncelleme Ekle'))
                                ->columnSpanFull(),
                        ])
                        ->columns(3)
                        ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                        ->collapsible()
                        ->defaultItems(0)
                        ->addActionLabel(__('Olay Ekle')),
                ]),
                Section::make(__('Planlı Bakım'))->columnSpanFull()->key('maintenance-tab')->schema([
                    Repeater::make('status.maintenance')
                        ->hiddenLabel()
                        ->schema([
                            Hidden::make('id'),
                            Fields::translatableText('title', __('Başlık'), 120, required: true)->columnSpanFull(),
                            Fields::translatableTextarea('text', __('Açıklama'), 600, 2)->columnSpanFull(),
                            DateTimePicker::make('starts_at')->label(__('Başlangıç'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->required(),
                            DateTimePicker::make('ends_at')->label(__('Bitiş'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->after('starts_at')->validationMessages(['after' => __('Bitiş, başlangıçtan sonra olmalı.')])->required(),
                        ])
                        ->columns(2)
                        ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                        ->collapsible()
                        ->defaultItems(0)
                        ->addActionLabel(__('Bakım Ekle')),
                ]),
            ]),
        ];
    }

    /** @return array<string, string> */
    private static function states(): array
    {
        return collect(Health::cases())->mapWithKeys(fn (Health $state): array => [$state->value => $state->label()])->all();
    }

    private static function isResolved(mixed $state): bool
    {
        return ($state instanceof IncidentState ? $state : IncidentState::tryFrom((string) $state)) === IncidentState::Resolved;
    }

    /** The form again from what was saved: new incidents keep the id they were given, today's problem is in the list. */
    protected function afterSave(): void
    {
        $this->mount();
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $value = (array) $value;
        $today = CarbonImmutable::today();
        $services = [];

        foreach (array_keys(StatusBoard::SERVICES) as $service) {
            $days = StatusBoard::history((array) data_get($value, "services.{$service}", []), $value['saved_on'] ?? null);
            $problems = [];

            foreach ($days as $index => $day) {
                if (in_array($day, ['minor', 'major'], true)) {
                    $problems[] = ['day' => $today->subDays(count($days) - 1 - $index)->toDateString(), 'level' => $day];
                }
            }

            $services[$service] = [
                'state' => data_get($value, "services.{$service}.state"),
                'uptime' => data_get($value, "services.{$service}.uptime"),
                'problems' => $problems,
            ];
        }

        return [
            'services' => $services,
            'notice' => ['title' => self::textForm(data_get($value, 'notice.title')), 'text' => self::textForm(data_get($value, 'notice.text'))],
            'incidents' => array_map(fn (array $incident): array => [
                ...$incident,
                'title' => self::textForm($incident['title'] ?? null),
                'text' => self::textForm($incident['text'] ?? null),
                'updates' => array_map(fn (array $update): array => [
                    'at' => $update['at'] ?? null,
                    'text' => self::textForm($update['text'] ?? null),
                ], array_values(array_filter((array) ($incident['updates'] ?? []), 'is_array'))),
            ], array_values(array_filter((array) ($value['incidents'] ?? []), 'is_array'))),
            'maintenance' => array_map(fn (array $window): array => [
                ...$window,
                'title' => self::textForm($window['title'] ?? null),
                'text' => self::textForm($window['text'] ?? null),
            ], array_values(array_filter((array) ($value['maintenance'] ?? []), 'is_array'))),
        ];
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;
        $today = CarbonImmutable::today();
        $services = [];

        foreach (array_keys(StatusBoard::SERVICES) as $service) {
            $problems = [];

            foreach ((array) data_get($state, "services.{$service}.problems", []) as $problem) {
                $problems[CarbonImmutable::parse($problem['day'])->toDateString()] = $problem['level'];
            }

            $days = [];

            for ($ago = StatusBoard::DAYS - 1; $ago >= 0; $ago--) {
                $days[] = $problems[$today->subDays($ago)->toDateString()] ?? 'ok';
            }

            $services[$service] = array_filter([
                'state' => data_get($state, "services.{$service}.state"),
                'uptime' => filled($uptime = data_get($state, "services.{$service}.uptime")) ? round((float) $uptime, 2) : null,
                'days' => $problems === [] ? null : $days,
            ], fn (mixed $value): bool => $value !== null && $value !== '');
        }

        $troubled = collect($services)->contains(fn (array $service): bool => Health::fromStored($service['state'] ?? null) !== Health::Operational);

        $time = fn (mixed $value): ?string => blank($value) ? null : CarbonImmutable::parse((string) $value)->format('Y-m-d H:i');

        return array_filter([
            'saved_on' => array_filter($services) === [] ? null : $today->toDateString(),
            'services' => array_filter($services),
            'notice' => ! $troubled ? [] : array_filter(['title' => self::text(data_get($state, 'notice.title')), 'text' => self::text(data_get($state, 'notice.text'))]),
            'incidents' => array_values(array_map(fn (array $incident): array => [
                'id' => filled($incident['id'] ?? null) ? $incident['id'] : 'inc-'.Str::lower(Str::random(6)),
                'title' => self::text($incident['title'] ?? null),
                'text' => self::text($incident['text'] ?? null),
                'state' => $incident['state'] instanceof IncidentState ? $incident['state']->value : $incident['state'],
                'started_at' => $time($incident['started_at'] ?? null),
                'resolved_at' => self::isResolved($incident['state']) ? $time($incident['resolved_at'] ?? null) : null,
                'updates' => array_values(array_map(fn (array $update): array => [
                    'at' => $time($update['at'] ?? null),
                    'text' => self::text($update['text'] ?? null),
                ], (array) ($incident['updates'] ?? []))),
            ], (array) ($state['incidents'] ?? []))),
            'maintenance' => array_values(array_map(fn (array $window): array => [
                'id' => filled($window['id'] ?? null) ? $window['id'] : 'mt-'.Str::lower(Str::random(6)),
                'title' => self::text($window['title'] ?? null),
                'text' => self::text($window['text'] ?? null),
                'starts_at' => $time($window['starts_at'] ?? null),
                'ends_at' => $time($window['ends_at'] ?? null),
            ], (array) ($state['maintenance'] ?? []))),
        ]);
    }
}
