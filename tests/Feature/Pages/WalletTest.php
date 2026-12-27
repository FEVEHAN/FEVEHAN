<?php

namespace Tests\Feature\Pages;

use App\Domain\Settings\ShopSettings;
use App\Domain\Wallet\AppleWallet;
use App\Domain\Wallet\GoogleWallet;
use App\Domain\Wallet\WalletCard;
use App\Models\GiftCard;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function googleKeys(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $file = storage_path('framework/testing/wallet-google.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode(['client_email' => 'wallet@ornek.iam.gserviceaccount.com', 'private_key_id' => 'k1', 'private_key' => $pem]));
        config(['wallet.google.issuer_id' => '3388000000001', 'wallet.google.service_account' => $file]);
    }

    public function test_without_keys_no_button_shows_and_the_address_is_closed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('points'))->assertOk()->assertDontSee('Cüzdan’a Ekle');
        $this->actingAs($user)->get(route('wallet.loyalty', 'apple'))->assertNotFound();
        $this->actingAs($user)->get(route('wallet.loyalty', 'google'))->assertNotFound();
        $this->assertFalse(app(AppleWallet::class)->available());
        $this->assertFalse(app(GoogleWallet::class)->available());
    }

    public function test_a_member_with_google_keys_is_sent_to_a_signed_save_link(): void
    {
        $this->googleKeys();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('points'))->assertSee('Google Cüzdan’a Ekle')->assertDontSee('Apple Cüzdan’a Ekle');

        $location = $this->actingAs($user)->get(route('wallet.loyalty', 'google'))->assertRedirectContains('https://pay.google.com/gp/v/save/')->headers->get('Location');
        [$header, $claims, $signature] = explode('.', substr((string) $location, strlen('https://pay.google.com/gp/v/save/')));
        $payload = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

        $this->assertSame('RS256', json_decode(base64_decode(strtr($header, '-_', '+/')), true)['alg']);
        $this->assertNotSame('', $signature);
        $this->assertSame('savetowallet', $payload['typ']);
        $this->assertSame('3388000000001.loyalty', $payload['payload']['genericClasses'][0]['id']);
        $this->assertStringNotContainsString($user->email, (string) json_encode($payload));
    }

    public function test_a_gift_card_needs_its_signed_link(): void
    {
        $this->googleKeys();
        $card = GiftCard::factory()->create();

        $this->get(route('wallet.gift-card', ['wallet' => 'google', 't' => $card->token]))->assertForbidden();

        $link = URL::signedRoute('wallet.gift-card', ['wallet' => 'google', 't' => $card->token]);
        $this->get($link)->assertRedirectContains('https://pay.google.com/gp/v/save/');

        $card->update(['balance' => 0]);
        $this->get($link)->assertNotFound();
    }

    public function test_the_card_carries_the_value_and_no_contact_details(): void
    {
        $card = GiftCard::factory()->create(['balance' => 50000, 'initial_amount' => 50000, 'recipient_email' => 'alici@fevehan.com']);

        $wallet = WalletCard::giftCard($card);

        $this->assertSame($card->code, $wallet->barcode);
        $this->assertSame(money(50000), $wallet->value);
        $this->assertStringNotContainsString('alici@fevehan.com', (string) json_encode($wallet));
    }

    public function test_a_service_that_is_down_says_so_at_checkout_only_while_it_is(): void
    {
        $this->get(route('home'))->assertOk();

        Setting::put('status', ['services' => ['payment' => ['state' => 'warning']]]);
        ShopSettings::apply();

        $this->blade('<x-outage-notice service="payment" />')->assertSee('Kartla Ödeme Şu An Gecikebilir')->assertSee('Sistem Durumunu Gör');

        Setting::put('status', ['services' => ['payment' => ['state' => 'success']]]);

        $this->blade('<x-outage-notice service="payment" />')->assertDontSee('Kartla Ödeme');
    }
}
