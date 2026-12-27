<?php

namespace App\Domain\Assistant;

use App\Domain\Content\Faq;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Format;
use App\Support\Localization\Locales;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * The shopping assistant's answers, worked out on the server from the
 * shop's own content; no outside service sees the question. In order:
 *
 * 1. An emergency (swallowed, in the eye): the poison line's number.
 * 2. An order number: its state for the member who placed it; anyone
 *    else is sent to order tracking.
 * 3. Asking for a person, or an account question (where is my order, my
 *    refund, my invoice): the hand-over (Conversations::handOver()).
 * 4. A question nearly the same as a FAQ one: that answer.
 * 5. A known subject (Topics: care, delivery, payment …), returns, gifts
 *    and greetings: a short answer with the page to read.
 * 6. The FAQ question that shares most words with the question.
 * 7. Products in stock whose name, notes, type or category share a word
 *    (Laravel Scout), two at most, as cards; a rare word counts for more.
 * 8. A broad subject (which scent, for which room, prices); otherwise
 *    what it can answer, and the scent finder.
 */
final class Assistant
{
    /** Product cards under an answer. */
    public const PRODUCTS = 2;

    /** Words that ask for a person. */
    private const PERSON = ['temsilci', 'gerçek insan', 'bir insan$', 'insanla$', 'gerçek kişi', 'biriyle görüş', 'biriyle konuş', 'canlı destek', 'canlı görüş', 'canlıya', 'yetkili$', 'yetkiliyle', 'yetkiliye', 'operatör', 'müşteri hizmetleri', 'agent$', 'human$', 'real person', 'a person', 'representative', 'talk to someone', 'speak to someone', 'live support', 'live chat'];

    /** Words about one's own order, refund or payment: only the team sees accounts. */
    private const ACCOUNT = ['siparişim', 'siparişimi', 'siparişimin', 'kargom', 'kargomu', 'paketim$', 'paketimi', 'iadem$', 'iademi', 'param$', 'paramı', 'faturam$', 'faturamı', 'ödemem', 'ödememi', 'my order', 'my parcel', 'my refund', 'my invoice', 'my payment', 'my return'];

    /** Topics answered in a sentence: words => topic. */
    private const TOPICS = [
        'return' => ['iade', 'değişim', 'return', 'refund', 'exchange'],
        'gift' => ['hediye', 'gift', 'present'],
        'greeting' => ['merhaba', 'selam', 'günaydın', 'iyi günler', 'hello', 'hi', 'hey'],
    ];

    /** A parcel, and a question about where it is: together, an account question. */
    private const SHIPMENT = ['sipariş', 'kargo', 'paket', 'teslimat', 'order', 'parcel', 'package', 'delivery'];

    private const WHEREABOUTS = ['nerede', 'ne zaman gel', 'gelmedi', 'ulaşmadı', 'gecik', 'verdiğim', 'durum', 'where', 'when will', 'not arrived', 'late', 'status'];

    /** A FAQ answer needs this share of the question's words. */
    private const FAQ_SHARE = 0.5;

    /** The same question as a FAQ one: answered before anything else. */
    private const FAQ_CLOSE = 0.75;

    public function __construct(private Faq $faq) {}

    public function answer(string $question, ?User $user): Reply
    {
        $lower = self::lower($question);
        $words = Words::of($question);

        if (($emergency = Topics::emergency($lower)) !== null) {
            return $emergency;
        }

        if (preg_match('/\bORD-\d{4}-\d{6}\b/i', $question, $number) === 1) {
            return $this->order(strtoupper($number[0]), $user);
        }

        if ($this->mentions($lower, Lexicon::with('person', self::PERSON))) {
            return $this->handOver('other', $user);
        }

        if (($faq = $this->fromFaq($words, self::FAQ_CLOSE)) !== null) {
            return $faq;
        }

        if ($this->mentions($lower, Lexicon::with('account', self::ACCOUNT)) || ($this->mentions($lower, Lexicon::with('shipment', self::SHIPMENT)) && $this->mentions($lower, Lexicon::with('whereabouts', self::WHEREABOUTS)))) {
            return $this->handOver($this->accountTopic($lower), $user);
        }

        if (($subject = Topics::subject($lower)) !== null) {
            return $this->fromSubject($subject);
        }

        foreach (self::TOPICS as $topic => $triggers) {
            if ($this->mentions($lower, Lexicon::with($topic, $triggers))) {
                return match ($topic) {
                    'return' => $this->returns(),
                    'gift' => $this->gifts(),
                    default => count($words) <= 2 ? $this->greeting() : ($this->fromFaq($words, self::FAQ_SHARE) ?? $this->fromProducts($words) ?? $this->greeting()),
                };
            }
        }

        return $this->fromFaq($words, self::FAQ_SHARE)
            ?? $this->fromProducts($words)
            ?? (($broad = Topics::broad($lower)) !== null ? Topics::answer($broad) : $this->unknown());
    }

