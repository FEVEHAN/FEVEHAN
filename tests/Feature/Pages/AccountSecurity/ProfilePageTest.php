<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\DataExports;
use App\Events\DataExportRequested;
use App\Events\EmailChanged;
use App\Events\EmailVerificationRequested;
use App\Events\PasswordChanged;
use App\Jobs\BuildDataExport;
use App\Models\Address;
use App\Models\DataExport;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use ZipArchive;

/**
 * Hesap Bilgilerim: the details form, the password form, the KVKK data
 * copy (asked, built, downloaded through its signed link).
 */
class ProfilePageTest extends AccountSecurityTestCase
{
    #[Test]
    public function the_turkish_page_shows_the_customers_details(): void
    {
        $user = $this->customer(['birth_date' => '1992-10-09', 'password_changed_at' => now()->subMonths(3)]);

        $response = $this->actingAs($user)->get('/hesabim/bilgilerim/')->assertOk();

        $this->assertTitle($response, 'Hesap Bilgilerim');
        $response
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('action="'.route('profile.update').'"', false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('value="Elif Demir"', false)
            ->assertSee('value="1992-10-09"', false)
            ->assertSee('value="532 000 00 00"', false)
            ->assertSee('<span class="field__hint" id="pf-email-hint">Doğrulandı.</span>', false)
            ->assertSee('Son değişiklik 3 ay önce.', false)
            ->assertSee('name="current_password"', false)
            ->assertSee('action="'.route('account-security.password').'"', false)
            ->assertSee('action="'.route('data-export.store').'"', false)
            ->assertSee('href="'.route('delete-account').'"', false);
    }

    #[Test]
    public function the_english_page_renders(): void
    {
        $response = $this->actingAs($this->customer())->get('/en/account/profile/')->assertOk();

        $this->assertTitle($response, 'My Account Details');
        $response->assertSee('Personal Details')->assertSee('Request a Copy of Your Data');
    }

    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/hesabim/bilgilerim/')->assertRedirect(route('login'));
    }

    #[Test]
    public function an_english_guest_is_sent_to_the_english_sign_in(): void
    {
        $this->get('/en/account/profile/')->assertRedirect(url('/en/login/'));
    }

    #[Test]
    public function an_account_without_a_password_sets_its_first_one(): void
    {
        Event::fake([PasswordChanged::class]);
        $user = $this->customer(['password' => null]);

        $this->actingAs($user)->get('/hesabim/bilgilerim/')
            ->assertOk()
            ->assertDontSee('name="current_password"', false)
            ->assertSee('Şifremi Kaydet');

        $this->actingAs($user)->post(route('account-security.password'), ['password' => 'akşamları mum yakarım'])
            ->assertStatus(303)
            ->assertRedirect(route('profile').'#pf-pw');

        $this->assertTrue(Hash::check('akşamları mum yakarım', (string) $user->fresh()->password));
        Event::assertDispatched(PasswordChanged::class);
    }

    #[Test]
    public function the_details_are_saved(): void
    {
        Event::fake([EmailChanged::class, EmailVerificationRequested::class]);
        $user = $this->customer();

        $this->actingAs($user)->withSession(['recent_login_at' => time()])->put(route('profile.update'), [
            'name' => 'Elif Su  Demir',
            'birth_date' => '1990-05-04',
            'email' => 'elif.demir@fevehan.com',
            'phone_country' => 'TR',
            'phone' => '0532 111 22 33',
        ])->assertStatus(303)->assertRedirect(route('profile'))->assertSessionHas('status');

        $user->refresh();
        $this->assertSame('Elif Su', $user->first_name);
        $this->assertSame('Demir', $user->last_name);
        $this->assertSame('+905321112233', $user->phone);
        $this->assertSame('1990-05-04', $user->birth_date->toDateString());
        $this->assertNotNull($user->email_verified_at);
        Event::assertNotDispatched(EmailChanged::class);
    }

