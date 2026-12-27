<?php

namespace App\Domain\ScentFinder;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The scent finder's ranking (decision 0118; pages_shop.py › finder_match,
 * finder_rank, scent_finder_result). Every rankable product has its
 * strength (intensity 1–5), warmth (1–5) and the rooms it suits, entered in
 * the panel. The five answers are read one by one against them: the
 * family, the time of day against warmth (morning 1–2, day 2–3, evening
 * 3–5), the strength (light 1–2, medium 3, strong 4–5), the room, the
 * product type (“Fark Etmez” accepts every type). Best match first, then
 * the better rated, then the catalogue order. Refills, sets, gift cards
 * and accessories are not ranked, nor anything that cannot be bought now.
 */
final class ScentFinder
{
    /** Picks on the result page. */
    public const PICKS = 3;

    /** Cards under “Bunları da Sevebilirsiniz”. */
    public const NEAR = 4;

    /** Types the finder never suggests (decision 0118). */
    private const UNRANKED = [ProductType::Refill, ProductType::GiftSet, ProductType::GiftCard, ProductType::Accessory, ProductType::JarRefill, ProductType::EventTicket];

    /**
     * What people said after the finder (data.py › FINDER_QUOTES; decision
     * 0119): the words (a translation key), who, and the product's Turkish
     * slug. A quote whose product is no longer on sale is not shown.
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private const TESTIMONIALS = [
        ['Salona ne alacağımı bilmiyordum; Sıcak Amber’i önerdi, şimdi ikinci şişedeyim.', 'Zeynep K.', 'sicak-amber'],
        ['Annem için yanıtladım, Kuru Gül çıktı. Çok sevdi; deneme boylarıyla iki koku daha denedi.', 'Mert A.', 'kuru-gul'],
        ['Banyo ve sabahı seçtim, Yeşil Çay çıktı. Tam aradığım ferahlık, ağır değil.', 'Deniz T.', 'yesil-cay'],
    ];

    /** @var Collection<int, ScentFamily>|null */
    private ?Collection $families = null;

    /** @var array<string, Collection<int, Product>> */
    private array $pool = [];

    /**
     * The scent families in the catalogue's order (the third question).
     *
     * @return Collection<int, ScentFamily>
     */
    public function families(): Collection
    {
        return $this->families ??= ScentFamily::query()->orderBy('sort')->orderBy('id')->get();
    }

    /**
     * Whether the finder can suggest anything: some product on sale has its
     * family, warmth, intensity and rooms filled in. Without one the form
     * could not be finished (no family to choose) or would find nothing.
     */
    public function isReady(): bool
    {
        return $this->pool($this->families()->map(fn (ScentFamily $family): string => Questions::familyKey($family))->all())->isNotEmpty();
    }

    /** The answers of a request's query string (or a stored profile), unknown codes dropped. */
    public function answers(array $input): Answers
    {
        return Answers::from($input, $this->families()->map(fn (ScentFamily $family): string => Questions::familyKey($family))->all());
    }

    public function family(string $key): ?ScentFamily
    {
        return $this->families()->first(fn (ScentFamily $family): bool => Questions::familyKey($family) === $key);
    }

    /**
     * The families next to one (“Bunları da Sevebilirsiniz”), in the
     * families' own order.
     *
     * @return Collection<int, ScentFamily>
     */
    public function neighbours(ScentFamily $family): Collection
    {
        $keys = (array) ($family->neighbours ?? []);

        return $this->families()->filter(fn (ScentFamily $other): bool => in_array(Questions::familyKey($other), $keys, true))->values();
    }