    /**
     * The question in small letters, the way its language writes them: the
     * Turkish “I” is “ı”, everywhere else it is “i” (“Invoice”, “Incense”).
     */
    private static function lower(string $text): string
    {
        return app()->getLocale() === Locales::DEFAULT ? Format::lower($text) : mb_strtolower($text);
    }

    /** The first message of every conversation. */
    public static function welcome(): Reply
    {
        return Reply::text(__('Merhaba, ben yapay zekâ destekli alışveriş asistanıyım. Koku seçimi, yanma süresi ve bakım sorularınızı yanıtlayabilirim. Sipariş, iade ve ödeme için sizi bir temsilcimize bağlarım.'));
    }

    /** One-tap questions under the thread. @return list<string> */
    public static function suggestions(): array
    {
        return [__('Hediye için ne önerirsiniz?'), __('Mum kaç saat yanar?'), __('İade nasıl yapılır?')];
    }

    private function order(string $number, ?User $user): Reply
    {
        $order = $user ? Order::query()->forUser($user)->where('number', $number)->first() : null;

        if ($order === null) {
            return Reply::tagged(tagged(
                __('Sipariş bilgilerini yalnız siparişi veren görebilir. Giriş yapın ya da <0>Sipariş Takibi</0> sayfasında sipariş numaranız ve e-posta adresinizle bakın.'),
                ['<a href="'.e(route('order-tracking')).'">'],
            ));
        }

        $eta = $order->estimatePassed() ? null : $order->eta;
        $sentence = __(':number numaralı siparişinizin durumu: :status.', ['number' => $order->number, 'status' => $order->status_label]);

        if ($eta !== null && ($order->status->isOpen() || $order->status === OrderStatus::Shipped)) {
            $sentence .= ' '.__('Tahmini teslim: :date.', ['date' => $eta instanceof \DateTimeInterface ? date_text($eta, 'day') : $eta]);
        }

        return Reply::tagged(tagged(e($sentence).' <0>'.e(__('Sipariş ayrıntıları')).'</0>', ['<a href="'.e(route('order-detail', $order)).'">']), note: __('Kaynak: siparişinizin kaydı.'));
    }

    /** A person answers: the conversation becomes a contact request (Conversations). */
    private function handOver(string $topic, ?User $user): Reply
    {
        $sentences = [$topic === 'other'
            ? e(__('Size temsilcimiz yardımcı olsun.'))
            : e(__('Hesabınızdaki bilgilere ben erişemiyorum; bu konuda temsilcimiz yardımcı olur.'))];

        if ($topic === 'order') {
            $sentences[] = tagged(__('Siparişinizin son durumunu <0>Sipariş Takibi</0> sayfasında hemen görebilirsiniz.'), ['<a href="'.e(route('order-tracking')).'">'])->toHtml();
        }

        if ($user !== null) {
            $sentences[] = e(__('Konuşmanın tamamı ona iletilir, baştan anlatmanız gerekmez.'));
        }

        return new Reply(new HtmlString('<p>'.implode(' ', $sentences).'</p>'), handover: true, topic: $topic);
    }

    /** A known subject: the FAQ's answer when it has one, else the sentence of Topics. */
    private function fromSubject(string $subject): Reply
    {
        $question = Topics::faq($subject);

        return ($question !== null ? $this->fromFaq(Words::of($question), self::FAQ_CLOSE) : null) ?? Topics::answer($subject);
    }

    private function returns(): Reply
    {
        $days = (int) config('shop.return_days');

        return Reply::tagged(tagged(
            trans_choice('{1} Teslimden itibaren :days gün içinde Hesabım › Siparişlerim’den iade talebi oluşturun; iade kodu e-postanıza gelir, paketi kodla kargo şubesine bırakırsınız. İade kargosu ücretsizdir. <0>Kargo ve İade</0>|[0,*] Teslimden itibaren :days gün içinde Hesabım › Siparişlerim’den iade talebi oluşturun; iade kodu e-postanıza gelir, paketi kodla kargo şubesine bırakırsınız. İade kargosu ücretsizdir. <0>Kargo ve İade</0>', (int) $days, ['days' => $days]),
            ['<a href="'.e(route('shipping-returns')).'#sr-return">'],
        ), note: __('Kaynak: Kargo ve İade sayfası.'));
    }

    private function gifts(): Reply
    {
        $products = Product::query()
            ->visible()
            ->ofType(ProductType::GiftSet, ProductType::GiftCard)
            ->orderByRaw('case when type = ? then 0 else 1 end', [ProductType::GiftSet->value])
            ->orderByDesc('sales_90d')
            ->with('variants')
            ->get()
            ->filter(fn (Product $product): bool => $product->is_purchasable)
            ->take(self::PRODUCTS)
            ->map(fn (Product $product): int => $product->id)
            ->values()
            ->all();

        return Reply::tagged(tagged(
            __('Kokusunu bilmediğiniz biri için deneme boyları içeren bir set ya da seçimi ona bırakan hediye kartı en güvenli seçim. Daha fazla fikir için <0>Hediye Rehberi</0>.'),
            ['<a href="'.e(route('gift-guide')).'">'],
        ), $products, __('Kaynak: ürün sayfalarındaki koku notaları ve yanma süreleri.'));
    }

