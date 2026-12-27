<?php

namespace App\Domain\Cart;

/**
 * Ready messages for the gift note card (<x-gift-note>; design-system/src/data.py
 * › GIFT_MESSAGES, GIFT_QUICK). Each message stays under the 200-character card
 * limit; the customer edits it freely after choosing. The texts are Turkish
 * translation keys (lang/en.json translates them).
 *
 * The lists are built in; config('gift-messages.occasions') and
 * config('gift-messages.quick') replace them when set. The shop's season
 * (App\View\Storefront::season) comes first among the quick picks and is
 * marked "Bu Dönem" while it lasts.
 */
final class GiftMessages
{
    /**
     * @var list<array{key: string, name: string, messages: list<string>}>
     */
    private const OCCASIONS = [
        ['key' => 'yilbasi', 'name' => 'Yılbaşı', 'messages' => [
            'Yeni yıl evine sıcak bir koku, kalbine huzur getirsin. Mutlu yıllar.',
            'Bu mum yandıkça yeni yılın güzel günlerini hatırla. Yeni yılın kutlu olsun.',
            'Eski yılın yorgunluğunu bırak, yeni yıla güzel kokularla başla.',
            'Yılbaşı gecesi için küçük bir ışık: yeni yılın aydınlık olsun.',
            'Birlikte nice yeni yıllara, nice güzel akşamlara. Mutlu yıllar.',
        ]],
        ['key' => 'dogum-gunu', 'name' => 'Doğum Günü', 'messages' => [
            'Yeni yaşın bu koku kadar sıcak olsun. İyi ki doğdun.',
            'Mumu yak, dileğini tut; gerisini yeni yaşına bırak. Doğum günün kutlu olsun.',
            'Bugün senin günün: evin güzel koksun, yüzün hep gülsün. İyi ki varsın.',
            'Pastadaki mumlar bir nefeste söner, bu mum uzun süre yanar. Nice mutlu yıllara.',
            'Yeni yaşında seni mutlu eden her şey çoğalsın.',
        ]],
        ['key' => 'sevgililer-gunu', 'name' => 'Sevgililer Günü', 'messages' => [
            'Seninle her gün biraz daha güzel kokuyor. Sevgililer Günün kutlu olsun.',
            'Bu kokuyu her duyduğunda beni hatırla. Seni seviyorum.',
            'Evimizin en güzel kokusu sensin; bu da ona eşlik etsin.',
            'Mum yandıkça aklına gel diye. Sevgiyle.',
        ]],
        ['key' => 'tesekkur', 'name' => 'Teşekkür', 'messages' => [
            'Küçük bir teşekkür, büyük bir minnetle. Her şey için sağ ol.',
            'Yanımda olduğun için teşekkürler. Bu kokuyu her duyduğunda gülümse.',
            'Emeğin, sabrın ve desteğin için. İyi ki varsın.',
        ]],
        ['key' => 'anneler-gunu', 'name' => 'Anneler Günü', 'messages' => [
            'Çocukluğumun en güzel kokusu senin evin. Anneler Günün kutlu olsun, anneciğim.',
            'Bana verdiğin sıcaklığın küçük bir karşılığı. İyi ki annemsin.',
            'Kendine ayıracağın sakin bir akşam için. Anneler Günün kutlu olsun.',
            'Her şeyi düşünen sana, bu kez biz düşündük. Seni çok seviyoruz.',
        ]],
        ['key' => 'babalar-gunu', 'name' => 'Babalar Günü', 'messages' => [
            'Sessiz gücün ve sıcak kalbin için teşekkürler, babacığım. Babalar Günün kutlu olsun.',
            'Çalışma odana biraz huzur. İyi ki babamsın.',
            'Bana hep yol gösteren sana, akşamların için küçük bir ışık.',
            'Sedir, tütün ve deri: senin kokun. Babalar Günün kutlu olsun.',
        ]],
        ['key' => 'yeni-ev', 'name' => 'Yeni Ev', 'messages' => [
            'Yeni evin ilk kokusu bizden olsun. Bol huzurlu, bol kahkahalı günlere.',
            'Kapınız hep açık, eviniz hep güzel koksun. Yeni evinize hayırlı olsun.',
            'Bir ev, içinde yaşanan anlarla yuva olur. Hepsi güzel olsun.',
        ]],
        ['key' => 'gecmis-olsun', 'name' => 'Geçmiş Olsun', 'messages' => [
            'Çabucak iyileş diye odana biraz huzur gönderdim. Geçmiş olsun.',
            'Dinlen, kendine iyi bak; seni çok özledik. Geçmiş olsun.',
        ]],
        ['key' => 'tebrikler', 'name' => 'Tebrikler', 'messages' => [
            'Emeğinin karşılığını aldın; yeni yolun açık olsun. Tebrikler.',
            'Yeni masana, yeni başlangıcına güzel bir koku. Başarılar.',
            'Seninle gurur duyuyoruz. Bu başarı nice yenilerinin habercisi olsun.',
        ]],
        ['key' => 'yil-donumu', 'name' => 'Yıl Dönümü', 'messages' => [
            'Birlikte geçen her yıl en sevdiğim koku gibi: hep tanıdık, hep yeni. Nice yıllara.',
            'Aynı evde, aynı sofrada, nice yıl dönümlerine. Seni seviyorum.',
        ]],
        ['key' => 'ogretmenler-gunu', 'name' => 'Öğretmenler Günü', 'messages' => [
            'Öğrettiğiniz her şey için teşekkürler. Öğretmenler Gününüz kutlu olsun.',
            'Sınıfımızı aydınlatan size küçük bir ışık. İyi ki öğretmenimizsiniz.',
        ]],
    ];

    /** @var list<string> */
    private const QUICK = ['yilbasi', 'dogum-gunu', 'sevgililer-gunu', 'tesekkur'];

    /**
     * Every occasion with its messages, in the dialog's order.
     *
     * @return list<array{key: string, name: string, messages: list<string>}>
     */
    public static function occasions(): array
    {
        $occasions = config('gift-messages.occasions');

        return is_array($occasions) && $occasions !== [] ? array_values($occasions) : self::OCCASIONS;
    }

    /**
     * The quick picks under the note (keys of occasions()); the season's
     * occasion comes first, in place of the last pick.
     *
     * @param  string|null  $season  season() of the moment
     * @return list<array{key: string, name: string, messages: list<string>}>
     */
    public static function quick(?string $season = null): array
    {
        $keys = config('gift-messages.quick');
        $keys = is_array($keys) && $keys !== [] ? array_values($keys) : self::QUICK;
        $byKey = array_column(self::occasions(), null, 'key');

        if ($season !== null && isset($byKey[$season])) {
            $keys = array_slice(array_values(array_unique([$season, ...$keys])), 0, count($keys));
        }

        return array_values(array_filter(array_map(fn (string $key): ?array => $byKey[$key] ?? null, $keys)));
    }

    /**
     * The occasion of the shop's season, marked “Bu Dönem” in the dialog:
     * the one whose key is the season's (Storefront::season › key). Null
     * when the season is over or has no messages of its own.
     *
     * @param  array{key: string, over: bool}|null  $season
     */
    public static function season(?array $season): ?string
    {
        if ($season === null || $season['over']) {
            return null;
        }

        return in_array($season['key'], array_column(self::occasions(), 'key'), true) ? $season['key'] : null;
    }
}
