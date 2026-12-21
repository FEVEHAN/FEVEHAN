@php
    /*
     * The membership agreement in short, for a guest whose order opens an
     * account, read in place at checkout (pages_checkout.py ›
     * membership_dialog): the account, what it is for, closing it, and a
     * link to the whole agreement (pages.legal.document, “membership-agreement”).
     *
     * Variables:
     * - draft (optional): the draft line; by default while the Page
     *   "membership-agreement" is below version 1.0.
     *
     * In a dialog (the body is the prose):
     *   <x-dialog id="membership-dialog" :title="__('Üyelik Sözleşmesi')" wide>
     *     <x-slot:body class="prose prose--legal">@include('pages.legal.partials.membership-agreement-body')</x-slot:body>
     *     <x-slot:footer><x-button variant="primary" command="close" commandfor="membership-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
     *   </x-dialog>
     */
    $draft = $draft ?? ((float) (\App\Models\Page::query()->where('key', 'membership-agreement')->value('version') ?? 0) < 1);
@endphp
<p>{{ tagged(__('<0>Hesap:</0> Siparişinizle birlikte bu e-posta adına bir hesap açılır. Şifreyi siz belirlersiniz; bağlantı e-posta ve SMS ile gelir, 7 gün geçerlidir.'), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Ne için:</0> Sipariş ve iade takibi, faturalar, kayıtlı adres ve puan. Kampanya iletisi yalnız ayrı onayınızla gönderilir.'), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Kapatma:</0> Hesabınızı istediğiniz an Hesap Bilgilerim sayfasından silersiniz; yasal saklama süresi olan kayıtlar süre sonuna kadar saklanır.'), ['<strong>']) }}</p>
<p><a href="{{ route('membership-agreement') }}">{{ __('Sözleşmenin Tamamı') }}</a></p>
@if ($draft)
<p class="text-secondary">{{ __('Taslak metin. Yayından önce hukuki kontrolden geçirilecektir.') }}</p>
@endif
