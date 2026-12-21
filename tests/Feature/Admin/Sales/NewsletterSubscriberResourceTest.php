<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\UserRole;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\NewsletterSubscribers\Pages\ListNewsletterSubscribers;
use App\Models\NewsletterSubscriber;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class NewsletterSubscriberResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_sees_the_list(): void
    {
        $this->actingAsAdmin();
        NewsletterSubscriber::factory()->create(['email' => 'elif@fevehan.com']);

        $this->get(NewsletterSubscriberResource::getUrl('index'))->assertOk()->assertSee('elif@fevehan.com');
    }

    public function test_the_view_window_shows_the_consent_proof(): void
    {
        $this->actingAsAdmin();
        $subscriber = NewsletterSubscriber::factory()->create(['ip_address' => '203.0.113.7']);

        Livewire::test(ListNewsletterSubscribers::class)
            ->mountAction(TestAction::make(ViewAction::class)->table($subscriber))
            ->assertMountedActionModalSee('203.0.113.7')
            ->assertMountedActionModalDontSee($subscriber->getAttributes()['token']);
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $this->actingAsCustomer();
        $this->get(NewsletterSubscriberResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(NewsletterSubscriberResource::getUrl('index'))->assertForbidden();
    }

    public function test_the_csv_holds_the_filtered_rows_and_no_token(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));
        $this->actingAsAdmin();
        $active = NewsletterSubscriber::factory()->create(['email' => 'elif@fevehan.com', 'first_name' => 'Şule']);
        $left = NewsletterSubscriber::factory()->unsubscribed()->create(['email' => 'ayrilan@fevehan.com']);

        $component = Livewire::test(ListNewsletterSubscribers::class)
            ->filterTable('status', 'active')
            ->callAction('exportCsv')
            ->assertFileDownloaded('bulten-aboneleri-2026-12-18.csv');

        $csv = base64_decode(data_get($component->effects, 'download.content'));

        $this->assertStringStartsWith("\xEF\xBB\xBF".'email,first_name,locale,source,consented_at,confirmed_at,unsubscribed_at', $csv);
        $this->assertStringContainsString('elif@fevehan.com,Şule,tr,footer', $csv);
        $this->assertStringNotContainsString('ayrilan@fevehan.com', $csv);
        $this->assertStringNotContainsString($active->getAttributes()['token'], $csv);
        $this->assertStringNotContainsString($left->getAttributes()['token'], $csv);
    }

    public function test_support_cannot_export_but_may_end_a_subscription(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $subscriber = NewsletterSubscriber::factory()->create();

        Livewire::test(ListNewsletterSubscribers::class)
            ->assertActionHidden('exportCsv')
            ->callAction(TestAction::make('unsubscribe')->table($subscriber));

        $this->assertNotNull($subscriber->refresh()->unsubscribed_at);
    }

    public function test_status_filter_separates_waiting_and_left_subscribers(): void
    {
        $this->actingAsAdmin();
        $active = NewsletterSubscriber::factory()->create();
        $pending = NewsletterSubscriber::factory()->unconfirmed()->create();
        $left = NewsletterSubscriber::factory()->unsubscribed()->create();

        Livewire::test(ListNewsletterSubscribers::class)
            ->filterTable('status', 'pending')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$active, $left]);
    }
}
