<?php

namespace Tests\Feature\Pages\Product;

use App\Domain\Notifications\Automations\BackInStockAlerts;
use App\Events\StockAlertRegistered;
use App\Models\StockAlert;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class StockAlertTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    private function alertUrl(string $locale): string
    {
        return $locale === 'tr' ? route('stock-alert.store') : route('en.stock-alert.store');
    }

    #[DataProvider('locales')]
    public function test_a_guest_is_told_once_when_the_product_is_back(string $locale): void
    {
        Event::fake([StockAlertRegistered::class]);
        $product = $this->product('sabun-cicegi');
        $variant = $product->variants()->orderBy('sort')->firstOrFail();

        $this->postJson($this->alertUrl($locale), ['product' => $product->translate('slug', $locale), 'size' => $variant->size_code ?? $variant->sku, 'email' => ' Deniz@Fevehan.com '])
            ->assertCreated()
            ->assertJson(['created' => true])
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, $product->translate('name', $locale)));

        $alert = StockAlert::query()->where('email', 'deniz@fevehan.com')->firstOrFail();
        $this->assertSame($variant->getKey(), $alert->product_variant_id);
        $this->assertSame($locale, $alert->locale);
        $this->assertNull($alert->user_id);

        Event::assertDispatched(StockAlertRegistered::class, fn (StockAlertRegistered $event): bool => $event->stockAlert->is($alert));
    }

    public function test_the_same_alert_is_not_saved_twice(): void
    {
        Event::fake([StockAlertRegistered::class]);
        $payload = ['product' => 'sabun-cicegi', 'email' => 'deniz@fevehan.com'];

        $this->postJson(route('stock-alert.store'), $payload)->assertCreated();
        $this->postJson(route('stock-alert.store'), $payload)
            ->assertOk()
            ->assertJson(['created' => false])
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'bildiriminiz zaten kayıtlı'));

        $this->assertSame(1, StockAlert::query()->where('email', 'deniz@fevehan.com')->count());
        Event::assertDispatchedTimes(StockAlertRegistered::class, 1);
    }

    public function test_the_dialog_sends_the_sold_out_size_chosen_in_the_buy_box(): void
    {
        $this->get($this->productUrl('amber-ve-sedir'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="product" value="" data-stock-alert-input>', false)
            ->assertSee('<input type="hidden" name="size" value="" data-stock-alert-size-input>', false)
            ->assertSee('buy-box__notify" href="#stock-alert"', false);
    }

    public function test_an_alert_for_a_size_waits_for_that_size_while_the_others_are_on_sale(): void
    {
        Event::fake([StockAlertRegistered::class]);
        $product = $this->product('amber-ve-sedir');
        $sizes = $product->variants()->orderBy('sort')->get();
        $this->assertGreaterThan(1, $sizes->count());
        $wanted = $sizes->last();
        $wanted->forceFill(['stock' => 0])->save();

        $this->postJson(route('stock-alert.store'), ['product' => 'amber-ve-sedir', 'size' => $wanted->size_code ?? $wanted->sku, 'email' => 'deniz@fevehan.com'])
            ->assertCreated()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, (string) $wanted->name));

        $this->assertSame(0, app(BackInStockAlerts::class)->run());
        $this->assertNull(StockAlert::query()->where('email', 'deniz@fevehan.com')->firstOrFail()->notified_at);

        $wanted->forceFill(['stock' => 5])->save();
        app(BackInStockAlerts::class)->run();

        $this->assertNotNull(StockAlert::query()->where('email', 'deniz@fevehan.com')->firstOrFail()->notified_at);
    }

    public function test_without_javascript_the_form_returns_to_the_product(): void
    {
        Event::fake([StockAlertRegistered::class]);
        $member = $this->elif();
        $productUrl = $this->productUrl('ilk-kar');

        $this->actingAs($member)
            ->post(route('stock-alert.store'), ['product' => 'ilk-kar', 'email' => 'elif.yeni@fevehan.com'])
            ->assertStatus(303)
            ->assertRedirect($productUrl)
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'satışa çıktığında'));

        $this->assertDatabaseHas('stock_alerts', ['email' => 'elif.yeni@fevehan.com', 'user_id' => $member->getKey()]);
        Event::assertDispatched(StockAlertRegistered::class);
    }

    public function test_an_address_that_cannot_receive_mail_is_refused(): void
    {
        Event::fake([StockAlertRegistered::class]);

        $this->postJson(route('stock-alert.store'), ['product' => 'sabun-cicegi', 'email' => 'deniz@olmayan-alan-adi.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson(route('stock-alert.store'), ['product' => 'olmayan-urun', 'email' => 'deniz@fevehan.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product');

        Event::assertNotDispatched(StockAlertRegistered::class);
    }
}
