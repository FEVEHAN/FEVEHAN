<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\DeliveryPlan;
use App\Models\City;
use App\Models\District;
use App\Models\Place;
use Carbon\CarbonImmutable;
use Database\Seeders\AddressDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The delivery window by carrier and province, and the address codes the orders keep. */
class DeliveryPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_far_province_takes_the_extra_days_of_the_region(): void
    {
        $monday = CarbonImmutable::parse('2026-12-14 09:00:00');

        [$istanbulFrom, $istanbulTo] = (new DeliveryPlan($monday, 34))->window('aras');
        [$vanFrom, $vanTo] = (new DeliveryPlan($monday, 65))->window('aras');
        [$anyFrom] = (new DeliveryPlan($monday))->window('aras');

        $this->assertSame('2026-12-15', $istanbulFrom->toDateString());
        $this->assertSame('2026-12-16', $istanbulTo->toDateString());
        $this->assertSame('2026-12-16', $vanFrom->toDateString(), 'Van: one day more.');
        $this->assertSame('2026-12-17', $vanTo->toDateString());
        $this->assertTrue($anyFrom->equalTo($istanbulFrom), 'No province: the carrier\'s own days.');
    }

    public function test_the_extra_days_come_from_the_configuration(): void
    {
        config(['payments.regions.extra_days' => [2 => [34]]]);

        $this->assertSame(2, DeliveryPlan::extraDays(34));
        $this->assertSame(0, DeliveryPlan::extraDays(65));
        $this->assertSame(0, DeliveryPlan::extraDays(null));
    }

    public function test_the_address_tables_hold_the_registry_codes_in_a_chain(): void
    {
        $this->seed(AddressDataSeeder::class);

        $place = Place::query()->whereNotNull('postal_code')->firstOrFail();
        $district = District::query()->findOrFail($place->district_id);
        $city = City::query()->findOrFail($district->city_id);

        $this->assertSame(34, City::query()->where('name', 'İstanbul')->value('id'), 'Provinces carry their plate code.');
        $this->assertSame(5, strlen((string) $place->postal_code));
        $this->assertNotNull($city->name);
    }
}
