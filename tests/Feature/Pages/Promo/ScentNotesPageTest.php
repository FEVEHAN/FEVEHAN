<?php

namespace Tests\Feature\Pages\Promo;

use App\Http\Controllers\Shop\ScentNoteController;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Support\Localization\Locales;
use App\View\Storefront;

/**
 * Scent notes A–Z and one note's page (templates scent-notes, scent-note;
 * decisions 0100, 0120): the letters, the families, the A–Z list, the
 * note's facts and the products that carry it, and the structured data.
 */
class ScentNotesPageTest extends PromoPageTestCase
{
    public function test_the_directory_lists_every_published_note_a_to_z(): void
    {
        $response = $this->get(route('scent-notes'));

        $this->assertTitle($response->assertOk(), 'Koku Notaları')
            ->assertSee('<meta name="description" content="Kokularımızdaki notalar A’dan Z’ye; aileleri ve onları içeren ürünler.">', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('notalar/').'">', false)
            ->assertSee('"@type": "DefinedTermSet"', false)
            ->assertSee('"description": "Odunsu koku notası."', false)
            ->assertSee('<h1 class="title-lg">Koku Notaları</h1>', false)
            ->assertSee('<nav aria-label="Harfe git"><ul class="chip-list chip-list--scroll" role="list"><li><a class="chip" href="#harf-0" translate="no">A</a></li>', false)
            ->assertSee('<a class="chip" href="#harf-11" translate="no">İ</a>', false)
            ->assertSee('<span class="value-list__title">Alt Notalar</span><span class="value-list__text">Kalıcı iz, saatlerce: amber, sedir, vanilya.</span>', false)
            ->assertSee('<a class="family-tile swatch--woody" href="'.e(app(Storefront::class)->familyUrl(ScentFamily::query()->where('key', 'woody')->firstOrFail())).'">', false)
            ->assertSee('<ul class="chip-list" role="list" aria-label="En çok aranan notalar"><li><a class="chip" href="'.route('scent-note', $this->note('amber')).'">Amber</a></li>', false)
            ->assertSee('<h3 class="az-group__letter" id="harf-3" translate="no">Ç</h3>', false)
            ->assertSee('<li><a href="'.route('scent-note', $this->note('sedir')).'">Sedir</a><span class="az-group__meta az-group__family swatch--woody">Odunsu</span></li>', false)
            ->assertSeeInOrder(['Ada Çayı', 'Amber', 'Ardıç', 'Çam İğnesi', 'İncir Yaprağı', 'Sedir', 'Yasemin'])
            ->assertSee('<h2 class="title-md" id="sn-find">Notalardan Kokuya</h2>', false)
            ->assertSee('href="'.route('scent-finder').'"', false);
    }

    public function test_the_directory_speaks_english(): void
    {
        $this->get(Locales::in('en', fn () => route('scent-notes')))
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('<h1 class="title-lg">Scent Notes</h1>', false)
            ->assertSee('<nav aria-label="Go to letter">', false)
            ->assertSee('<li><a href="'.Locales::in('en', fn () => route('scent-note', $this->note('sedir'))).'">Cedar</a><span class="az-group__meta az-group__family swatch--woody">Woody</span></li>', false)
            ->assertSee('"description": "Woody scent note."', false);
    }

    public function test_a_note_page_puts_the_facts_before_the_products(): void
    {
        $response = $this->get(route('scent-note', $this->note('sedir')));

        $this->assertTitle($response->assertOk(), 'Sedir Kokusu: Nasıl Kokar, Neyle Uyumludur?')
            ->assertSee('<meta name="description" content="Sedir kokusu nasıl bir koku? Kuru, temiz, reçineli bir odunsu alt nota: türleri, nereden geldiği, uyumlu notalar ve sedir içeren mum, difüzör ve spreyler.">', false)
            ->assertDontSee('<meta name="robots"', false)
            ->assertSee('"@type": "DefinedTerm"', false)
            ->assertSee('"url": "'.shop_url('sedir/').'"', false)
            ->assertSee('"inDefinedTermSet": "'.shop_url('notalar/').'"', false)
            ->assertSee('"@type": "FAQPage"', false)
            ->assertSee('<span class="media media--3x2" role="img" aria-label="Sedir ağacı talaşları"><span class="mockup mockup--sticks mockup--clay"><i></i></span></span>', false)
            ->assertSee('<h2 class="title-md" id="nt-smell">Sedir Nasıl Kokar?</h2>', false)
            ->assertSee('Her kokuda üç kat nota vardır; zamanla biri ötekine yer bırakır. Sedir alt notadır.')
            ->assertSee('<li class="timeline__item" data-state="current" aria-current="step"><span class="timeline__marker"></span><span class="timeline__title">Alt Notalar · Saatlerce</span>', false)
            ->assertSee('<div class="meter" data-level="1"><div class="meter__header"><span>Tatlılık</span><span class="meter__value">Kuru</span></div>', false)
            ->assertSee('<dt>Koku</dt><dd><span class="az-group__family swatch--woody">Odunsu</span></dd>', false)
            ->assertSee('<caption id="nt-sources-caption" class="visually-hidden">Sedir Türleri</caption>', false)
            ->assertSee('<i lang="la">Cedrus atlantica</i>', false)
            ->assertSee('Koku dünyasında “sedir” adı birkaç ağaç için kullanılır; kokuları birbirine yakın ama aynı değildir.')
            ->assertSee('<a class="link-arrow" href="'.route('search', ['q' => 'sedir']).'">Tümü (3)', false)
            ->assertSeeInOrder(['Sedir İçeren Ürünler', 'Amber ve Sedir', 'Yeşil İncir', 'Amber ve Sedir Dolum', 'Sedirle İyi Gider'])
            ->assertSee('Bu notalar sedirle aynı kokuda sık kullanılır. Birine dokunup o notanın sayfasına geçin.')
            ->assertSee('<a class="family-tile swatch--citrus" href="'.route('scent-note', $this->note('bergamot')).'"><span class="family-tile__swatch" aria-hidden="true"></span><span class="family-tile__name">Bergamot</span><span class="family-tile__notes">Açılışa ışık verir; sedirin kuruluğunu aydınlatır.</span><span class="family-tile__count">Narenciye</span></a>', false)
            ->assertSee('<h2 class="title-md" id="nt-family">Odunsu Ailesinden</h2>', false)
            ->assertSee('<li><a class="chip" href="'.route('scent-note', $this->note('paculi-notasi')).'">Paçuli</a></li>', false)
            ->assertDontSee('<li><a class="chip" href="'.route('scent-note', $this->note('sedir')).'">Sedir</a></li>', false)
            ->assertSee('<span class="value-list__title">Hangi Odada?</span>', false)
            ->assertSee('Şu an 3 üründe: Amber ve Sedir (kokulu mum), Yeşil İncir (oda spreyi), Amber ve Sedir Dolum (difüzör dolumu). Hepsi bu sayfada ve aramada; yeni ürünler eklendikçe liste kendiliğinden güncellenir.')
            ->assertSee('<h2 class="title-md" id="nt-find">Sedir Size Uyar mı?</h2>', false);
    }