    private function greeting(): Reply
    {
        return Reply::text(__('Merhaba! Koku seçimi, yanma süresi ve bakım sorularınızı yanıtlayabilirim. Ne arıyorsunuz?'));
    }

    private function unknown(): Reply
    {
        return Reply::tagged(tagged(
            __('Bunu yanıtlayamadım. Koku seçimi, yanma süresi, bakım, kargo ve iade sorularını yanıtlayabilirim; dilerseniz <0>Koku Bulucu</0>’yu deneyin ya da “temsilci” yazın.'),
            ['<a href="'.e(route('scent-finder')).'">'],
        ));
    }

    /**
     * The FAQ answer whose question shares most of the question's words,
     * when it shares at least the given part of them. “The same question”
     * (FAQ_CLOSE) holds both ways: the FAQ question's own words must be in
     * the visitor's too, so “How do I return a product?” is not “Which
     * products cannot be returned?” (the word that turns it round is
     * missing).
     *
     * @param  list<string>  $words
     */
    private function fromFaq(array $words, float $share): ?Reply
    {
        if (count($words) < 2) {
            return null;
        }

        $best = $this->faq->items()
            ->map(function (array $item) use ($words): array {
                $asked = Words::of($item['question']);
                $answered = Words::of($item['text']);
                $inQuestion = Words::overlap($words, $asked);
                $inAnswer = Words::overlap(array_values(array_filter($words, fn (string $word): bool => ! Words::any($word, $asked))), $answered);

                return ['item' => $item, 'asked' => $inQuestion, 'score' => 2 * $inQuestion + $inAnswer, 'covered' => Words::overlap($asked, $words) / max(1, count($asked))];
            })
            ->sortByDesc('score')
            ->first();

        if ($best === null || $best['asked'] < 2 || $best['score'] < 2 * $share * count($words)) {
            return null;
        }

        if ($share >= self::FAQ_CLOSE && $best['covered'] < $share) {
            return null;
        }

        $answer = $best['item']['answer'];

        return new Reply(
            new HtmlString('<p>'.$answer->toHtml().'</p>'),
            note: __('Kaynak: :page.', ['page' => __('Sıkça Sorulanlar')]),
        );
    }

    /**
     * Products that share words with the question. A word many products
     * share (mum, koku) counts for little, a rare one (vanilya) for much; a
     * word with an ending nobody wrote (vanilyalı) is looked up without it.
     *
     * @param  list<string>  $words
     */
    private function fromProducts(array $words): ?Reply
    {
        $hits = collect($words)
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3 && ! str_starts_with($word, 'koku') && ! in_array($word, ['scent', 'scents', 'scented', 'fragrance'], true))   // every product has a scent
            ->take(8)
            ->reduce(function (Collection $scores, string $word): Collection {
                $found = $this->search($word);

                foreach ($found as $id) {
                    $scores[$id] = ($scores[$id] ?? 0) + 1 / $found->count();
                }

                return $scores;
            }, collect())
            ->sortDesc();

        if ($hits->isEmpty()) {
            return null;
        }

        $visible = Product::query()->visible()->with('variants')->whereIn('id', $hits->keys())->get()
            ->filter(fn (Product $product): bool => $product->is_purchasable)
            ->map(fn (Product $product): int => $product->id)
            ->all();
        $ids = $hits->keys()->map(fn (mixed $id): int => (int) $id)->filter(fn (int $id): bool => in_array($id, $visible, true))->take(self::PRODUCTS)->values()->all();

        if ($ids === []) {
            return null;
        }

        return Reply::text(
            count($ids) === 1 ? __('Sorunuza en yakın ürün:') : __('Sorunuza en yakın iki ürün:'),
            $ids,
            __('Kaynak: ürün sayfalarındaki koku notaları ve yanma süreleri.'),
        );
    }

    /** The ids of the products with this word, or with its stem. @return Collection<int, int> */
    private function search(string $word): Collection
    {
        $word = self::lower($word);

        foreach (array_unique([mb_strlen($word), mb_strlen($word) - 2, mb_strlen($word) - 3]) as $length) {
            if ($length < 3 || ($length < mb_strlen($word) && $length < 4)) {
                break;
            }

            $found = Product::search(mb_substr($word, 0, $length))->take(100)->keys();

            if ($found->isNotEmpty()) {
                return $found->map(fn (mixed $id): int => (int) $id)->values();
            }
        }

        return collect();
    }

    /** @param  list<string>  $needles */
    private function mentions(string $lower, array $needles): bool
    {
        return Topics::mentions($lower, $needles);
    }

    /** The contact topic of an account question. */
    private function accountTopic(string $lower): string
    {
        return match (true) {
            $this->mentions($lower, Lexicon::with('refund', ['iade', 'param$', 'paramı', 'refund', 'return'])) => 'return',
            $this->mentions($lower, Lexicon::with('payment', ['fatura', 'ödeme', 'invoice', 'payment'])) => 'payment',
            default => 'order',
        };
    }
}
