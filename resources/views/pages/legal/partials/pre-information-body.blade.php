@php
    /*
     * The pre-information form filled with the order, read in place at
     * checkout (pages_checkout.py › contract_dialog; decision 0105): the
     * seller, the products with their quantities and amounts, the total
     * with shipping, the payment terms, delivery and the right of
     * withdrawal. The full text is the page pages.legal.pre-information.
     *
     * Variables:
     * - lines: the cart lines (App\Domain\Cart\CartLine: name, variantLabel,
     *   quantity, total()) or the order's items (App\Models\OrderItem: name,
     *   variant_name, quantity, line_total);
     * - total: the amount to pay, kuruş; shipping: the shipping fee, kuruş
     *   (0: free);
     * - added (optional): one product added to a paid order (decision
     *   0163): it comes in that order's box and is paid by card at once;
     * - draft (optional): the draft line; by default while the Page
     *   "pre-information" is below version 1.0.
     *
     * In a dialog (the body is the prose):
     *   <x-dialog id="contract-dialog" :title="__('Ön Bilgilendirme Formu')" wide>
     *     <x-slot:body class="prose prose--legal">@include('pages.legal.partials.pre-information-body', ['lines' => $cart->lines, 'total' => $totals->total, 'shipping' => $totals->shipping])</x-slot:body>
     *     <x-slot:footer><x-button variant="primary" command="close" commandfor="contract-dialog">{{ __('Kapat') }}</x-button></x-slot:footer>
     *   </x-dialog>
     */
    $company = config('shop.company');
    $shipping = (int) ($shipping ?? 0);
    $draft = $draft ?? ((float) (\App\Models\Page::query()->where('key', 'pre-information')->value('version') ?? 0) < 1);
    $products = collect($lines ?? [])->map(function (mixed $line): string {
        $variant = (string) (data_get($line, 'variantLabel') ?? data_get($line, 'variant_name') ?? '');
        $amount = is_object($line) && method_exists($line, 'total') ? $line->total() : (int) data_get($line, 'line_total', 0);
        $values = ['name' => (string) data_get($line, 'name'), 'variant' => $variant, 'count' => (int) data_get($line, 'quantity', 1), 'amount' => money($amount)];

        return $variant !== '' ? __(':name, :variant, :count adet, :amount', $values) : __(':name, :count adet, :amount', $values);
    })->implode('; ');
    $terms = [
        'total' => money((int) ($total ?? 0)),
        'shipping' => money($shipping),
        'rate' => percent(config('shop.transfer_rate')),
        'fee' => money(config('shop.cod_fee')),
    ];
@endphp
<p>{{ tagged(__('<0>Satıcı:</0> :company, :address, MERSİS :mersis, :phone, :email', ['company' => $company['legal'], 'address' => $company['address'], 'mersis' => $company['mersis'], 'phone' => $company['phone'], 'email' => $company['email']]), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Ürünler:</0> :products.', ['products' => $products]), ['<strong>']) }}</p>
<p>{{ tagged(match (true) {
    (bool) ($added ?? false) => __('<0>Toplam:</0> :total (KDV dâhil), kartla tek çekim. Kargo ücretsiz.', $terms),
    $shipping === 0 => __('<0>Toplam:</0> :total (KDV dâhil). Kargo ücretsiz. Havalede :rate indirim uygulanır; taksitli ödemede vade farkı, kapıda ödemede :fee hizmet bedeli eklenir.', $terms),
    default => __('<0>Toplam:</0> :total (KDV dâhil). Kargo ücreti :shipping. Havalede :rate indirim uygulanır; taksitli ödemede vade farkı, kapıda ödemede :fee hizmet bedeli eklenir.', $terms),
}, ['<strong>']) }}</p>
<p>{{ tagged(($added ?? false)
    ? __('<0>Teslimat:</0> Siparişinizle aynı kutuda, en geç 30 gün içinde.')
    : __('<0>Teslimat:</0> Seçtiğiniz kargo firmasıyla, en geç 30 gün içinde.'), ['<strong>']) }}</p>
<p>{{ tagged(__('<0>Cayma hakkı:</0> Teslimden itibaren 14 gün içinde gerekçe göstermeden cayma hakkınız vardır. Ambalajı açılmış oda spreyleri ve kişiye özel ürünler hijyen ve kişiselleştirme nedeniyle cayma hakkı kapsamı dışındadır.'), ['<strong>']) }}</p>
@if ($draft)
<p class="text-secondary">{{ __('Taslak metin. Yayından önce hukuki kontrolden geçirilecektir.') }}</p>
@endif
