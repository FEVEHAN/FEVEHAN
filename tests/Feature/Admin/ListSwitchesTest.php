<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Models\Campaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The on/off switches in the lists (Yayında, Öne çıkan, Etkin) change the
 * record in place, for those who may edit it, never in the trash; the tabs count the records.
 */
class ListSwitchesTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_a_switch_in_the_list_changes_the_record(): void
    {
        $this->actingAsAdmin();
        $campaign = Campaign::factory()->create(['is_active' => false]);

        Livewire::test(ListCampaigns::class)
            ->call('updateTableColumnState', 'is_active', (string) $campaign->getKey(), true);

        $this->assertTrue($campaign->refresh()->is_active);
    }

    public function test_a_switch_does_nothing_for_a_record_in_the_trash(): void
    {
        $this->actingAsAdmin();
        $campaign = Campaign::factory()->create(['is_active' => false]);
        $campaign->delete();

        Livewire::test(ListCampaigns::class)
            ->filterTable('trashed', true)
            ->call('updateTableColumnState', 'is_active', (string) $campaign->getKey(), true);

        $this->assertFalse($campaign->refresh()->is_active);
    }
}
