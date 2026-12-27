<?php

namespace Tests\Feature\Admin;

use App\Domain\Content\MarkupForm;
use App\Filament\Pages\SettingsStore;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\Setting;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\RichEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/** Saving a screen without touching it must not lose anything. */
class SaveUntouchedTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    /** A text as an import or a seed writes it: a line per block, bare list items, no anchors, its own order of attributes. */
    private const IMPORTED = "<h2>Kapsam</h2>\n<p>Bu metin neyi kapsar?</p>\n<ul>\n<li>İlk madde</li>\n<li>İkinci <strong>madde</strong></li>\n</ul>\n<table class=\"table\" role=\"table\"><caption class=\"visually-hidden\">Türler</caption><thead role=\"rowgroup\"><tr role=\"row\"><th scope=\"col\" role=\"columnheader\">Tür</th></tr></thead><tbody role=\"rowgroup\"><tr role=\"row\"><td role=\"cell\">Mum</td></tr></tbody></table>";

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_the_store_settings_keep_what_the_page_has_no_field_for(): void
    {
        Setting::put('season', ['name' => ['tr' => 'Yılbaşı'], 'last_order' => '2026-12-22', 'cutoff' => '14:00']);
        Setting::put('mega', ['layout' => 'products', 'counts' => true, 'promo' => true, 'products' => ['mum' => ['amber']]]);

        Livewire::test(SettingsStore::class)->call('save')->assertHasNoFormErrors();

        $this->assertSame('14:00', Setting::query()->where('key', 'season')->first()->value['cutoff']);
        $this->assertSame(['mum' => ['amber']], Setting::query()->where('key', 'mega')->first()->value['products']);
    }

    public function test_the_automatic_announcement_keeps_the_row_that_already_says_so(): void
    {
        Setting::put('announcement', true);
        ActivityLog::query()->delete();

        Livewire::test(SettingsStore::class)->call('save')->assertHasNoFormErrors();

        $this->assertTrue(Setting::query()->where('key', 'announcement')->firstOrFail()->value);
        $this->assertSame(0, ActivityLog::query()->where('subject_label', 'announcement')->count());

        Setting::query()->where('key', 'announcement')->delete();
        Livewire::test(SettingsStore::class)->call('save')->assertHasNoFormErrors();

        $this->assertFalse(Setting::query()->where('key', 'announcement')->exists());
    }

    public function test_a_text_with_icons_or_buttons_is_edited_as_html_and_kept(): void
    {
        $html = '<h2 id="m1">Güvenlik</h2><p><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#flame"/></svg> Dikkat.</p>';
        $page = Page::factory()->create(['key' => 'terms', 'version' => '1.0', 'body' => ['tr' => $html]]);

        Livewire::test(EditPage::class, ['record' => 'terms'])
            ->assertFormFieldExists('body.tr', fn ($field): bool => $field instanceof CodeEditor)
            ->assertFormFieldExists('body.en', fn ($field): bool => $field instanceof RichEditor)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStringContainsString('icons.svg#flame', $page->fresh()->translate('body', 'tr'));
    }

    public function test_a_text_written_another_way_is_not_rewritten_by_an_untouched_save(): void
    {
        $page = Page::factory()->create(['key' => 'terms', 'version' => '1.0', 'body' => ['tr' => self::IMPORTED]]);
        $this->travel(1)->days();
        $before = DB::table('pages')->where('id', $page->id)->first();
        ActivityLog::query()->delete();

        Livewire::test(EditPage::class, ['record' => 'terms'])->call('save')->assertHasNoFormErrors();

        $after = DB::table('pages')->where('id', $page->id)->first();
        $this->assertSame($before->body, $after->body);
        $this->assertSame($before->updated_at, $after->updated_at);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_a_changed_word_in_such_a_text_is_saved_and_logged(): void
    {
        $page = Page::factory()->create(['key' => 'terms', 'version' => '1.0', 'body' => ['tr' => self::IMPORTED]]);
        ActivityLog::query()->delete();

        $page->update(['body' => ['tr' => str_replace('İlk madde', 'Birinci madde', self::IMPORTED)]]);

        $this->assertStringContainsString('Birinci madde', $page->fresh()->translate('body', 'tr'));
        $this->assertSame(1, ActivityLog::query()->where('event', 'updated')->count());
    }

    public function test_a_setting_written_with_its_keys_in_another_order_is_not_rewritten(): void
    {
        Setting::put('season', ['name' => ['tr' => 'Yılbaşı', 'en' => 'New Year'], 'last_order' => '2026-12-22', 'cutoff' => '14:00']);
        $this->travel(1)->days();
        $before = DB::table('settings')->where('key', 'season')->first();
        ActivityLog::query()->delete();

        Setting::put('season', ['cutoff' => '14:00', 'last_order' => '2026-12-22', 'name' => ['en' => 'New Year', 'tr' => 'Yılbaşı']]);

        $after = DB::table('settings')->where('key', 'season')->first();
        $this->assertSame($before->value, $after->value);
        $this->assertSame($before->updated_at, $after->updated_at);
        $this->assertSame(0, ActivityLog::query()->count());

        Setting::put('season', ['cutoff' => '15:00', 'last_order' => '2026-12-22', 'name' => ['en' => 'New Year', 'tr' => 'Yılbaşı']]);

        $this->assertSame('15:00', Setting::query()->where('key', 'season')->first()->value['cutoff']);
        $this->assertSame(1, ActivityLog::query()->where('event', 'updated')->count());
    }

    public function test_nothing_written_as_null_where_an_empty_value_stood_is_no_change(): void
    {
        $page = Page::factory()->create(['key' => 'terms', 'version' => '1.0']);
        DB::table('pages')->where('id', $page->id)->update(['summary' => '{"tr":[],"en":[]}']);
        $page->refresh();
        ActivityLog::query()->delete();

        $page->summary = null;
        $page->save();

        $this->assertSame('{"tr":[],"en":[]}', DB::table('pages')->where('id', $page->id)->value('summary'));
        $this->assertSame(0, ActivityLog::query()->count());

        $page->update(['summary' => ['tr' => 'Kısa özet.']]);

        $this->assertSame('Kısa özet.', $page->fresh()->translate('summary', 'tr'));
    }

    public function test_two_texts_say_the_same_only_when_nothing_a_reader_sees_differs(): void
    {
        $editor = '<h2 id="kapsam">Kapsam</h2><p>Bu metin neyi kapsar?</p><ul><li><p>İlk madde</p></li><li><p>İkinci <strong>madde</strong></p></li></ul><table class="table" role="table"><caption class="visually-hidden">Türler</caption><thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Tür</th></tr></thead><tbody role="rowgroup"><tr role="row"><td role="cell">Mum</td></tr></tbody></table>';

        $this->assertTrue(MarkupForm::same(self::IMPORTED, $editor));
        $this->assertFalse(MarkupForm::same(self::IMPORTED, str_replace('İkinci', 'Üçüncü', $editor)));
        $this->assertFalse(MarkupForm::same(self::IMPORTED, str_replace('<strong>madde</strong>', 'madde', $editor)));
        $this->assertFalse(MarkupForm::same(self::IMPORTED, str_replace('scope="col"', 'scope="row"', $editor)));
        $this->assertFalse(MarkupForm::same(self::IMPORTED, str_replace('İkinci <strong>', 'İkinci<strong>', $editor)));
    }
}
