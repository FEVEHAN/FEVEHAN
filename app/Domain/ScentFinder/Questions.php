<?php

namespace App\Domain\ScentFinder;

use App\Enums\ProductType;
use App\Enums\Room;
use App\Models\ScentFamily;
use Illuminate\Support\Collection;

/**
 * The scent finder's five questions (design-system/src/pages_shop.py ›
 * finder_steps, data.py › ROOM_CHOICES, FINDER_EFFECTS; decisions 0118,
 * 0119): their order, the answer codes (the same as the catalogue's
 * filters: Room, ScentFamilyKey, ProductType), each option's words and
 * what an answer does to the result (said under the options as it is
 * chosen and again on the result page; one source).
 */
final class Questions
{
    /** The questions in order; the answer's name in the address (?room=living&…). */
    public const NAMES = ['room', 'time', 'family', 'strength', 'type'];

    public const TIMES = ['morning', 'day', 'evening'];

    public const STRENGTHS = ['light', 'medium', 'strong'];

    /** “Fark Etmez” accepts every type. */
    public const ANY_TYPE = 'any';

    public const TYPES = ['candle', 'reed_diffuser', 'room_spray', 'incense', 'gift_set', self::ANY_TYPE];

    /**
     * The product traits an answer asks for (decision 0118), on the product
     * page's 1–5 scales: intensity for strength, warmth for the time of day.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const STRENGTH_RANGE = ['light' => [1, 2], 'medium' => [3, 3], 'strong' => [4, 5]];

    /** @var array<string, array{0: int, 1: int}> */
    public const WARMTH_RANGE = ['morning' => [1, 2], 'day' => [2, 3], 'evening' => [3, 5]];

    /** The answers of the sample result on the finder page (data.py › FINDER_ANSWERS). */
    public const SAMPLE = ['room' => 'living', 'time' => 'evening', 'family' => 'woody', 'strength' => 'medium', 'type' => 'any'];

    /** @var array<string, string> Room value => icon (data.py › ROOM_CHOICES). */
    private const ROOM_ICONS = [
        'living' => 'home', 'bedroom' => 'clock', 'bath' => 'drop', 'kitchen' => 'flame', 'office' => 'book', 'hall' => 'key',
    ];

    /** @var array<string, string> Product type value => icon. */
    private const TYPE_ICONS = [
        'candle' => 'flame', 'reed_diffuser' => 'leaf', 'room_spray' => 'drop', 'incense' => 'wind', 'gift_set' => 'gift', 'any' => 'grid',
    ];

    /** @var array<string, int> Strength => the meter's filled segments on the option. */
    private const STRENGTH_LEVELS = ['light' => 1, 'medium' => 3, 'strong' => 5];

    /**
     * The five questions, ready for the form: name, question, help line,
     * columns (3 or 2) and the options (value, title, text, effect and the
     * option's lead: an icon, the family's swatch or a meter level).
     *
     * @param  Collection<int, ScentFamily>  $families
     * @return list<array{name: string, question: string, help: string, columns: int, options: list<array{value: string, title: string, text: string, effect: string, icon?: string, swatch?: string, level?: int}>}>
     */
    public static function all(Collection $families): array
    {
        $rooms = array_map(fn (Room $room): array => [
            'value' => $room->value,
            'title' => $room->label(),
            'text' => self::roomText($room->value),
            'effect' => self::effect('room', $room->value),
            'icon' => self::ROOM_ICONS[$room->value],
        ], Room::cases());

        $times = array_map(fn (string $time): array => [
            'value' => $time,
            'title' => self::title('time', $time),
            'text' => match ($time) {
                'morning' => __('Uyanırken, kahvaltıda'),
                'day' => __('Çalışırken, misafir gelince'),
                default => __('Dinlenirken, kitap okurken'),
            },
            'effect' => self::effect('time', $time),
            'icon' => match ($time) {
                'morning' => 'sparkle',
                'day' => 'clock',
                default => 'flame',
            },
        ], self::TIMES);

        $familyOptions = $families->map(fn (ScentFamily $family): array => [
            'value' => self::familyKey($family),
            'title' => (string) $family->name,
            'text' => self::familyText(self::familyKey($family)) ?? (string) $family->notes,
            'effect' => self::familyEffect($family),
            'swatch' => self::familyKey($family),
        ])->values()->all();

        $strengths = array_map(fn (string $strength): array => [
            'value' => $strength,
            'title' => self::title('strength', $strength),
            'text' => match ($strength) {
                'light' => __('Yanına gelince hissedilir.'),
                'medium' => __('Odayı doldurur, boğmaz.'),
                default => __('Geniş ve açık alanlar için.'),
            },
            'effect' => self::effect('strength', $strength),
            'level' => self::STRENGTH_LEVELS[$strength],
        ], self::STRENGTHS);

        $types = array_map(fn (string $type): array => [
            'value' => $type,
            'title' => self::title('type', $type),
            'text' => match ($type) {
                'candle' => __('Işığı ve kokusu birlikte'),
                'reed_diffuser' => __('Ateşsiz, sürekli'),
                'room_spray' => __('Anında, kısa süreli'),
                'incense' => __('Kısa ve yoğun'),
                'gift_set' => __('Birkaç kokuyu deneyin'),
                default => __('Hepsini görün'),
            },
            'effect' => self::effect('type', $type),
            'icon' => self::TYPE_ICONS[$type],
        ], self::TYPES);

        return [
            ['name' => 'room', 'question' => __('Kokuyu hangi odada kullanacaksınız?'), 'help' => __('Odaya göre koku yoğunluğu ve ürün türü önereceğiz.'), 'columns' => 3, 'options' => $rooms],
            ['name' => 'time', 'question' => __('Günün hangi saatinde?'), 'help' => __('Sabah kokuları hafif ve canlı, akşam kokuları sıcak ve derindir.'), 'columns' => 3, 'options' => $times],
            ['name' => 'family', 'question' => __('Hangi koku ailesi size en yakın?'), 'help' => __('Emin değilseniz en çok sevdiğiniz parfümü düşünün.'), 'columns' => 2, 'options' => $familyOptions],
            ['name' => 'strength', 'question' => __('Koku ne kadar yoğun olsun?'), 'help' => __('Küçük odada hafif, geniş ve açık alanda yoğun bir koku iyi gelir.'), 'columns' => 3, 'options' => $strengths],
            ['name' => 'type', 'question' => __('Hangi ürün türünü tercih edersiniz?'), 'help' => __('Fark etmezse seçtiğiniz aileden farklı türler önereceğiz.'), 'columns' => 3, 'options' => $types],
        ];
    }

