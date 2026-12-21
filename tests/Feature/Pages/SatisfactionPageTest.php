<?php

namespace Tests\Feature\Pages;

use App\Enums\FormType;
use App\Enums\OrderStatus;
use App\Models\FormSubmission;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class SatisfactionPageTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function delivered(): Order
    {
        return Order::factory()->create(['status' => OrderStatus::Delivered, 'delivered_at' => now()->subWeeks(3)]);
    }

    private function link(string $name, Order $order): string
    {
        return URL::temporarySignedRoute($name, now()->addDay(), ['order' => $order]);
    }

    public function test_the_signed_link_opens_with_the_number_from_the_email(): void
    {
        $html = $this->get($this->link('satisfaction', $this->delivered()).'&score=9')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="9"\s+checked/', (string) $html);
        $this->assertStringNotContainsString('value="8" checked', (string) $html);
    }

    public function test_without_a_valid_signature_or_delivery_it_stays_closed(): void
    {
        $order = $this->delivered();

        $this->get(route('satisfaction', $order).'?score=9')->assertForbidden();

        $order->update(['status' => OrderStatus::Processing]);
        $this->get($this->link('satisfaction', $order))->assertForbidden();
    }

    public function test_a_second_answer_changes_the_first(): void
    {
        $order = $this->delivered();

        $this->post($this->link('satisfaction.store', $order), ['score' => 10])->assertRedirect();
        $this->post($this->link('satisfaction.store', $order), ['score' => 4, 'comment' => 'Kargo geç geldi.'])->assertRedirect();

        $answer = FormSubmission::query()->ofType(FormType::Satisfaction)->sole();
        $this->assertSame(4, $answer->data['score']);
        $this->assertSame('Kargo geç geldi.', $answer->data['comment']);
        $this->assertSame($order->number, $answer->data['order_number']);
    }

    public function test_a_number_outside_the_scale_is_refused(): void
    {
        $this->post($this->link('satisfaction.store', $this->delivered()), ['score' => 11])->assertSessionHasErrors('score');

        $this->assertSame(0, FormSubmission::query()->count());
    }
}