    #[Test]
    public function a_new_email_asks_for_the_password_again_after_five_minutes(): void
    {
        Event::fake([EmailChanged::class, EmailVerificationRequested::class]);
        $user = $this->customer();
        $old = $user->email;

        $this->actingAs($user)->withSession(['recent_login_at' => now()->subMinutes(6)->getTimestamp()])->put(route('profile.update'), [
            'name' => 'Elif Demir',
            'email' => 'yeni@fevehan.com',
            'phone_country' => 'TR',
            'phone' => '',
        ])->assertStatus(303)->assertRedirect(route('password.confirm'));

        $this->assertSame($old, $user->refresh()->email);
        Event::assertNotDispatched(EmailChanged::class);

        $this->post(route('password.confirm.store'), ['password' => 'yanlis'])->assertSessionHasErrors('password');
        $this->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('profile'))
            ->assertSessionHas('_old_input.email', 'yeni@fevehan.com');
    }

    #[Test]
    public function a_new_email_is_verified_again(): void
    {
        Event::fake([EmailChanged::class, EmailVerificationRequested::class]);
        $user = $this->customer();

        $this->actingAs($user)->withSession(['recent_login_at' => time()])->put(route('profile.update'), [
            'name' => 'Elif Demir',
            'email' => 'Elif@Example.com',
            'phone_country' => 'TR',
            'phone' => '',
        ])->assertStatus(303);

        $user->refresh();
        $this->assertSame('elif@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->phone);
        Event::assertDispatched(EmailChanged::class, fn (EmailChanged $event): bool => $event->oldEmail === 'elif.demir@fevehan.com');
        Event::assertDispatched(EmailVerificationRequested::class);
    }

    #[Test]
    public function wrong_details_are_refused(): void
    {
        User::factory()->create(['email' => 'taken@fevehan.com']);
        $user = $this->customer();

        $this->actingAs($user)->from(route('profile'))->put(route('profile.update'), [
            'name' => 'Elif',
            'birth_date' => now()->subYears(10)->toDateString(),
            'email' => 'taken@fevehan.com',
            'phone_country' => 'TR',
            'phone' => '212 000 00 00',
        ])->assertRedirect(route('profile'))
            ->assertSessionHasErrors(['name', 'birth_date', 'email', 'phone']);

        $this->assertSame('elif.demir@fevehan.com', $user->fresh()->email);
    }

    #[Test]
    public function the_password_is_changed(): void
    {
        Event::fake([PasswordChanged::class]);
        $user = $this->customer();

        $this->actingAs($user)->post(route('account-security.password'), [
            'current_password' => 'password',
            'password' => 'yeni bir uzun şifre',
            'logout_other_devices' => 'on',
        ])->assertStatus(303)->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(Hash::check('yeni bir uzun şifre', (string) $user->password));
        $this->assertNotNull($user->password_changed_at);
        Event::assertDispatched(PasswordChanged::class);
    }

    #[Test]
    public function a_wrong_current_password_keeps_the_old_one(): void
    {
        Event::fake([PasswordChanged::class]);
        $user = $this->customer();

        $this->actingAs($user)->from(route('profile'))->post(route('account-security.password'), [
            'current_password' => 'yanlış',
            'password' => 'kısa',
        ])->assertSessionHasErrors(['current_password', 'password']);

        $this->assertTrue(Hash::check('password', (string) $user->fresh()->password));
        Event::assertNotDispatched(PasswordChanged::class);
    }

    #[Test]
    public function a_data_copy_is_asked_for(): void
    {
        Queue::fake();
        $user = $this->customer();

        $this->actingAs($user)->post(route('data-export.store'))
            ->assertStatus(303)
            ->assertRedirect(route('profile').'#pf-data');

        $this->assertSame(1, $user->dataExports()->count());
        Queue::assertPushed(BuildDataExport::class);

        $this->actingAs($user)->get('/hesabim/bilgilerim/')->assertSee('Kopyanız hazırlanıyor', false);
    }

    #[Test]
    public function the_data_copy_holds_the_identity_number_the_customer_gave(): void
    {
        Storage::fake(DataExports::DISK);
        Event::fake([DataExportRequested::class]);
        $user = $this->customer();
        Address::factory()->for($user)->create(['national_id' => '10000000146']);
        Order::factory()->for($user)->create(['national_id' => '10000000146']);
        $export = $user->dataExports()->create(['token' => str_repeat('b', 48)]);

        app(DataExports::class)->build($export);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk(DataExports::DISK)->path($export->refresh()->path)));
        $copy = json_decode((string) $zip->getFromName('account.json'), true);
        $zip->close();

        $this->assertSame('10000000146', $copy['addresses'][0]['national_id']);
        $this->assertSame('10000000146', $copy['orders'][0]['national_id']);
    }

    #[Test]
    public function a_ready_copy_downloads_through_its_signed_link_only_for_its_owner(): void
    {
        Storage::fake(DataExports::DISK);
        Event::fake([DataExportRequested::class]);
        $user = $this->customer();
        $export = $user->dataExports()->create(['token' => str_repeat('a', 48)]);

        app(DataExports::class)->build($export);
        $export->refresh();

        $this->assertTrue($export->isReady());
        Event::assertDispatched(DataExportRequested::class);
        $link = AuthLinks::dataExport($export);

        $this->actingAs($user)->get($link)
            ->assertOk()
            ->assertHeader('content-disposition');
        $this->assertNotNull($export->fresh()->downloaded_at);

        $this->actingAs($user)->get($link.'x')->assertForbidden();
        $this->actingAs(User::factory()->create())->get($link)->assertNotFound();
        $this->assertInstanceOf(DataExport::class, DataExports::latestReady($user));
    }
}
