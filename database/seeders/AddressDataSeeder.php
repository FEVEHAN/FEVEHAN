<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Türkiye's provinces, districts and neighbourhoods (database/data/address:
 * provinces.json holds [id, name, [[district id, name], …]]; district/<id>.json
 * holds [[place id, name, postal code], …]). Bulk inserts in one
 * transaction; the ids are the files', which the address form posts, so
 * saved addresses keep pointing at the same place after a re-seed.
 *
 * The source numbers neighbourhoods and villages in two sequences that
 * overlap; the district files give villages the source id + VILLAGE_ID_OFFSET
 * so every place id is unique (neighbourhood ids are the source's).
 */
class AddressDataSeeder extends Seeder
{
    /** Added to a village's source id in district/<id>.json. */
    public const VILLAGE_ID_OFFSET = 1_000_000;

    private const CHUNK = 1000;

    public function run(): void
    {
        $directory = database_path('data/address');
        $provinces = json_decode(File::get($directory.'/provinces.json'), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($directory, $provinces): void {
            $cities = [];
            $districts = [];

            foreach ($provinces as [$cityId, $cityName, $cityDistricts]) {
                $cities[] = ['id' => $cityId, 'name' => $cityName];

                foreach ($cityDistricts as [$districtId, $districtName]) {
                    $districts[] = ['id' => $districtId, 'city_id' => $cityId, 'name' => $districtName];
                }
            }

            foreach (array_chunk($cities, self::CHUNK) as $chunk) {
                DB::table('cities')->insert($chunk);
            }

            foreach (array_chunk($districts, self::CHUNK) as $chunk) {
                DB::table('districts')->insert($chunk);
            }

            $places = [];

            foreach ($districts as $district) {
                $file = $directory.'/district/'.$district['id'].'.json';

                if (! File::exists($file)) {
                    continue;
                }

                foreach (json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR) as [$placeId, $placeName, $postalCode]) {
                    $places[] = [
                        'id' => $placeId,
                        'district_id' => $district['id'],
                        'name' => $placeName,
                        'postal_code' => $postalCode,
                    ];

                    if (count($places) === self::CHUNK) {
                        DB::table('places')->insert($places);
                        $places = [];
                    }
                }
            }

            if ($places !== []) {
                DB::table('places')->insert($places);
            }
        });
    }
}