    /** The question's short name in the profile and on the result page (FINDER_LABELS). */
    public static function label(string $name): string
    {
        return match ($name) {
            'room' => __('Oda'),
            'time' => __('Zaman'),
            'family' => __('Koku'),
            'strength' => __('Yoğunluk'),
            default => __('Ürün Türü'),
        };
    }

    /**
     * An answer's name as the option shows it (“Salon”, “Akşam”, “Orta”,
     * “Fark Etmez”). The family's name comes from its record.
     */
    public static function title(string $name, string $value): string
    {
        return match ($name) {
            'room' => Room::from($value)->label(),
            'time' => match ($value) {
                'morning' => __('Sabah'),
                'day' => __('Gün İçinde'),
                default => __('Akşam'),
            },
            'strength' => match ($value) {
                'light' => __('Hafif'),
                'medium' => __('Orta'),
                default => __('Yoğun'),
            },
            'type' => $value === self::ANY_TYPE ? __('Fark Etmez') : ProductType::from($value)->label(),
            default => $value,
        };
    }

    /**
     * What an answer does to the result (data.py › FINDER_EFFECTS); the
     * family's is its example notes (familyEffect).
     */
    public static function effect(string $name, string $value): string
    {
        return match ("{$name}.{$value}") {
            'room.living' => __("Geniş alan: kokusu 20–30\u{00A0}m²’yi dolduranlar."),
            'room.bedroom' => __('Sakin oda: uyumadan önce rahatsız etmeyen, yumuşak kokular.'),
            'room.bath' => __('Küçük ve nemli: ferah, temiz kokular.'),
            'room.kitchen' => __('Yemek kokusunu dengeleyen taze kokular.'),
            'room.office' => __('Odaklanmayı bölmeyen, dengeli kokular.'),
            'room.hall' => __('Kapıyı açınca karşılayan, kalıcı kokular.'),
            'time.morning' => __('Hafif ve canlı: ferah notalar.'),
            'time.day' => __('Dengeli: ne çok ferah ne çok sıcak.'),
            'time.evening' => __('Sıcak ve derin notalar: amber, sedir, vanilya.'),
            'strength.light' => __('Yanına gelince hissedilen hafif kokular.'),
            'strength.medium' => __('Odayı dolduran ama boğmayan kokular.'),
            'strength.strong' => __('Geniş ve açık alanı dolduran yoğun kokular.'),
            'type.candle' => __('Yalnız kokulu mumlar.'),
            'type.reed_diffuser' => __('Yalnız çubuklu difüzörler.'),
            'type.room_spray' => __('Yalnız oda spreyleri.'),
            'type.incense' => __('Yalnız tütsüler.'),
            'type.gift_set' => __('Yalnız hediye setleri.'),
            'type.any' => __('Her türden: mum, difüzör, sprey ve tütsü.'),
            default => '',
        };
    }

    /** The family answer's effect: its example notes as a sentence (“Sedir, sandal ağacı, amber.”). */
    public static function familyEffect(ScentFamily $family): string
    {
        return rtrim((string) $family->notes, '.').'.';
    }

    /** The family's key as a string (the swatch class and the answer code). */
    public static function familyKey(ScentFamily $family): string
    {
        $key = $family->key;

        return $key instanceof \BackedEnum ? (string) $key->value : (string) $key;
    }

    /** The room option's line (data.py › ROOM_CHOICES). */
    private static function roomText(string $room): string
    {
        return match ($room) {
            'living' => __('Geniş, ortak alan'),
            'bedroom' => __('Sakin, yumuşak'),
            'bath' => __('Ferah, temiz'),
            'kitchen' => __('Yemek kokusunu dengeler'),
            'office' => __('Odaklanma'),
            default => __('Evin ilk kokusu'),
        };
    }

    /** The family option's short notes (finder_steps › family_text); null for a family added later. */
    private static function familyText(string $family): ?string
    {
        return match ($family) {
            'woody' => __('Sedir, amber, paçuli'),
            'floral' => __('Gül, beyaz çiçekler'),
            'fresh' => __('İncir, yeşil çay'),
            'spicy' => __('Biber, tarçın'),
            'sweet' => __('Bal, vanilya'),
            'citrus' => __('Bergamot, portakal'),
            'smoky' => __('Tütün, tütsü'),
            'herbal' => __('Ada çayı, lavanta'),
            default => null,
        };
    }
}
