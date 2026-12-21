@extends('pages.legal.document')
@php
    /*
     * Information society services (pages_legal.py › information_society;
     * TTK 1524, Bilgi Toplumu Hizmetleri Hakkında Yönetmelik; decisions
     * 0070, 0093): the company's registry and official contact details,
     * linked from every page's footer. The details are config('shop.company'),
     * the one place every page and e-mail reads them from, so this text is
     * written here rather than taken from the Page body; the Page gives the
     * title, description, lead, version and history. The numbers people copy
     * into an invoice or a petition (MERSİS, tax number, KEP) have a copy
     * button; phone and e-mail are links.
     */
    $company = config('shop.company');
    $sections = [
        ['title' => __('Kimlik ve Sicil'), 'id' => 'm1'],
        ['title' => __('Resmî İletişim'), 'id' => 'm2'],
        ['title' => __('Yasal Yayınlar'), 'id' => 'm3'],
        ['title' => __('Bu Bilgiler Neden Burada'), 'id' => 'm4'],
    ];
    /* [label, value, copy button label (null: plain text)] */
    $identity = [
        [__('Ticaret Unvanı'), $company['legal'], null, false],
        [__('MERSİS Numarası'), $company['mersis'], __('MERSİS numarasını kopyala'), false],
        [__('Ticaret Sicili'), \App\Domain\Settings\ShopSettings::companyText('registry'), null, false],
        [__('Vergi Dairesi ve Numarası'), \App\Domain\Settings\ShopSettings::companyText('tax'), __('Vergi bilgisini kopyala'), true],
        [__('Taahhüt Edilen ve Ödenen Sermaye'), \App\Domain\Settings\ShopSettings::companyText('capital'), null, false],
        [__('Yönetim'), \App\Domain\Settings\ShopSettings::companyText('board'), null, false],
        [__('Meslek Odası'), __('İstanbul Ticaret Odası'), null, false],
        [__('Elektronik Ticaret Bilgi Sistemi'), \App\Domain\Settings\ShopSettings::companyText('etbis'), null, false],
    ];
    $phone = str_replace(' ', "\u{00A0}", $company['phone']);
@endphp
@section('prose')
<h2 id="m1">1. {{ $sections[0]['title'] }}</h2>
<x-table :caption="__('Kimlik ve Sicil Bilgileri')" id="is-identity"><tbody>@foreach ($identity as [$label, $value, $copyLabel, $words])<tr><th scope="row">{{ $label }}</th><td>@if ($copyLabel)<span class="cluster cluster--xs cluster--nowrap">@if ($words ?? false)<span>{{ $value }}</span>@else<span translate="no">{{ $value }}</span>@endif<x-button variant="tertiary" size="sm" icon-start="copy" class="js-only" :data-copy="$value" :aria-label="$copyLabel">{{ __('Kopyala') }}</x-button></span>@else{{ $value }}@endif</td></tr>@endforeach</tbody></x-table>
<h2 id="m2">2. {{ $sections[1]['title'] }}</h2>
<x-table :caption="__('Resmî İletişim Bilgileri')" id="is-contact"><tbody><tr><th scope="row">{{ __('Merkez Adresi') }}</th><td>{{ $company['address'] }}</td></tr><tr><th scope="row">{{ __('Telefon') }}</th><td><a href="tel:{{ $company['phone_e164'] }}">{{ $phone }}</a></td></tr><tr><th scope="row">{{ __('E-posta') }}</th><td><a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></td></tr><tr><th scope="row">{{ __('KEP Adresi') }}</th><td><span class="cluster cluster--xs cluster--nowrap"><span translate="no">{{ $company['kep'] }}</span><x-button variant="tertiary" size="sm" icon-start="copy" class="js-only" :data-copy="$company['kep']" :aria-label="__('KEP adresini kopyala')">{{ __('Kopyala') }}</x-button></span></td></tr></tbody></x-table>
<p>{{ tagged(__('Resmî yazışma ve tebligat için KEP adresimizi kullanın; sipariş ve iade soruları için <0>iletişim sayfasındaki</0> kanallar daha hızlı yanıt verir.'), ['<a href="'.e(route('contact')).'">']) }}</p>
<h2 id="m3">3. {{ $sections[2]['title'] }}</h2>
<p>{{ __('Genel kurul toplantılarına ilişkin duyurular, denetçi raporları ve kanunen ilan edilmesi gereken diğer belgeler burada yayımlanır ve en az 5 yıl erişilebilir kalır.') }}</p>
<x-table :caption="__('Yasal Yayınlar')" :columns="[__('Belge'), __('Yayın Tarihi'), __('Biçim')]" :rows="[[__('2025 Yılı Olağan Genel Kurul Toplantı Tutanağı'), __('Yayına girişte eklenecek'), 'PDF']]" id="is-filings" />
<h2 id="m4">4. {{ $sections[3]['title'] }}</h2>
<p>{{ __('6102 sayılı Türk Ticaret Kanunu’nun 1524. maddesi ve Bilgi Toplumu Hizmetleri Hakkında Yönetmelik gereğince internet sitesi olan sermaye şirketleri bu bilgileri yayımlar. Sicil kayıtlarındaki değişiklikler bu sayfaya 7 gün içinde işlenir.') }}</p>
@endsection