    public function test_a_note_page_speaks_english(): void
    {
        $response = $this->get(Locales::in('en', fn () => route('scent-note', $this->note('sedir'))));

        $this->assertTitle($response->assertOk(), 'Cedar Scent: How It Smells, What Pairs With It')
            ->assertSee('<meta name="description" content="What does cedar smell like? A dry, clean, resinous woody base note: its kinds, origins, pairings, and candles, diffusers and sprays with cedar.">', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('en/cedar/').'">', false)
            ->assertSee('Every scent has three layers of notes, each giving way to the next over time. Cedar is a base note.')
            ->assertSee('In perfumery the name “cedar” covers several trees; they smell alike but not the same.')
            ->assertSee('<h2 class="title-md" id="nt-pairs">Goes Well with Cedar</h2>', false)
            ->assertSee('These notes often share a scent with cedar. Tap one to open its page.')
            ->assertSee('<h2 class="title-md" id="nt-family">From the Woody Family</h2>', false)
            ->assertSee('Three products for now: Amber and Cedar (scented candle), Green Fig (room spray), Amber and Cedar Refill (diffuser refill). All are on this page and in search; the list updates as new products arrive.');
    }

    public function test_a_note_answers_the_other_languages_slug_in_the_language_of_the_address(): void
    {
        $this->get('/sedir/')->assertOk();
        $this->get('/en/cedar/')->assertOk();
        $this->get('/cedar/')->assertOk()
            ->assertSee('<html lang="tr"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/sedir/').'">', false);
        $this->get('/en/sedir/')->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/en/cedar/').'">', false);
    }

    public function test_a_note_without_its_own_page_is_short_and_listed_like_the_others(): void
    {
        $response = $this->get(route('scent-note', $this->note('vanilya')));

        $this->assertTitle($response->assertOk(), 'Vanilya Kokusu')
            ->assertDontSee('<meta name="robots"', false)
            ->assertSee('<meta name="description" content="Tatlı ailesinden bir alt nota. Notalarında vanilya olan ürünler ve aynı ailedeki öteki notalar bu sayfada.">', false)
            ->assertDontSee('Vanilya Nasıl Kokar?')
            ->assertDontSee('page-header__media', false)
            ->assertSee('Vanilya İçeren Ürünler')
            ->assertSee('Tatlı Ailesinden')
            ->assertSee('Hangi ürünlerde vanilya var?');
    }

    public function test_an_unknown_or_hidden_note_is_not_found(): void
    {
        $this->get('/yok-boyle-nota/')->assertNotFound();

        $this->note('bergamot')->update(['is_published' => false]);

        $this->get('/bergamot/')->assertNotFound();
        $this->get(route('scent-notes'))->assertDontSee('href="'.shop_url('bergamot/').'"', false);
    }

    public function test_the_turkish_ile_follows_vowel_harmony(): void
    {
        $this->assertSame('Sedirle', ScentNoteController::instrumental('Sedir'));
        $this->assertSame('Vanilyayla', ScentNoteController::instrumental('Vanilya'));
        $this->assertSame('Bergamotla', ScentNoteController::instrumental('Bergamot'));
        $this->assertSame('Gülle', ScentNoteController::instrumental('Gül'));
        $this->assertSame('İncir Yaprağıyla', ScentNoteController::instrumental('İncir Yaprağı'));
        $this->assertSame('Ardıçla', ScentNoteController::instrumental('Ardıç'));
    }

    private function note(string $slug): ScentNote
    {
        return ScentNote::query()->whereSlug($slug, 'tr')->firstOrFail();
    }
}
