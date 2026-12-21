<?php

namespace App\Domain\Notifications;

use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The automations' switches and delays: the panel setting
 * "automations.<name>" (Filament › Ayarlar › Otomasyonlar) over the
 * defaults in config/automations.php, key by key.
 */
class AutomationSettings
{
    /** @return array<string, mixed> */
    public function all(string $name): array
    {
        $defaults = (array) config('automations.'.$name, []);
        $stored = Setting::get('automations.'.$name);

        return is_array($stored) ? array_replace($defaults, $stored) : $defaults;
    }

    public function get(string $name, string $key, mixed $default = null): mixed
    {
        return $this->all($name)[$key] ?? $default;
    }

    public function enabled(string $name, string $key = 'enabled'): bool
    {
        return filter_var($this->get($name, $key, false), FILTER_VALIDATE_BOOLEAN);
    }

    public function integer(string $name, string $key, int $default = 0): int
    {
        return (int) $this->get($name, $key, $default);
    }

    /** @return array<int, string> */
    public function list(string $name, string $key): array
    {
        return array_values(array_filter(array_map('strval', (array) $this->get($name, $key, [])), 'strlen'));
    }

    /** "10:00" of a setting on the given day, in the shop's time zone. */
    public function timeOn(string $name, string $key, CarbonInterface $day, string $default = '10:00'): CarbonInterface
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) $this->get($name, $key, $default)) + [1 => 0]);

        return Carbon::instance($day)->setTime($hour, $minute);
    }
}
