@php
    /*
     * The distance sales agreement in short, with the order's total, read in
     * place at checkout (pages_checkout.py › sales_contract_dialog): the
     * parties, the subject, the price and payment, the right of withdrawal
     * and disputes. The full text is the page pages.legal.document (“legal”).
     *
     * Variables:
     * - total: the amount to pay, kuruş;
     * - draft (optional): the draft line; by default while the Page "legal"
     *   is below version 1.0.
     *
     * In a dialog (the body is the prose):
     *   <x-dialog id="sales-contract-dialog" :title="__('Mesafeli Satış Sözleşmesi')" wide>
     *     <x-slot:body class="prose prose--legal">@include('pages.legal.partials.legal-body', ['total' => $totals->total])</x-slot:body>
     *     <x-slot:footer><x-button variant="primary" command="close" commandfor="sales-contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
     *   </x-dialog>
     */
    $company = config('shop.company');
    $draft = $draft ?? ((float) (\App\Models\Page::query()->where('key', 'legal')->value('version') ?? 0) < 1);
@endphp
<p>{{ tagged(__('<0>Taraflar:</0> Satıcı :company (:address, MERSİS :mersis); alıcı, siparişi veren ve teslimat bilgilerini yazan kişidir.', ['company' => $company['legal'], 'address' => $company['address'], 'mersis' => $company['mersis']]), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Konu:</0> Ön bilgilendirme formunda yazan ürünlerin satışı ve teslimi. 6502 sayılı Kanun ve Mesafeli Sözleşmeler Yönetmeliği uygulanır.'), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Bedel ve ödeme:</0> Toplam :total (KDV dâhil), seçilen ödeme yöntemiyle. Kart bilgileri ödeme kuruluşunda işlenir.', ['total' => money((int) ($total ?? 0))]), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Cayma hakkı:</0> Teslimden itibaren 14 gün; iade kargosu ücretsizdir. Bedel, ürün bize ulaşınca, en geç iade bildiriminizden sonraki 14 gün içinde ödeme yönteminize iade edilir.'), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Uyuşmazlık:</0> Tüketici hakem heyetleri ve tüketici mahkemeleri yetkilidir.'), ['<strong>']) }}</p>
@if ($draft)
<p class="text-secondary">{{ __('Taslak metin. Yayından önce hukuki kontrolden geçirilecektir.') }}</p>
@endif
