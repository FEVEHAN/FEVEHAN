<?php

namespace Tests\Feature\Automations;

use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\Push\PushGateway;
use App\Domain\Notifications\Push\PushMessage;
use App\Events\OrderShipped;
use App\Listeners\SendShippingEmails;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    private const KEYS = ['p256dh' => 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'auth' => 'BTBZMqHH6r4Tts7J_aSIgg'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['webpush.public_key' => 'public', 'webpush.private_key' => 'private']);
    }

    public function test_a_browser_is_saved_moves_with_the_customer_and_is_removed(): void
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/abc';
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->postJson(route('communication.push.store'), ['endpoint' => $endpoint, 'keys' => self::KEYS])->assertUnauthorized();

        $this->actingAs($first)->postJson(route('communication.push.store'), ['endpoint' => $endpoint, 'keys' => self::KEYS])->assertNoContent();
        $this->actingAs($second)->postJson(route('communication.push.store'), ['endpoint' => $endpoint, 'keys' => self::KEYS])->assertNoContent();
        $this->assertSame($second->id, PushSubscription::query()->sole()->user_id);

        $this->actingAs($first)->deleteJson(route('communication.push.destroy'), ['endpoint' => $endpoint])->assertNoContent();
        $this->assertSame(1, PushSubscription::query()->count());
        $this->actingAs($second)->deleteJson(route('communication.push.destroy'), ['endpoint' => $endpoint])->assertNoContent();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_only_the_browsers_push_services_are_accepted(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil-fcm.googleapis.com.example.com/x', 'https://fcm.googleapis.com:8443/x', 'https://user@push.apple.com/x'] as $endpoint) {
            $this->postJson(route('communication.push.store'), ['endpoint' => $endpoint, 'keys' => self::KEYS])->assertJsonValidationErrors('endpoint');
        }

        $this->postJson(route('communication.push.store'), ['endpoint' => 'https://web.push.apple.com/x', 'keys' => self::KEYS])->assertNoContent();
    }

    public function test_a_message_goes_once_and_forgets_the_browsers_that_are_gone(): void
    {
        $user = User::factory()->create();
        $kept = PushSubscription::factory()->for($user)->create();
        $gone = PushSubscription::factory()->for($user)->create();
        $gateway = $this->gateway([$gone->endpoint_hash => PushGateway::GONE]);
        $message = new PushMessage(str_repeat('a', 60), str_repeat('b', 200), 'https://fevehan.com/', 'tag');

        $this->assertTrue(app(Notifier::class)->push('shipped', $user, $message, 'push:1'));
        $this->assertFalse(app(Notifier::class)->push('shipped', $user, $message, 'push:1'));
        $this->assertSame(40, mb_strlen($gateway->messages[0]->title));
        $this->assertSame(120, mb_strlen($gateway->messages[0]->body));
        $this->assertCount(1, $gateway->messages);
        $this->assertSame([$kept->id], PushSubscription::query()->pluck('id')->all());
        $this->assertSame('push', NotificationLog::query()->sole()->channel);
    }

    public function test_a_shipped_order_is_announced_beside_its_email(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        PushSubscription::factory()->for($user)->create();
        $gateway = $this->gateway();
        $order = Order::factory()->for($user)->create();

        app(SendShippingEmails::class)->handleOrderShipped(new OrderShipped($order));

        $this->assertSame('Siparişiniz yolda', $gateway->messages[0]->title);
        $this->assertSame(route('order-detail', $order), $gateway->messages[0]->url);
        $this->assertSame(['mail', 'push'], NotificationLog::query()->orderBy('channel')->pluck('channel')->all());
    }

    public function test_the_card_shows_only_with_the_keys(): void
    {
        $this->actingAs(User::factory()->create()->fresh());

        $this->get('/hesabim/iletisim-tercihleri/')->assertOk()->assertSee('data-push-key="public"', false);

        config(['webpush.private_key' => null]);
        $this->get('/hesabim/iletisim-tercihleri/')->assertOk()->assertDontSee('data-push', false);
    }

    /** @param  array<string, string>  $results  endpoint_hash => result; the rest are sent */
    private function gateway(array $results = []): object
    {
        $gateway = new class($results) implements PushGateway
        {
            /** @var list<PushMessage> */
            public array $messages = [];

            /** @param  array<string, string>  $results */
            public function __construct(private array $results) {}

            public function deliver(Collection $subscriptions, PushMessage $message): array
            {
                $this->messages[] = $message;

                return $subscriptions->mapWithKeys(fn (PushSubscription $row): array => [$row->endpoint_hash => $this->results[$row->endpoint_hash] ?? self::SENT])->all();
            }
        };
        $this->app->instance(PushGateway::class, $gateway);

        return $gateway;
    }
}
