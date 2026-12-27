<?php

namespace App\Filament\Pages;

use App\Enums\ProductType;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Otomasyonlar (docs/40-blueprints/settings.md): one setting
 * "automations.<name>" per automation over config/automations.php
 * (App\Domain\Notifications\AutomationSettings), every key of the
 * defaults with a field of its kind. The SMS driver (credentials) stays
 * in the environment.
 */
class SettingsAutomations extends SettingsPage
{
    /** Automation => its name in the panel. */
    private const AUTOMATIONS = [
        'marketing' => 'Pazarlama İletileri',
        'back_in_stock' => 'Tekrar Stokta',
        'abandoned_cart' => 'Terk Edilen Sepet',
        'reviews' => 'Değerlendirme İsteği',
        'transfer_reminder' => 'Havale Hatırlatma',
        'transfer_check' => 'Havale Kontrolü',
        'low_stock' => 'Düşük Stok Uyarısı',
        'first_burn' => 'İlk Yakış İpuçları',
        'reorder' => 'Yeniden Sipariş Hatırlatma',
        'reminders' => 'Özel Gün Hatırlatma',
        'favourites' => 'Favori Bildirimi',
        'browse' => 'Gezinme Hatırlatma',
        'loyalty' => 'Puan Bildirimleri',
        'satisfaction' => 'Memnuniyet Sorusu',
        'security' => 'Güvenlik Bildirimleri',
        'returns' => 'İade Bildirimleri',
        'subscription' => 'Abonelik Bildirimleri',
        'gift_card' => 'Hediye Kartı',
    ];

    /** Key => label; a key not listed reads as its name. */
    private const LABELS = [
        'enabled' => 'Açık',
        'window_start' => 'En Erken Gönderim Saati',
        'window_end' => 'En Geç Gönderim Saati',
        'weekly_limit' => 'Haftada En Çok İleti',
        'daily_limit' => 'Günde En Çok İleti',
        'waves' => 'Dalgalar hâlinde gönder.',
        'wave_delay' => 'Dalgalar Arası (dakika)',
        'sms' => 'SMS de gönder.',
        'first_delay' => 'İlk E-posta (dakika sonra)',
        'second' => 'İkinci E-posta',
        'second_delay' => 'İkinci E-posta (dakika sonra)',
        'restart_days' => 'Yeniden Başlama (gün)',
        'request_delay' => 'İstek (teslimden gün sonra)',
        'reminder' => 'Hatırlatma',
        'reminder_delay' => 'Hatırlatma (gün sonra)',
        'window_days' => 'Süre (gün)',
        'days_before' => 'Kaç Gün Önce',
        'at' => 'Gönderim Saati',
        'auto_cancel' => 'Süresi geçen havaleli siparişi iptal et.',
        'threshold' => 'Eşik',
        'recipients' => 'Alıcılar (e-posta)',
        'instant' => 'Anında bildir.',
        'delay' => 'Gecikme (gün)',
        'cooldown_days' => 'Tekrar İçin Bekleme (gün)',
        'product_types' => 'Ürün Türleri',
        'daily_use_hours' => 'Günlük Kullanım (saat)',
        'views' => 'Görüntüleme Sayısı',
        'delay_hours' => 'Gecikme (saat)',
        'points_earned' => 'Puan Kazanıldı',
        'tier_upgraded' => 'Seviye Yükseldi',
        'points_expiring' => 'Puanların Süresi Doluyor',
        'expiry_notice_days' => 'Süre Dolmadan (gün önce)',
        'new_device_sms' => 'Yeni Cihazla Girişte SMS',
        'code_sms' => 'İade Kodu SMS’le',
        'upcoming' => 'Yaklaşan Gönderi',
        'billing' => 'Gönderimleri sipariş et ve tahsil et.',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'automations';

    public static function getNavigationLabel(): string
    {
        return __('Otomasyonlar');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Otomasyon Ayarları');
    }

    protected function settingKeys(): array
    {
        return array_map(fn (string $name): string => "automations.{$name}", array_keys(self::automations()));
    }

    /**
     * The automations the panel edits, with their defaults.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function automations(): array
    {
        return array_intersect_key((array) config('automations'), self::AUTOMATIONS);
    }

    protected function components(): array
    {
        $sections = [];

        foreach (self::automations() as $name => $defaults) {
            $fields = [];

            foreach ($defaults as $key => $default) {
                $fields[] = self::field("automations.{$name}.{$key}", $key, $default);
            }

            $sections[] = Section::make(__(self::AUTOMATIONS[$name]))
                ->columns(['default' => 1, 'md' => 3])
                ->collapsible()
                ->schema($fields)
                ->columnSpanFull();
        }

        return $sections;
    }

    private static function field(string $path, string $key, mixed $default): Field
    {
        $label = __(self::LABELS[$key] ?? $key);

        return match (true) {
            is_bool($default) => Toggle::make($path)->label($label)->inline(false),
            is_int($default) => TextInput::make($path)->label($label)->integer()->minValue(0)->maxValue(100000)->required(),
            $key === 'product_types' => CheckboxList::make($path)
                ->label($label)
                ->options(collect(ProductType::cases())->mapWithKeys(fn (ProductType $type): array => [$type->value => $type->label()])->all())
                ->columns(2)
                ->columnSpanFull(),
            $key === 'recipients' => TagsInput::make($path)
                ->label($label)
                ->nestedRecursiveRules(['email'])
                ->helperText(__('Boşsa yöneticilere gider.'))
                ->columnSpanFull(),
            is_array($default) => TagsInput::make($path)->label($label)->columnSpanFull(),
            is_string($default) && preg_match('/^\d{2}:\d{2}$/', $default) === 1 => TimePicker::make($path)->label($label)->seconds(false)->required(),
            default => TextInput::make($path)->label($label)->maxLength(120),
        };
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $name = substr($key, strlen('automations.'));

        return array_replace(self::automations()[$name] ?? [], is_array($value) ? $value : []);
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $name = substr($key, strlen('automations.'));
        $values = [];

        foreach (self::automations()[$name] ?? [] as $field => $default) {
            $value = $state[$field] ?? null;

            $values[$field] = match (true) {
                is_bool($default) => (bool) $value,
                is_int($default) => (int) $value,
                is_array($default) => array_values(array_filter(array_map('strval', (array) $value), 'strlen')),
                is_string($default) && preg_match('/^\d{2}:\d{2}$/', $default) === 1 => substr((string) $value, 0, 5),
                default => $value,
            };
        }

        return $values;
    }
}