    /** How one product meets the answers: what matches, and how it differs. */
    public function match(Product $product, Answers $answers): FinderMatch
    {
        $misses = [];
        [$warmthFrom, $warmthTo] = Questions::WARMTH_RANGE[$answers->get('time')];
        [$strengthFrom, $strengthTo] = Questions::STRENGTH_RANGE[$answers->get('strength')];
        $family = $product->scentFamily;

        if ($family === null || Questions::familyKey($family) !== $answers->get('family')) {
            $misses[] = self::lower((string) $family?->name);
        }

        if ($product->warmth < $warmthFrom || $product->warmth > $warmthTo) {
            $misses[] = $product->warmth > $warmthTo ? __('daha sıcak') : __('daha ferah');
        }

        if ($product->intensity < $strengthFrom || $product->intensity > $strengthTo) {
            $misses[] = $product->intensity > $strengthTo ? __('daha yoğun') : __('daha hafif');
        }

        if (! in_array($answers->get('room'), (array) $product->rooms, true)) {
            $misses[] = __('başka odalar için');
        }

        if ($answers->get('type') !== Questions::ANY_TYPE && $product->type->value !== $answers->get('type')) {
            $misses[] = self::lower($product->kind_label);
        }

        return new FinderMatch(count(Questions::NAMES) - count($misses), $misses);
    }

    /**
     * The products of the given families, best match first; a product that
     * meets none of the answers is no suggestion and is left out.
     *
     * @param  list<string>  $families  family keys
     * @return Collection<int, Product>
     */
    public function rank(Answers $answers, array $families): Collection
    {
        $matches = [];

        return $this->pool($families)
            ->each(function (Product $product) use ($answers, &$matches): void {
                $matches[$product->getKey()] = $this->match($product, $answers)->matches;
            })
            ->filter(fn (Product $product): bool => $matches[$product->getKey()] > 0)
            ->sort(fn (Product $a, Product $b): int => [$matches[$b->getKey()], (float) $b->rating_avg] <=> [$matches[$a->getKey()], (float) $a->rating_avg])
            ->values();
    }

    /**
     * The result of complete answers: three picks of the chosen family
     * (completed from its neighbours when it has fewer), then the
     * neighbours' best matches, each card with its status line.
     */
    public function result(Answers $answers): ?FinderResult
    {
        $family = $answers->isComplete() ? $this->family((string) $answers->get('family')) : null;

        if ($family === null) {
            return null;
        }

        $neighbours = $this->neighbours($family);
        $nearby = $this->rank($answers, $neighbours->map(fn (ScentFamily $other): string => Questions::familyKey($other))->all());
        $picks = $this->rank($answers, [Questions::familyKey($family)])->take(self::PICKS);

        if ($picks->count() < self::PICKS) {
            $picks = $picks->concat($nearby->take(self::PICKS - $picks->count()))->values();
        }

        $near = $nearby->reject(fn (Product $product): bool => $picks->contains($product))->take(self::NEAR)->values();

        return new FinderResult($answers, $family, $picks, $near, $neighbours, $this->notes($picks->concat($near), $answers));
    }

    /**
     * The finder page's sample result (data.py › FINDER_ANSWERS): the real
     * ranking of the sample answers, the chosen family only.
     */
    public function sample(): ?FinderResult
    {
        $answers = $this->answers(Questions::SAMPLE);
        $family = $answers->isComplete() ? $this->family(Questions::SAMPLE['family']) : null;

        if ($family === null) {
            return null;
        }

        $picks = $this->rank($answers, [Questions::familyKey($family)])->take(self::PICKS)->values();

        return new FinderResult($answers, $family, $picks, collect(), collect(), $this->notes($picks, $answers));
    }

