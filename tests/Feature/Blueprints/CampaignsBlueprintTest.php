<?php

namespace Tests\Feature\Blueprints;

use App\Filament\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Models\Campaign;
use App\Models\Coupon;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/** docs/40-blueprints/campaigns.md */
class CampaignsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    private function valid(array $override = []): array
    {
        return array_replace_recursive([
            'name' => ['tr' => 'Yılbaşı', 'en' => ''],
            'slug' => ['tr' => 'yilbasi', 'en' => ''],
        ], $override);
    }

    public function test_form_has_every_field_the_plan_lists(): void
    {
        $this->assertFormHasFields(CreateCampaign::class, [
            'name.tr', 'name.en', 'slug.tr', 'slug.en', 'lead.tr', 'lead.en', 'period_label.tr', 'period_label.en',
            'starts_at', 'ends_at', 'coupon_code', 'is_active', 'is_featured', 'sort', 'shape', 'tone',
            'body.tr', 'body.en', 'terms.tr', 'terms.en', 'cta_label.tr', 'cta_label.en', 'cta_url.tr', 'cta_url.en',
            'seo_title.tr', 'seo_title.en', 'seo_description.tr', 'seo_description.en',
        ]);
    }

    public function test_turkish_name_is_required_and_capped_at_one_hundred_twenty(): void
    {
        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['name' => ['tr' => '']]))->call('create')->assertHasFormErrors(['name.tr' => 'required']);
        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['name' => ['tr' => str_repeat('a', 121)]]))->call('create')->assertHasFormErrors(['name.tr' => 'max']);
    }

    public function test_the_end_must_be_after_the_start(): void
    {
        Livewire::test(CreateCampaign::class)
            ->fillForm($this->valid(['starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-19 10:00']))
            ->call('create')
            ->assertHasFormErrors(['ends_at']);

        Livewire::test(CreateCampaign::class)
            ->fillForm($this->valid(['starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-31 10:00']))
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_the_coupon_code_is_chosen_from_existing_coupons(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'YILBASI10']);

        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['coupon_code' => 'YOKBOYLEKOD']))->call('create')->assertHasFormErrors(['coupon_code']);

        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['coupon_code' => $coupon->code]))->call('create')->assertHasNoFormErrors();
        $this->assertSame('YILBASI10', Campaign::query()->where('slug->tr', 'yilbasi')->firstOrFail()->coupon_code);
    }

    public function test_the_button_address_is_a_site_path_or_https(): void
    {
        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['cta_url' => ['tr' => 'http://kotu.example']]))->call('create')->assertHasFormErrors(['cta_url.tr']);
        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['cta_url' => ['tr' => 'javascript:alert(1)']]))->call('create')->assertHasFormErrors(['cta_url.tr']);
        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['cta_url' => ['tr' => '/mumlar/']]))->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateCampaign::class)->fillForm($this->valid(['slug' => ['tr' => 'ikinci'], 'cta_url' => ['tr' => 'https://fevehan.com/x']]))->call('create')->assertHasNoFormErrors();
    }

    public function test_state_is_upcoming_running_or_ended_from_the_dates_and_the_filter_follows(): void
    {
        $upcoming = Campaign::factory()->create(['starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(10)]);
        $running = Campaign::factory()->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5)]);
        $ended = Campaign::factory()->ended()->create();

        Livewire::test(ListCampaigns::class)
            ->assertTableColumnFormattedStateSet('state', 'Yakında', $upcoming)
            ->assertTableColumnFormattedStateSet('state', 'Sürüyor', $running)
            ->assertTableColumnFormattedStateSet('state', 'Bitti', $ended)
            ->filterTable('state', 'upcoming')->assertCanSeeTableRecords([$upcoming])->assertCanNotSeeTableRecords([$running, $ended])
            ->filterTable('state', 'running')->assertCanSeeTableRecords([$running])->assertCanNotSeeTableRecords([$upcoming, $ended])
            ->filterTable('state', 'ended')->assertCanSeeTableRecords([$ended])->assertCanNotSeeTableRecords([$upcoming, $running]);
    }

    public function test_an_ended_campaign_keeps_its_page_and_says_it_ended(): void
    {
        $ended = Campaign::factory()->ended()->create(['is_active' => true]);

        $this->get(route('campaign', $ended))->assertOk()->assertSee('Bu Kampanya Sona Erdi');
    }

    public function test_table_has_the_plans_columns_filters_and_actions(): void
    {
        $this->assertListHas(
            ListCampaigns::class,
            columns: ['name', 'period', 'state', 'coupon_code', 'is_featured', 'is_active', 'sort'],
            filters: ['state', 'is_active', 'is_featured'],
            rowActions: ['view', 'edit', 'storefront'],
            bulkActions: ['activate', 'deactivate', 'delete'],
        );
    }

    public function test_bulk_activate_and_deactivate_flip_is_active(): void
    {
        $campaign = Campaign::factory()->create(['is_active' => false]);

        Livewire::test(ListCampaigns::class)->selectTableRecords([$campaign->getKey()])->callAction(TestAction::make('activate')->table()->bulk());
        $this->assertTrue($campaign->fresh()->is_active);

        Livewire::test(ListCampaigns::class)->selectTableRecords([$campaign->getKey()])->callAction(TestAction::make('deactivate')->table()->bulk());
        $this->assertFalse($campaign->fresh()->is_active);
    }
}
