<?php

namespace Tests\Feature\Domain;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\ScentNote;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HasSectionSlugTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_route_key_is_the_slug_of_the_page_language(): void
    {
        $note = ScentNote::factory()->create(['slug' => ['tr' => 'sedir', 'en' => 'cedar']]);

        app()->setLocale('tr');
        $turkish = $note->getRouteKey();
        app()->setLocale('en');
        $english = $note->getRouteKey();

        $this->assertSame('sedir', $turkish);
        $this->assertSame('cedar', $english);
    }

    public function test_route_key_falls_back_to_turkish_without_a_translation(): void
    {
        $note = ScentNote::factory()->create(['slug' => ['tr' => 'kakule']]);
        app()->setLocale('en');

        $key = $note->getRouteKey();

        $this->assertSame('kakule', $key);
    }

    public function test_binding_finds_the_record_by_a_slug_in_either_language(): void
    {
        $note = ScentNote::factory()->create(['slug' => ['tr' => 'sedir', 'en' => 'cedar']]);
        app()->setLocale('en');

        $byEnglish = (new ScentNote)->resolveRouteBinding('cedar');
        $byTurkish = (new ScentNote)->resolveRouteBinding('sedir');
        $unknown = (new ScentNote)->resolveRouteBinding('vanilya');

        $this->assertTrue($note->is($byEnglish));
        $this->assertTrue($note->is($byTurkish));
        $this->assertNull($unknown);
    }

    public function test_posts_and_blog_categories_may_not_share_a_slug(): void
    {
        BlogCategory::factory()->create(['slug' => ['tr' => 'bakim', 'en' => 'care']]);

        $this->expectException(ValidationException::class);

        BlogPost::factory()->create(['slug' => ['tr' => 'bakim']]);
    }

    public function test_updating_a_record_keeps_its_own_slug(): void
    {
        $note = ScentNote::factory()->create(['slug' => ['tr' => 'sedir', 'en' => 'cedar']]);

        $note->update(['slug' => ['tr' => 'sedir', 'en' => 'cedarwood']]);

        $this->assertSame('cedarwood', $note->fresh()->slugFor('en'));
    }
}
