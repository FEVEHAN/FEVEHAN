<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\UserRole;
use App\Filament\Resources\StockAlerts\Pages\ListStockAlerts;
use App\Filament\Resources\StockAlerts\StockAlertResource;
use App\Models\StockAlert;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class StockAlertResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_sees_the_waiting_requests(): void
    {
        $this->actingAsAdmin();
        $waiting = StockAlert::factory()->create(['email' => 'bekleyen@fevehan.com']);
        $notified = StockAlert::factory()->notified()->create(['email' => 'bildirilen@fevehan.com']);

        $this->get(StockAlertResource::getUrl('index'))->assertOk()->assertSee('bekleyen@fevehan.com');

        Livewire::test(ListStockAlerts::class)
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$notified])
            ->filterTable('status', 'notified')
            ->assertCanSeeTableRecords([$notified])
            ->assertCanNotSeeTableRecords([$waiting]);
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $this->actingAsCustomer();
        $this->get(StockAlertResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(StockAlertResource::getUrl('index'))->assertForbidden();
    }

    public function test_support_may_delete_a_request(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $alert = StockAlert::factory()->create();

        Livewire::test(ListStockAlerts::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($alert));

        $this->assertModelMissing($alert);
    }
}
