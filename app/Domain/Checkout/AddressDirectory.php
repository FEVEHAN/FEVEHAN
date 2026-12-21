<?php

namespace App\Domain\Checkout;

use App\Models\City;
use App\Models\District;
use App\Models\Place;
use Collator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The address picker's data (decision 0106), from the cities, districts
 * and places tables, in the shape js/modules/address.js reads:
 * provinces.json [[plate, "Adana", [[district id, "Aladağ"], …]], …],
 * district/<id>.json [[place id, "Akçam Köyü", "37972"], …], names in
 * Turkish alphabetical order. locate(): coordinates → our ids, nothing kept.
 */
class AddressDirectory
{
    private const CACHE_HOURS = 24;

    /** @return list<array{0: int, 1: string, 2: list<array{0: int, 1: string}>}> */
    public function provinces(): array
    {
        return Cache::remember('address:provinces', now()->addHours(self::CACHE_HOURS), function (): array {
            return City::query()->with('districts')->orderBy('id')->get()
                ->map(fn (City $city): array => [
                    (int) $city->id,
                    (string) $city->name,
                    self::sorted($city->districts->map(fn (District $district): array => [(int) $district->id, (string) $district->name])->all()),
                ])->values()->all();
        });
    }

    /** @return list<array{0: int, 1: string, 2: string}>|null null: no such district */
    public function places(int $district): ?array
    {
        if (! District::query()->whereKey($district)->exists()) {
            return null;
        }

        return Cache::remember('address:district:'.$district, now()->addHours(self::CACHE_HOURS), fn (): array => self::sorted(
            Place::query()->where('district_id', $district)->get()
                ->map(fn (Place $place): array => [(int) $place->id, (string) $place->name, (string) $place->postal_code])->all(),
        ));
    }

    /**
     * The ids for a position: the reverse geocoder (config
     * services.geocoder.url, a Nominatim-compatible service) when set;
     * otherwise the nearest province centre (district and place null).
     * Null when the point is outside Türkiye.
     *
     * @return array{city: int, district: int|null, place: int|null}|null
     */
    public function locate(float $lat, float $lng): ?array
    {
        if (! ProvinceCentres::inside($lat, $lng)) {
            return null;
        }

        return $this->geocode($lat, $lng) ?? ['city' => ProvinceCentres::nearest($lat, $lng), 'district' => null, 'place' => null];
    }

    /** @return array{city: int, district: int|null, place: int|null}|null */
    private function geocode(float $lat, float $lng): ?array
    {
        $url = config('services.geocoder.url');

        if (blank($url)) {
            return null;
        }

        try {
            $response = Http::timeout(5)->acceptJson()->withHeaders(['User-Agent' => (string) config('app.name')])
                ->get(rtrim((string) $url, '/').'/reverse', ['format' => 'jsonv2', 'lat' => $lat, 'lon' => $lng, 'zoom' => 18, 'accept-language' => 'tr']);
        } catch (ConnectionException) {
            return null;
        }

        $address = $response->successful() ? (array) ($response->json('address') ?? []) : [];

        if ($address === []) {
            return null;
        }

        $city = $this->match(City::query()->get(['id', 'name']), [$address['province'] ?? null, $address['state'] ?? null, $address['city'] ?? null]);

        if ($city === null) {
            return null;
        }

        $district = $this->match(District::query()->where('city_id', $city)->get(['id', 'name']), [
            $address['town'] ?? null, $address['county'] ?? null, $address['city_district'] ?? null, $address['district'] ?? null, $address['municipality'] ?? null,
        ]);
        $place = $district === null ? null : $this->match(Place::query()->where('district_id', $district)->get(['id', 'name']), [
            $address['suburb'] ?? null, $address['neighbourhood'] ?? null, $address['quarter'] ?? null, $address['village'] ?? null, $address['hamlet'] ?? null,
        ]);

        return ['city' => $city, 'district' => $district, 'place' => $place];
    }

    /**
     * The first row whose name matches one of the candidates, compared
     * without case, Turkish letters and the words Mahallesi, Mah., Köyü.
     *
     * @param  iterable<object>  $rows
     * @param  list<string|null>  $candidates
     */
    private function match(iterable $rows, array $candidates): ?int
    {
        $wanted = array_values(array_filter(array_map(fn (?string $name): string => self::fold((string) $name), $candidates)));

        if ($wanted === []) {
            return null;
        }

        foreach ($wanted as $name) {
            foreach ($rows as $row) {
                if (self::fold((string) $row->name) === $name) {
                    return (int) $row->id;
                }
            }
        }

        return null;
    }

    private static function fold(string $name): string
    {
        $name = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $name));
        $name = preg_replace('/(?<!\pL)(mahallesi|mahalle|mah\.?|köyü|merkez)(?!\pL)/u', '', $name) ?? $name;

        return Str::of($name)->ascii('tr')->replaceMatches('/[^a-z0-9]+/', '')->toString();
    }

    /**
     * @template T of array
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private static function sorted(array $rows): array
    {
        $collator = new Collator('tr_TR');
        usort($rows, fn (array $a, array $b): int => (int) $collator->compare($a[1], $b[1]));

        return array_values($rows);
    }
}
