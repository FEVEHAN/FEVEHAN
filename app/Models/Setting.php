<?php

namespace App\Models;

use App\Support\Localization\Locales;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Key–value settings edited in the panel (season, announcement, mega
 * menu, popular searches, gift messages). Values are JSON; translatable
 * text inside a value is {"tr": …, "en": …}. Read through Setting::get(),
 * cached until the setting is saved.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    public const CACHE_PREFIX = 'settings.';

    protected static function booted(): void
    {
        $forget = function (Setting $setting): void {
            Cache::forget(self::CACHE_PREFIX.$setting->key);

            if ($setting->key === 'languages') {
                Locales::refresh();
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = Cache::rememberForever(self::CACHE_PREFIX.$key, fn () => static::query()->where('key', $key)->first()?->value);

        return $value ?? $default;
    }

    public static function put(string $key, mixed $value): self
    {
        return static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
