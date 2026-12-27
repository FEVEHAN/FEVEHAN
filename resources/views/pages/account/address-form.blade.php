{{--
    Adres formu (pages_account.address_form): a new address or one being
    changed, full width. Who receives and where (x-address-fields with plain
    names: province › district › neighbourhood from the address data, the
    postal code with the neighbourhood), the mobile number in one box with
    its country, the title and the courier's note, the default and billing
    choices, then the invoice details for when this is the billing address
    (individual: optional T.C. kimlik no.; corporate: company, tax office,
    tax number; CSS :has() opens the right one).
--}}
@php
    $editing = $address !== null;
    $pageTitle = $editing ? __('Adres Düzenle') : __('Yeni Adres');
    $fields = $editing ? $address : ['first_name' => $defaults['first_name'], 'last_name' => $defaults['last_name']];
    $billingType = old('billing_type', $address?->billing_type?->value ?? 'individual') === 'corporate' ? 'corporate' : 'individual';
@endphp
<x-layouts.account :title="$pageTitle" current="addresses" :description="$editing ? __('Değişiklik yeni siparişlerde geçerli olur; verilmiş siparişin adresi değişmez.') : __('Teslimat ve fatura için yeni bir adres; ödeme adımında seçili gelir.')">
              <form class="form" action="{{ $editing ? route('addresses.update', $address) : route('addresses.store') }}" method="post">
                @csrf
@if ($editing)
                @method('PUT')
@endif
                <x-error-summary :title="__('Adres Kaydedilemedi')" :errors="$errors->get('form')" />
                <x-settings-section :title="__('Teslimat Adresi')" id="af-where" :text="__('Alıcının adı ve açık adres. Mahalleyi seçince posta kodu kendiliğinden gelir.')">
                  <x-address-fields prefix="addr" :address="$fields" />
                </x-settings-section>
                <x-settings-section :title="__('Telefon')" id="af-phone" :text="__('Kurye teslimattan önce bu numarayı arar; kargo SMS’leri de buraya gelir.')">
                  <x-field :label="__('Cep Telefonu')" id="addr-phone" name="phone" required><x-phone-input id="addr-phone" name="phone" :value="old('phone', $defaults['phone'])" :country="old('phone_country', $defaults['phone_country'])" :error="$errors->first('phone')" required /></x-field>
                </x-settings-section>
                <x-settings-section :title="__('Adres Tercihleri')" id="af-more" :text="__('Kendi kullanımınız için; faturada ve kargoda görünmez.')">
                  <div class="form-row">
                    <x-field :label="__('Adres Başlığı')" id="addr-title" name="label" :value="old('label', $address?->title)" :hint="__('Örnek: Ev, İş, Annem')" maxlength="40" optional />
                    <x-field :label="__('Teslimat Notu')" id="addr-note" name="delivery_note" :value="old('delivery_note', $address?->delivery_note)" :placeholder="__('Örnek: Zili çalışmıyor, arayın.')" :hint="__('Kuryeye iletilir.')" maxlength="120" optional />
                  </div>
                  <div class="choice-list"><x-choice :label="__('Varsayılan teslimat adresim olsun.')" name="is_default" :checked="$defaults['is_default']" sent-with="first_name" /><x-choice :label="__('Fatura adresim de bu olsun.')" name="is_billing" :checked="$defaults['is_billing']" sent-with="first_name" /></div>
                </x-settings-section>
                <x-settings-section class="billing" :title="__('Fatura Bilgileri')" id="af-billing" :text="__('Bu adrese fatura kesildiğinde kullanılır. Bireysel faturada kimlik numarası isteğe bağlıdır.')">
                  <x-segmented name="billing_type" :options="['individual' => __('Bireysel'), 'corporate' => __('Kurumsal')]" :value="$billingType" :legend="__('Fatura Türü')" hide-legend input-class="billing__type" />
                  <div class="billing__individual">
                    <x-field :label="__('T.C. Kimlik Numarası')" id="addr-national-id" name="national_id" :tip="__('e-Arşiv Fatura için. Boş bırakırsanız fatura :number ile kesilir.', ['number' => config('shop.end_consumer_national_id')])" optional><x-input id="addr-national-id" name="national_id" :value="old('national_id', $address?->national_id)" inputmode="numeric" maxlength="11" pattern="[0-9]{11}" data-validate="national-id" /></x-field>
                  </div>
                  <div class="billing__corporate">
                    <x-field :label="__('Firma Unvanı')" id="addr-company" name="company"><x-input id="addr-company" name="company" :value="old('company', $address?->company)" autocomplete="organization" maxlength="150" data-required-if="billing_type=corporate" /></x-field>
                    <div class="form-row">
                      <x-field :label="__('Vergi Dairesi')" id="addr-tax-office" name="tax_office"><x-input id="addr-tax-office" name="tax_office" :value="old('tax_office', $address?->tax_office)" maxlength="80" data-required-if="billing_type=corporate" /></x-field>
                      <x-field :label="__('Vergi Numarası')" id="addr-tax-number" name="tax_number" :tip="__('10 hane. Şahıs şirketinde 11 haneli T.C. kimlik numarası.')"><x-input id="addr-tax-number" name="tax_number" :value="old('tax_number', $address?->tax_number)" inputmode="numeric" maxlength="11" pattern="[0-9]{10,11}" data-required-if="billing_type=corporate" data-validate="tax-id" /></x-field>
                    </div>
                    <x-choice :label="__('e-Fatura mükellefiyim.')" name="e_invoice" :checked="(bool) $address?->e_invoice" sent-with="first_name" :tip="__('Faturanız GİB üzerinden e-Fatura olarak kesilir.')" />
                  </div>
                </x-settings-section>
                <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Adresi Kaydet') }}</x-button><x-button variant="tertiary" :href="route('addresses')">{{ __('Vazgeç') }}</x-button></div>
              </form>
</x-layouts.account>
