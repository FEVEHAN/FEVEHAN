<?php

namespace Tests\Feature\Domain;

use App\Models\Category;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class HasTranslationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_attribute_reads_the_page_language(): void
    {
        $category = Category::factory()->create(['name' => ['tr' => 'Mum', 'en' => 'Candles']]);
        app()->setLocale('en');

        $name = $category->fresh()->name;

        $this->assertSame('Candles', $name);
    }

    public function test_missing_or_empty_translation_falls_back_to_turkish(): void
    {
        $category = Category::factory()->create([
            'name' => ['tr' => 'Tütsü', 'en' => ''],
            'lead' => ['tr' => 'Doğal tütsüler.'],
        ]);
        app()->setLocale('en');

        $fresh = $category->fresh();

        $this->assertSame('Tütsü', $fresh->name);
        $this->assertSame('Doğal tütsüler.', $fresh->lead);
        $this->assertSame('', $fresh->translate('name', 'en', fallback: false));
    }

    public function test_set_translation_changes_one_language_only(): void
    {
        $category = Category::factory()->create(['name' => ['tr' => 'Mum', 'en' => 'Candle']]);

        $category->setTranslation('name', 'en', 'Candles')->save();

        $this->assertSame(['tr' => 'Mum', 'en' => 'Candles'], $category->fresh()->getTranslations('name'));
    }

    public function test_array_form_keeps_every_language_for_the_admin_forms(): void
    {
        $category = Category::factory()->create(['name' => ['tr' => 'Mum', 'en' => 'Candles']]);

        $attributes = $category->fresh()->attributesToArray();

        $this->assertSame(['tr' => 'Mum', 'en' => 'Candles'], $attributes['name']);
    }
}
