<?php

namespace Tests\Feature\Pages\AccountMember;

use App\Enums\BillingType;
use App\Models\Address;
use PHPUnit\Framework\Attributes\Test;

class AddressesPageTest extends AccountMemberTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function validAddress(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'city_id' => 34,
            'district_id' => 1421,
            'neighborhood_id' => 40514,
            'address_line' => 'Fenerbahçe Cad. No.: 3 D.: 2',
            'phone_country' => 'TR',
            'phone' => '0532 123 45 67',
            'label' => 'Annemler',
            'delivery_note' => 'Zili çalışmıyor, arayın.',
            'billing_type' => 'individual',
        ], $overrides);
    }

    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('addresses'))->assertRedirect();
        $this->get(route('address-form'))->assertRedirect();
    }

    #[Test]
    public function the_address_book_lists_the_cards_in_turkish(): void
    {
        $response = $this->actingAs($this->elif)->get(route('addresses'))->assertOk();

        $this->assertTitle($response, 'Adreslerim');
        $response->assertSee('<ul class="address-grid" role="list">', false)
            ->assertSeeInOrder(['Ev', 'Varsayılan', 'Caferağa Mah. Moda Cad. No.: 12 D.: 4', 'İş', 'Varsayılan Yap'], false)
            ->assertSee('Yeni Adres Ekle')
            ->assertSee('id="ad-notes"', false)
            ->assertSee('Adresi silmek istiyor musunuz?')
            ->assertSee('“Ev” adresi hesabınızdan kaldırılır.')
            ->assertSee('id="delete-address-'.$this->elif->addresses()->where('title', 'Ev')->value('id').'"', false);
    }

    #[Test]
    public function the_address_book_opens_in_english(): void
    {
        $response = $this->actingAs($this->elif)->get(route('en.addresses'))->assertOk();

        $this->assertTitle($response, $this->english('Adreslerim'));
        $response->assertSee($this->english('Yeni Adres Ekle'));
    }

    #[Test]
    public function the_new_address_form_has_every_field(): void
    {
        $response = $this->actingAs($this->elif)->get(route('address-form'))->assertOk();

        $this->assertTitle($response, 'Yeni Adres');
        $response->assertSee('data-address data-address-endpoint="/adres"', false)
            ->assertSee('name="city_id"', false)
            ->assertSee('name="district_id"', false)
            ->assertSee('name="neighborhood_id"', false)
            ->assertSee('name="address_line"', false)
            ->assertSee('id="addr-phone"', false)
            ->assertSee('name="phone_country"', false)
            ->assertSee('name="label"', false)
            ->assertSee('name="delivery_note"', false)
            ->assertSee('name="is_default"', false)
            ->assertSee('name="is_billing"', false)
            ->assertSee('billing__type', false)
            ->assertSee('name="national_id"', false)
            ->assertSee('name="tax_number"', false)
            ->assertSee('Adresi Kaydet');

        $this->actingAs($this->elif)->get(route('en.address-form'))->assertOk()
            ->assertSee('data-address-endpoint="/en/address"', false);
    }

    #[Test]
    public function the_edit_form_is_filled_with_the_address(): void
    {
        $home = $this->elif->addresses()->where('title', 'Ev')->firstOrFail();

        $response = $this->actingAs($this->elif)->get(route('address-edit', $home))->assertOk();

        $this->assertTitle($response, 'Adres Düzenle');
        $response->assertSee('Moda Cad. No.: 12 D.: 4')
            ->assertSee('value="532 000 00 00"', false)
            ->assertSee('<option value="40512" selected translate="no" data-postal="34710">', false)
            ->assertSee('Adreslerim');
    }

    #[Test]
    public function a_new_address_is_saved_with_its_place_and_an_e164_number(): void
    {
        $this->actingAs($this->elif)
            ->post(route('addresses.store'), $this->validAddress())
            ->assertStatus(303)
            ->assertRedirect(route('addresses'))
            ->assertSessionHas('status');

        $address = $this->elif->addresses()->where('title', 'Annemler')->firstOrFail();

        $this->assertSame('+905321234567', $address->phone);
        $this->assertSame(40514, (int) $address->place_id);
        $this->assertSame('34726', $address->postal_code);
        $this->assertSame('Fenerbahçe Cad. No.: 3 D.: 2', $address->line);
        $this->assertSame('Zili çalışmıyor, arayın.', $address->delivery_note);
        $this->assertFalse($address->is_default);
    }

    #[Test]
    public function the_first_address_becomes_the_default(): void
    {
        $customer = $this->stranger();

        $this->actingAs($customer)->post(route('addresses.store'), $this->validAddress())->assertStatus(303);

        $address = $customer->addresses()->firstOrFail();
        $this->assertTrue($address->is_default);
        $this->assertTrue($address->is_billing_default);
    }

    #[Test]
    public function only_one_address_is_the_default(): void
    {
        $this->actingAs($this->elif)
            ->post(route('addresses.store'), $this->validAddress(['is_default' => 'on', 'is_billing' => 'on']))
            ->assertStatus(303);

        $this->assertSame(1, $this->elif->addresses()->where('is_default', true)->count());
        $this->assertSame(1, $this->elif->addresses()->where('is_billing_default', true)->count());
        $this->assertSame('Annemler', $this->elif->addresses()->where('is_default', true)->value('title'));

        $work = $this->elif->addresses()->where('title', 'İş')->firstOrFail();

        $this->actingAs($this->elif)
            ->post(route('addresses.default', $work), ['make_default' => $work->getKey()])
            ->assertStatus(303)
            ->assertRedirect(route('addresses'));

        $this->assertSame(1, $this->elif->addresses()->where('is_default', true)->count());
        $this->assertTrue($work->fresh()->is_default);
    }

    #[Test]
    public function the_form_refuses_what_is_missing_or_wrong(): void
    {
        $this->actingAs($this->elif)
            ->from(route('address-form'))
            ->post(route('addresses.store'), $this->validAddress([
                'first_name' => '',
                'district_id' => 1130,
                'phone' => '212 000 00 00',
                'address_line' => '',
            ]))
            ->assertRedirect(route('address-form'))
            ->assertSessionHasErrors(['first_name', 'district_id', 'phone', 'address_line']);

        $this->assertSame(2, $this->elif->addresses()->count());
    }

    #[Test]
    public function the_invoice_details_follow_the_billing_type(): void
    {
        $this->actingAs($this->elif)
            ->post(route('addresses.store'), $this->validAddress(['national_id' => '12345678901']))
            ->assertSessionHasErrors('national_id');

        $this->actingAs($this->elif)
            ->post(route('addresses.store'), $this->validAddress(['billing_type' => 'corporate']))
            ->assertSessionHasErrors(['company', 'tax_office', 'tax_number']);

        $this->actingAs($this->elif)
            ->post(route('addresses.store'), $this->validAddress(['billing_type' => 'corporate', 'company' => 'Demir Ltd.', 'tax_office' => 'Kadıköy', 'tax_number' => '1111111111']))
            ->assertSessionHasErrors('tax_number');

        $this->actingAs($this->elif)
            ->post(route('addresses.store'), $this->validAddress([
                'billing_type' => 'corporate',
                'company' => 'Demir Tasarım Ltd. Şti.',
                'tax_office' => 'Kadıköy',
                'tax_number' => '1234567890',
                'national_id' => '12345678901',
                'e_invoice' => '1',
            ]))
            ->assertSessionHasNoErrors()
            ->assertStatus(303);

        $address = $this->elif->addresses()->where('title', 'Annemler')->firstOrFail();
        $this->assertSame(BillingType::Corporate, $address->billing_type);
        $this->assertSame('1234567890', $address->tax_number);
        $this->assertNull($address->national_id);
        $this->assertTrue($address->e_invoice);
    }

    #[Test]
    public function a_box_unticked_in_a_refused_form_stays_unticked(): void
    {
        $customer = $this->stranger();
        $form = $this->validAddress(['first_name' => '']);

        $html = $this->actingAs($customer)->from(route('address-form'))->followingRedirects()
            ->post(route('addresses.store'), $form)->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="is_default"[^>]* checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="is_billing"[^>]* checked/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="is_default"[^>]* checked/', $this->get(route('address-form'))->getContent());
    }

    #[Test]
    public function an_address_is_changed(): void
    {
        $work = $this->elif->addresses()->where('title', 'İş')->firstOrFail();

        $this->actingAs($this->elif)
            ->put(route('addresses.update', $work), $this->validAddress(['label' => 'Ofis', 'neighborhood_id' => 40512]))
            ->assertStatus(303)
            ->assertRedirect(route('addresses'));

        $work->refresh();
        $this->assertSame('Ofis', $work->title);
        $this->assertSame('34710', $work->postal_code);
        $this->assertFalse($work->is_default);
    }

    #[Test]
    public function deleting_the_default_makes_another_the_default(): void
    {
        $home = $this->elif->addresses()->where('title', 'Ev')->firstOrFail();

        $this->actingAs($this->elif)
            ->delete(route('addresses.destroy', $home), ['delete' => $home->getKey()])
            ->assertStatus(303)
            ->assertRedirect(route('addresses'));

        $this->assertModelMissing($home);
        $this->assertSame('İş', $this->elif->addresses()->where('is_default', true)->value('title'));
    }

    #[Test]
    public function someone_elses_address_is_not_found(): void
    {
        $home = $this->elif->addresses()->where('title', 'Ev')->firstOrFail();
        $stranger = $this->stranger();

        $this->actingAs($stranger)->get(route('address-edit', $home))->assertNotFound();
        $this->actingAs($stranger)->put(route('addresses.update', $home), $this->validAddress())->assertNotFound();
        $this->actingAs($stranger)->delete(route('addresses.destroy', $home))->assertNotFound();
        $this->actingAs($stranger)->post(route('addresses.default', $home))->assertNotFound();

        $this->assertModelExists($home);
        $this->assertSame('Moda Cad. No.: 12 D.: 4', Address::query()->find($home->getKey())->line);
    }
}