    /**
     * The result in one sentence, from the answers (the result page's band):
     * “Akşam kullanımına, salon için orta yoğunlukta odunsu bir koku: sedir,
     * sandal ağacı, amber. Üç öneriyi tüm türlerden, …”.
     */
    public function summary(FinderResult $result): string
    {
        $answers = $result->answers;

        return __(':time, :room :strength :family bir koku: :notes. Üç öneriyi :kinds, size en çok uyandan başlayarak sıraladık.', [
            'time' => match ($answers->get('time')) {
                'morning' => __('Sabah kullanımına'),
                'day' => __('Gün içinde kullanımına'),
                default => __('Akşam kullanımına'),
            },
            'room' => match ($answers->get('room')) {
                'living' => __('salon için'),
                'bedroom' => __('yatak odası için'),
                'bath' => __('banyo için'),
                'kitchen' => __('mutfak için'),
                'office' => __('çalışma odası için'),
                default => __('antre için'),
            },
            'strength' => match ($answers->get('strength')) {
                'light' => __('hafif yoğunlukta'),
                'medium' => __('orta yoğunlukta'),
                default => __('yoğun yoğunlukta'),
            },
            'family' => self::lower((string) $result->family->name),
            'notes' => self::lower((string) $result->family->notes),
            'kinds' => match ($answers->get('type')) {
                'candle' => __('kokulu mum türünden'),
                'reed_diffuser' => __('çubuklu difüzör türünden'),
                'room_spray' => __('oda spreyi türünden'),
                'incense' => __('tütsü türünden'),
                'gift_set' => __('hediye seti türünden'),
                default => __('tüm türlerden'),
            },
        ]);
    }

    /**
     * Adds the answers to a signed-in customer's scent profile (the result
     * page's promise): the family first among the liked ones, the room among
     * the rooms, the strength, the five answers and the day. Nothing is
     * written when these answers are already the profile's.
     */
    public function remember(User $user, Answers $answers): bool
    {
        $profile = (array) ($user->scent_profile ?? []);

        if (($profile['finder'] ?? null) === $answers->query()) {
            return false;
        }

        $profile['families'] = array_values(array_unique([$answers->get('family'), ...(array) ($profile['families'] ?? [])]));
        $profile['rooms'] = array_values(array_unique([...(array) ($profile['rooms'] ?? []), $answers->get('room')]));
        $profile['strength'] = $answers->get('strength');
        $profile['finder'] = $answers->query();
        $profile['finder_answered_at'] = now()->toDateString();

        $user->forceFill(['scent_profile' => $profile])->save();

        return true;
    }

    /**
     * “Koku Bulucuyla Bulanlar”: each quote with its product.
     *
     * @return list<array{text: string, author: string, product: Product}>
     */
    public function testimonials(): array
    {
        $products = Product::query()
            ->visible()
            ->whereIn('slug->tr', array_column(self::TESTIMONIALS, 2))
            ->get()
            ->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));

        $quotes = [];

        foreach (self::TESTIMONIALS as [$text, $author, $slug]) {
            if ($products->has($slug)) {
                $quotes[] = ['text' => __($text), 'author' => $author, 'product' => $products->get($slug)];
            }
        }

        return $quotes;
    }

    /** As a word inside a sentence in the page's language (Turkish: İ → i, I → ı; German keeps its capitals). */
    public static function lower(string $text): string
    {
        return in_sentence($text);
    }

    /**
     * Rankable products of some families, in the catalogue's order.
     *
     * @param  list<string>  $families
     * @return Collection<int, Product>
     */
    private function pool(array $families): Collection
    {
        sort($families);
        $key = implode(',', $families);

        return $this->pool[$key] ??= Product::query()
            ->visible()
            ->withCardData()
            ->with('scentFamily')
            ->whereNotIn('type', array_map(fn (ProductType $type): string => $type->value, self::UNRANKED))
            ->whereNotNull('intensity')
            ->whereNotNull('warmth')
            ->whereHas('scentFamily', fn ($query) => $query->whereIn('key', $families))
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $product): bool => ! empty($product->rooms) && $product->is_purchasable)
            ->values();
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<string, array{0: string, 1: string}>
     */
    private function notes(Collection $products, Answers $answers): array
    {
        return $products->mapWithKeys(fn (Product $product): array => [(string) $product->slug => $this->match($product, $answers)->note()])->all();
    }
}
