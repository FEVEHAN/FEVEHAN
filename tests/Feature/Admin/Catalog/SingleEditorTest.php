<?php

namespace Tests\Feature\Admin\Catalog;

use App\Domain\Content\EditorText;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\ScentNotes\Pages\EditScentNote;
use App\Filament\Resources\Scents\Pages\EditScent;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentNote;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/** Texts kept in parts are written in one editor, and nothing is lost between the two. */
class SingleEditorTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    private const LOCALES = ['tr', 'en'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    /** @param  list<string>  $paths */
    private function assertRichEditors(Testable $page, array $paths): void
    {
        $editors = array_map(
            fn (Field $field): string => (string) preg_replace('/^data\./', '', $field->getStatePath()),
            array_filter($page->instance()->form->getFlatFields(withHidden: true), fn (Field $field): bool => $field instanceof RichEditor),
        );

        $this->assertSame([], array_diff($paths, $editors));
    }

    public function test_a_guide_and_its_questions_open_in_one_editor_and_an_untouched_save_changes_nothing(): void
    {
        $guide = fn (string $locale): array => [
            'title' => "Rehber {$locale}",
            'intro' => "<p>Giriş {$locale}</p><p>İkinci <strong>paragraf</strong></p>",
            'sections' => [
                ['id' => 'nasil-secilir', 'title' => 'Nasıl Seçilir & Kullanılır?', 'html' => '<p>Bir <a href="/mum/">bağ</a>.</p><ul><li>Madde</li></ul><h3 id="alt">Alt başlık</h3><p>Devamı</p>'],
                ['id' => 'boylar', 'title' => 'Boylar', 'html' => '<p>100 ml</p><div class="table-wrap"><table class="table" role="table"><caption class="visually-hidden">Boyların Karşılaştırması</caption><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Boy</th></tr></thead><tbody role="rowgroup"><tr role="row"><td role="cell">100 ml</td></tr></tbody></table></div>'],
            ],
        ];
        $faq = [['question' => 'Ne kadar kalır?', 'answer' => '<p>Sekiz hafta.</p>'], ['question' => 'Güvenli mi?', 'answer' => '<p>Evet.</p>']];
        $category = Category::factory()->create([
            'guide' => ['tr' => $guide('tr'), 'en' => $guide('en')],
            'faq' => ['tr' => $faq, 'en' => $faq],
        ]);
        $this->travel(1)->days();
        $before = DB::table('categories')->where('id', $category->id)->first();
        $page = Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()]);

        foreach (self::LOCALES as $locale) {
            $this->assertRichEditors($page, ["guide.{$locale}.text", "faq.{$locale}"]);
        }

        $page->call('save')->assertHasNoFormErrors();

        $this->assertEquals($before, DB::table('categories')->where('id', $category->id)->first());
    }

    public function test_headings_written_in_the_guide_editor_become_its_sections(): void
    {
        $category = Category::factory()->create();

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm(['guide' => ['tr' => ['title' => 'Rehber', 'text' => '<p>Giriş</p><h2>Boylar</h2><p>Bir</p><h2>Boylar</h2><p>İki</p><h2>Yalnız Başlık</h2>']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([
            ['id' => 'boylar', 'title' => 'Boylar', 'html' => '<p>Bir</p>'],
            ['id' => 'boylar-2', 'title' => 'Boylar', 'html' => '<p>İki</p>'],
            ['id' => 'yalniz-baslik', 'title' => 'Yalnız Başlık', 'html' => ''],
        ], $category->refresh()->getTranslations('guide')['tr']['sections']);
    }

    public function test_a_question_without_an_answer_or_a_text_without_a_question_is_told_not_dropped(): void
    {
        $category = Category::factory()->create(['faq' => ['tr' => [['question' => 'Eski?', 'answer' => '<p>Eski.</p>']]]]);

        foreach (['<h2>Yanıtsız soru?</h2>', '<p>Başıboş metin</p><h2>Soru?</h2><p>Yanıt.</p>'] as $text) {
            Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
                ->fillForm(['faq' => ['tr' => $text]])
                ->call('save')
                ->assertHasErrors(['data.faq.tr']);
        }

        $this->assertSame('Eski?', $category->refresh()->getTranslations('faq')['tr'][0]['question']);
    }

    public function test_a_product_keeps_its_paragraphs_and_emphasis_and_the_page_shows_them(): void
    {
        $product = Product::factory()->withDefaultVariant()->create([
            'summary' => ['tr' => 'Düz özet.', 'en' => 'Plain summary.'],
            'description' => ['tr' => "Birinci <3 paragraf.\n\nİkinci paragraf.", 'en' => "First.\n\nSecond."],
            'details' => ['tr' => ['care' => ['Fitili kısaltın.', 'Kapağı kapatın.']]],
        ]);
        $page = Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()]);

        foreach (self::LOCALES as $locale) {
            $this->assertRichEditors($page, ["summary.{$locale}", "description.{$locale}"]);
        }

        $page->call('save')->assertHasNoFormErrors();
        $product->refresh();

        $this->assertSame(['Birinci <3 paragraf.', 'İkinci paragraf.'], $product->description_paragraphs);
        $this->assertSame('<p>First.</p><p>Second.</p>', $product->getTranslations('description')['en']);
        $this->assertSame(['Fitili kısaltın.', 'Kapağı kapatın.'], $product->getTranslations('details')['tr']['care']);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['summary' => ['tr' => '<p>Kısa <strong>özet</strong>.</p><script>alert(1)</script>']])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Kısa özet.', $product->summary_text);
        $this->get($product->url)->assertOk()
            ->assertSee('<p class="product-header__summary">Kısa <strong>özet</strong>.</p>', false)
            ->assertSee('<p>İkinci paragraf.</p>', false);
    }

    public function test_the_lines_of_a_post_and_a_note_are_one_text_each_and_come_back_as_they_were(): void
    {
        $post = BlogPost::factory()->create(['summary' => ['tr' => ['Fitili 5 mm’de tutun.', 'A & B'], 'en' => ['Trim it.']]]);
        $note = ScentNote::factory()->create(['content' => ['tr' => ['smell' => ['Sıcak.', 'Baharatlı.'], 'faq' => [['question' => 'Ağır mı?', 'answer' => "Hayır.\n\nHafif."]]]]]);
        $scent = Scent::factory()->create(['content' => ['tr' => ['faq' => [['question' => 'Kalıcı mı?', 'answer' => '<p>Evet.</p>']]]]]);

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditScentNote::class, ['record' => $note->getRouteKey()])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditScent::class, ['record' => $scent->getRouteKey()])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['tr' => ['Fitili 5 mm’de tutun.', 'A & B'], 'en' => ['Trim it.']], $post->refresh()->getTranslations('summary'));
        $this->assertSame(['Sıcak.', 'Baharatlı.'], $note->refresh()->getTranslations('content')['tr']['smell']);
        $this->assertSame([['question' => 'Ağır mı?', 'answer' => "Hayır.\n\nHafif."]], $note->getTranslations('content')['tr']['faq']);
        $this->assertSame([['question' => 'Kalıcı mı?', 'answer' => '<p>Evet.</p>']], $scent->refresh()->getTranslations('content')['tr']['faq']);
    }

    public function test_the_migration_turns_plain_texts_into_paragraphs_and_leaves_html_alone(): void
    {
        $product = Product::factory()->create(['summary' => ['tr' => '<p>Hazır.</p>'], 'description' => ['tr' => "Bir.\n\nİki\nsatır."]]);
        $migration = require database_path('migrations/2026_12_26_042954_store_product_texts_as_html.php');

        $migration->up();
        $product->refresh();

        $this->assertSame('<p>Hazır.</p>', $product->getTranslations('summary')['tr']);
        $this->assertSame('<p>Bir.</p><p>İki<br>satır.</p>', $product->getTranslations('description')['tr']);
        $this->assertSame('Bir. İki satır.', EditorText::plain($product->getTranslations('description')['tr']));
    }
}
