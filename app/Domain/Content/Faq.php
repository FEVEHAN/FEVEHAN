<?php

namespace App\Domain\Content;

use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * The frequently asked questions (pages_content.py › FAQ, FAQ_ICONS): one
 * source for the FAQ page, the help centre's “En Çok Sorulanlar”, the
 * FAQPage JSON-LD and the shopping assistant's answers. Numbers come from
 * config('shop.*') and config('loyalty.*'); answers may carry a link.
 */
final class Faq
{
    /** The setting the panel saves its questions in. */
    public const SETTING = 'faq';

    /**
     * The groups in page order: key, anchor id (faq-0 …), icon, title and
     * the questions with their answers (HtmlString) and plain text.
     *
     * @return Collection<int, array{key: string, id: string, icon: string, title: string, items: list<array{question: string, answer: HtmlString, text: string}>}>
     */
    public function groups(): Collection
    {
        return $this->shape($this->stored() ?? $this->defaults());
    }

    /**
     * The panel's questions (setting "faq": groups of {key, icon, title,
     * items of {question, answer}}, every text as {tr, en}) in the page's
     * language, or null while none are saved.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: string}>}>|null
     */
    private function stored(): ?array
    {
        $stored = Setting::get(self::SETTING);

        if (! is_array($stored) || $stored === []) {
            return null;
        }

        $locale = app()->getLocale();
        $text = fn (mixed $value): string => is_array($value) ? (string) (($value[$locale] ?? null) ?: ($value['tr'] ?? '')) : (string) $value;

        return collect($stored)
            ->filter(fn (mixed $group): bool => is_array($group) && filled($group['items'] ?? null))
            ->map(fn (array $group, int $index): array => [
                (string) ($group['key'] ?? 'group-'.$index),
                (string) ($group['icon'] ?? 'help'),
                $text($group['title'] ?? ''),
                collect((array) $group['items'])
                    ->filter(fn (mixed $item): bool => is_array($item) && filled($text($item['question'] ?? '')))
                    ->map(fn (array $item): array => [$text($item['question']), app(HtmlSanitizer::class)->clean($text($item['answer'] ?? ''))])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The built-in questions in the current language, for the panel to start from.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: string|HtmlString}>}>
     */
    public function defaults(): array
    {
        return [
            ['order', 'truck', __('Sipariş ve Kargo'), [
                [__('Siparişim ne zaman kargoya verilir?'), e(__('Hafta içi saat :cutoff:suffix kadar verilen siparişler aynı gün kargoya verilir. Daha sonra verilen siparişler ertesi iş günü çıkar.', $this->cutoff()))],
                [__('Kargo ücreti ne kadar?'), e(__(':free ve üzeri siparişlerde kargo ücretsizdir. Altındaki siparişlerde kargo ücreti :fee’dir.', [
                    'free' => money((int) config('shop.free_shipping'), false),
                    'fee' => money((int) config('shop.shipping_fee')),
                ]))],
                [__('Siparişimi nasıl takip ederim?'), tagged(__('Kargoya verildiğinde takip numarası e-postanıza gelir. Giriş yapmadan da <0>sipariş takibi</0> sayfasından bakabilirsiniz.'), [$this->link('order-tracking')])],
                [__('Adresimi değiştirebilir miyim?'), e(__('Sipariş kargoya verilmeden önce Hesabım › Siparişlerim sayfasından ya da bize yazarak değiştirebilirsiniz. Kargoya verildikten sonra adres değişikliği kargo firmasından istenir.'))],
                [__('Hediye olarak gönderebilir miyim?'), tagged(__('Evet; ödeme adımında “Hediye olarak gönder”i seçin. Pakette fiyat yazmaz, notunuz basılı karta yazılır. <0>Hediye Paketleme</0>'), [$this->link('gift-wrapping')])],
            ]],
            ['return', 'return', __('İade ve Değişim'), [
                [__('İade süresi kaç gün?'), e(trans_choice('{1} Teslimden itibaren :days gün içinde, gerekçe göstermeden iade edebilirsiniz. İade kargosu ücretsizdir.|[0,*] Teslimden itibaren :days gün içinde, gerekçe göstermeden iade edebilirsiniz. İade kargosu ücretsizdir.', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')]))],
                [__('Hangi ürünler iade edilemez?'), e(__('Ambalajı açılmış oda spreyleri hijyen nedeniyle, etiketine isim yazdırılan ürünler kişiye özel üretildiği için iade edilemez.'))],
                [__('Param ne zaman iade edilir?'), e(trans_choice('{1} Ürün bize ulaşınca, en geç iade bildiriminizden sonraki :days gün içinde, ödemeyi yaptığınız yönteme iade ederiz. Kartınıza yansıma süresi bankanıza bağlıdır.|[0,*] Ürün bize ulaşınca, en geç iade bildiriminizden sonraki :days gün içinde, ödemeyi yaptığınız yönteme iade ederiz. Kartınıza yansıma süresi bankanıza bağlıdır.', (int) config('shop.return_days'), ['days' => (int) config('shop.return_days')]))],
                [__('Ürünü başka bir kokuyla değiştirebilir miyim?'), tagged(__('Evet; iade talebinde “Değişim” seçin. Paketiniz şubede okutulduğu gün yeni ürün kargoya verilir. <0>Kargo ve İade</0>'), [$this->link('shipping-returns')])],
            ]],
            ['products', 'leaf', __('Ürünler'), [
                [__('Mumlarınız neyden yapılıyor?'), e(__('Soya ve hindistan cevizi mumu karışımı, kurşunsuz pamuk fitil ve IFRA uyumlu koku yağları kullanıyoruz.'))],
                [__('Bir mum kaç saat yanar?'), e(__('220 g mum yaklaşık 45 saat, 450 g mum yaklaşık 90 saat yanar. İlk yakışta 2 saat yakıp her seferinde fitili 5 mm’ye kesmek süreyi uzatır.'))],
                [__('Evcil hayvanlı evde kullanabilir miyim?'), e(__('Evet; ulaşamayacakları yerde ve havalandırılan bir odada kullanın. Kuşların bulunduğu odada mum ve tütsü yakmayın.'))],
            ]],
            ['payment', 'card', __('Ödeme ve Fatura'), [
                [__('Hangi ödeme yöntemlerini kabul ediyorsunuz?'), e(__('Kredi kartı, banka kartı, havale/EFT ve kapıda ödeme. Havale ile ödemelerde :rate indirim uygulanır; kapıda ödemede :fee hizmet bedeli eklenir.', [
                    'rate' => percent((int) config('shop.transfer_rate')),
                    'fee' => money((int) config('shop.cod_fee')),
                ]))],
                [__('Taksit yapabilir miyim?'), e(__('Kart programınıza göre 2, 3, 6 ve 9 taksit seçenekleri ödeme adımında gösterilir. Taksit sayısı yasal sınırlara bağlıdır; sepetinize uygun seçenekler ödeme adımında listelenir.'))],
                [__('Faturam nereye gelir?'), e(__('E-Arşiv Faturanız sipariş kargoya verildiğinde e-postanıza gelir; Hesabım › Siparişlerim’den de indirebilirsiniz.'))],
            ]],
            ['loyalty', 'award', __('Puan ve Üyelik'), [
                [__('Puanlarımı nasıl kullanırım?'), e(trans_choice('{1} Sepette ya da ödeme adımında, puan kutusundaki “Bu siparişte kullan”ı işaretleyin. En az :min puan kullanılır; puanla en çok ürün tutarının yarısı ödenir.|[0,*] Sepette ya da ödeme adımında, puan kutusundaki “Bu siparişte kullan”ı işaretleyin. En az :min puan kullanılır; puanla en çok ürün tutarının yarısı ödenir.', (int) config('loyalty.min_redeem'), ['min' => number_text((int) config('loyalty.min_redeem'))]))],
                [__('Puanlar ne zaman yüklenir?'), tagged(__('Siparişin :days günlük iade süresi bitince bekleyen puanınız kullanılabilir olur. <0>Puan Programı</0>', ['days' => (int) config('loyalty.return_window_days')]), [$this->link('loyalty-program')])],
            ]],
            ['app', 'device', __('Uygulama'), [
                [__('Uygulamanızı telefonuma nasıl yüklerim?'), e(__('iPhone ve iPad’de Safari’de Paylaş simgesine, ardından “Ana Ekrana Ekle”ye dokunun. Android’de ve bilgisayarda Chrome ya da Edge kullanıyorsanız sayfanın altındaki “Uygulamayı Yükle” bağlantısını kullanın. Uygulama mağazası gerekmez; site güncellendikçe uygulama da güncellenir.'))],
            ]],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: string|HtmlString}>}>  $groups
     * @return Collection<int, array{key: string, id: string, icon: string, title: string, items: list<array{question: string, answer: HtmlString, text: string}>}>
     */
    private function shape(array $groups): Collection
    {
        return collect($groups)->values()->map(fn (array $group, int $index): array => [
            'key' => $group[0],
            'id' => 'faq-'.$index,
            'icon' => $group[1],
            'title' => $group[2],
            'items' => array_map(fn (array $item): array => [
                'question' => $item[0],
                'answer' => $item[1] instanceof HtmlString ? $item[1] : new HtmlString($item[1]),
                'text' => html_entity_decode(strip_tags((string) $item[1]), ENT_QUOTES | ENT_HTML5),
            ], $group[3]),
        ]);
    }

    /**
     * Every question in page order.
     *
     * @return Collection<int, array{question: string, answer: HtmlString, text: string, group: string}>
     */
    public function items(): Collection
    {
        return $this->groups()->flatMap(fn (array $group): array => array_map(
            fn (array $item): array => [...$item, 'group' => $group['key']],
            $group['items'],
        ))->values();
    }

    /** The anchor of a group on the FAQ page (faq-3), for links into it. */
    public function anchor(string $key): string
    {
        return (string) ($this->groups()->firstWhere('key', $key)['id'] ?? 'faq-0');
    }

    /**
     * schema.org FAQPage of the given questions (the FAQ page: all; the help
     * centre: the ones it shows).
     *
     * @param  iterable<array{question: string, text: string}>  $items
     * @return array<string, mixed>
     */
    public static function jsonLd(iterable $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => collect($items)->map(fn (array $item): array => [
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['text']],
            ])->values()->all(),
        ];
    }

    /** @return array{cutoff: string, suffix: string} */
    private function cutoff(): array
    {
        $cutoff = time_text((string) config('shop.cutoff_hour', '14:00'));

        return ['cutoff' => $cutoff, 'suffix' => tr_suffix($cutoff, 'dative')];
    }

    private function link(string $route): string
    {
        return '<a href="'.e(route($route)).'">';
    }
}
