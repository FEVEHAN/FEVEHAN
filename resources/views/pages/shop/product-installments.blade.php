{{--
    “Taksit Seçenekleri” in the product's details (pages_shop.py ›
    installments_block): the plans the product page lists (the single
    payment and up to six instalments, App\Domain\Product\ProductPage::
    installments), opened from the buy box's promise (#installments).
    $installments: [label, monthly, total] rows.
--}}
<x-accordion-item :title="__('Taksit Seçenekleri')" id="installments"><x-table :caption="__('Taksit Seçenekleri')" :columns="[__('Taksit'), __('Aylık'), __('Toplam')]" :rows="$installments" :numeric="[1, 2]" id="installment-table" /><p class="text-sm text-secondary">{{ __('Taksit seçenekleri kart programına göre değişir; ödeme adımında kartınıza göre gösterilir. Taksit sayısı yasal sınırlara bağlıdır; ticari kartlarda ve yurt dışında çıkarılmış kartlarda taksit yapılamaz.') }}</p></x-accordion-item>
