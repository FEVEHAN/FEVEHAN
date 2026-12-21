<?php

namespace Tests\Feature\Pages\Content;

use App\Models\Product;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class UntranslatedNoticeTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    private const NOTICE = 'This page has not been written in this language yet';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    public function test_a_record_with_no_english_text_says_it_is_shown_in_turkish(): void
    {
        $product = Product::query()->whereSlug('amber-ve-sedir', 'tr')->firstOrFail();
        $english = $product->slugFor('en');

        $this->get('/en/'.$english.'/')->assertOk()->assertDontSee(self::NOTICE);

        $product->setTranslation('name', 'en', '');
        $product->save();

        $this->get('/en/'.$english.'/')->assertOk()->assertSee(self::NOTICE);
    }
}
