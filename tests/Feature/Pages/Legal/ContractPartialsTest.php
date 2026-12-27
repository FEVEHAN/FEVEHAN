<?php

namespace Tests\Feature\Pages\Legal;

use App\Domain\Cart\CartLine;
use App\Models\Page;

/**
 * The contracts read in place at checkout (pages_checkout.py ›
 * contract_dialog, sales_contract_dialog, membership_dialog): the
 * pre-information form and the distance sales agreement filled with the
 * order, the membership agreement in short.
 */
class ContractPartialsTest extends LegalPageTestCase
{
    public function test_the_pre_information_form_lists_the_order(): void
    {
        $lines = [
            new CartLine(
                id: 1, productId: 1, variantId: 1, name: 'Amber ve Sedir', url: null, variantLabel: 'Orta · 220 g', quantity: 2,
                unitPrice: 125000, compareAtPrice: null, stock: 10, addedPrice: null, onSale: false, giftWrap: false,
                isGiftCard: false, isPersonalized: false, subscriptionInterval: null, shape: null, tone: null, image: null,
            ),
            ['name' => 'Yeşil İncir', 'variant_name' => '100 ml', 'quantity' => 1, 'line_total' => 89000],
        ];

        $html = view('pages.legal.partials.pre-information-body', ['lines' => $lines, 'total' => 301500, 'shipping' => 0])->render();

        $this->assertStringContainsString('<p><strong>Satıcı:</strong> FEVEHAN AŞ, Moda Cad. No.: 1, Kadıköy / İstanbul, MERSİS 0000000000000000, 0850 000 00 00, info@fevehan.com</p>', $html);
        $this->assertStringContainsString('<p><strong>Ürünler:</strong> Amber ve Sedir, Orta · 220 g, 2 adet, '.money(250000).'; Yeşil İncir, 100 ml, 1 adet, '.money(89000).'.</p>', $html);
        $this->assertStringContainsString('<p><strong>Toplam:</strong> '.money(301500).' (KDV dâhil). Kargo ücretsiz. Havalede %3 indirim uygulanır; taksitli ödemede vade farkı, kapıda ödemede '.money(2990).' hizmet bedeli eklenir.</p>', $html);
        $this->assertStringContainsString('<p><strong>Cayma hakkı:</strong> Teslimden itibaren 14 gün içinde gerekçe göstermeden cayma hakkınız vardır. Ambalajı açılmış oda spreyleri ve kişiye özel ürünler hijyen ve kişiselleştirme nedeniyle cayma hakkı kapsamı dışındadır.</p>', $html);
        $this->assertStringNotContainsString('Taslak metin.', $html);
    }

    public function test_the_pre_information_form_states_a_shipping_fee_and_escapes_names(): void
    {
        $html = view('pages.legal.partials.pre-information-body', [
            'lines' => [['name' => '<b>Mum</b>', 'variant_name' => '', 'quantity' => 1, 'line_total' => 50000]],
            'total' => 57990,
            'shipping' => 7990,
        ])->render();

        $this->assertStringContainsString('&lt;b&gt;Mum&lt;/b&gt;, 1 adet, '.money(50000), $html);
        $this->assertStringContainsString('Kargo ücreti '.money(7990).'.', $html);
        $this->assertStringNotContainsString('<b>Mum</b>', $html);
    }

    public function test_the_draft_line_follows_the_version_of_the_text(): void
    {
        $html = view('pages.legal.partials.legal-body', ['total' => 301500])->render();

        $this->assertStringContainsString('<p><strong>Bedel ve ödeme:</strong> Toplam '.money(301500).' (KDV dâhil), seçilen ödeme yöntemiyle. Kart bilgileri ödeme kuruluşunda işlenir.</p>', $html);
        $this->assertStringContainsString('<p><strong>Cayma hakkı:</strong> Teslimden itibaren 14 gün; iade kargosu ücretsizdir. Bedel, cayma bildiriminiz bize ulaştıktan sonra en geç 14 gün içinde ödeme aracınıza iade edilir.</p>', $html);
        $this->assertStringNotContainsString('Taslak metin.', $html);

        Page::query()->where('key', 'legal')->update(['version' => '0.1']);

        $this->assertStringContainsString(
            '<p class="text-secondary">Taslak metin. Yayından önce hukuki kontrolden geçirilecektir.</p>',
            view('pages.legal.partials.legal-body', ['total' => 301500])->render(),
        );
    }

    public function test_the_membership_agreement_links_to_the_whole_text(): void
    {
        $html = view('pages.legal.partials.membership-agreement-body')->render();

        $this->assertStringContainsString('<p><strong>Hesap:</strong> Siparişinizle birlikte bu e-posta adına bir hesap açılır.', $html);
        $this->assertStringContainsString('<p><a href="'.route('membership-agreement').'">Sözleşmenin Tamamı</a></p>', $html);
    }
}
