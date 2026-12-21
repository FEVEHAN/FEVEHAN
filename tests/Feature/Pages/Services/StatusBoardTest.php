<?php

namespace Tests\Feature\Pages\Services;

use App\Domain\Status\Health;
use App\Domain\Status\HealthChecks;
use App\Domain\Status\StatusBoard;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The status board's rules: live checks, the panel's setting, the worse of
 * the two, thirty days of bars, the uptime and the notice.
 */
class StatusBoardTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_unconfigured_card_provider_is_an_outage_only_in_production(): void
    {
        config(['shop.payment.card_provider' => 'iyzico', 'shop.payment.iyzico.api_key' => null, 'shop.payment.iyzico.secret_key' => null]);

        $this->assertSame(Health::Operational, app(HealthChecks::class)->payment());

        $this->app['env'] = 'production';
        $this->assertSame(Health::Outage, app(HealthChecks::class)->payment());

        config(['shop.payment.iyzico.api_key' => 'key', 'shop.payment.iyzico.secret_key' => 'secret']);
        $this->assertSame(Health::Operational, app(HealthChecks::class)->payment());
    }

    #[Test]
    public function e_mail_written_only_to_the_log_is_an_outage_in_production(): void
    {
        config(['mail.default' => 'log', 'queue.default' => 'sync']);
        $this->assertSame(Health::Operational, app(HealthChecks::class)->notifications());

        $this->app['env'] = 'production';
        $this->assertSame(Health::Outage, app(HealthChecks::class)->notifications());

        config(['mail.default' => 'smtp']);
        $this->assertSame(Health::Operational, app(HealthChecks::class)->notifications());
    }

    #[Test]
    public function a_queue_backlog_delays_the_notifications(): void
    {
        config(['mail.default' => 'smtp', 'queue.default' => 'database']);
        $this->assertSame(Health::Operational, app(HealthChecks::class)->notifications());

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->subMinutes(HealthChecks::QUEUE_BACKLOG_MINUTES + 5)->getTimestamp(),
            'created_at' => now()->subMinutes(HealthChecks::QUEUE_BACKLOG_MINUTES + 5)->getTimestamp(),
        ]);

        $this->assertSame(Health::Degraded, app(HealthChecks::class)->notifications());
    }

    #[Test]
    public function a_service_takes_the_worse_of_the_panel_and_the_live_check(): void
    {
        $this->app['env'] = 'production';
        config(['shop.payment.card_provider' => 'iyzico', 'shop.payment.iyzico.api_key' => null, 'mail.default' => 'smtp', 'queue.default' => 'sync']);
        Setting::put('status', ['services' => ['payment' => ['state' => 'success'], 'shipping' => ['state' => 'warning']]]);

        $board = app(StatusBoard::class);

        $this->assertSame(Health::Outage, $board->health('payment'));
        $this->assertSame(Health::Degraded, $board->health('shipping'));
        $this->assertSame(Health::Outage, $board->overall());
        $this->assertSame('Bir Serviste Kesinti Var', $board->notice()['title']);
        $this->assertSame('Etkilenen servisler: Ödeme ve 3D Secure, Kargo Takibi.', $board->notice()['text']);
    }

    #[Test]
    public function thirty_days_of_bars_end_with_today_and_give_the_uptime(): void
    {
        Setting::put('status', ['services' => [
            'shipping' => ['state' => 'warning', 'days' => ['major', 'ok', 'ok']],
            'support' => ['days' => ['ok', 'minor'], 'uptime' => 99.5],
        ]]);

        $rows = collect(app(StatusBoard::class)->services())->keyBy('key');

        $this->assertCount(StatusBoard::DAYS, $rows['shipping']['days']);
        $this->assertSame('major', $rows['shipping']['days'][27]);
        $this->assertSame('minor', $rows['shipping']['days'][29]);
        $this->assertSame(93.33, $rows['shipping']['uptime']);
        $this->assertSame('Gecikmeli', $rows['shipping']['status']);
        $this->assertSame(99.5, $rows['support']['uptime']);
        $this->assertSame('success', $rows['support']['tone']);
        $this->assertSame(100.0, $rows['web']['uptime']);
        $this->assertSame('Etkilenen servis: Kargo Takibi.', app(StatusBoard::class)->notice()['text']);
    }

    #[Test]
    public function every_service_works_without_a_setting(): void
    {
        $board = app(StatusBoard::class);

        $this->assertSame(Health::Operational, $board->overall());
        $this->assertNull($board->notice());
        $this->assertSame([], $board->openIncidents());
        $this->assertSame([], $board->maintenance());
        $this->assertCount(5, $board->services());
    }
}
