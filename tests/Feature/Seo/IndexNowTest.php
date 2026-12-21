<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\IndexNow;
use App\Domain\Seo\PublicAddresses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    private function entries(): array
    {
        return [
            ['key' => 'home', 'urls' => ['tr' => 'https://fevehan.com/', 'en' => 'https://fevehan.com/en/'], 'lastmod' => '2026-12-18T10:00:00+00:00', 'images' => []],
            ['key' => 'old', 'urls' => ['tr' => 'https://fevehan.com/eski/'], 'lastmod' => '2026-01-01T10:00:00+00:00', 'images' => []],
            ['key' => 'undated', 'urls' => ['tr' => 'https://fevehan.com/tarihsiz/'], 'lastmod' => null, 'images' => []],
        ];
    }

    public function test_only_what_changed_after_the_last_submission_goes(): void
    {
        $since = strtotime('2026-06-01T00:00:00+00:00');

        $this->assertSame(['https://fevehan.com/', 'https://fevehan.com/en/'], IndexNow::changed($this->entries(), $since));
        $this->assertCount(4, IndexNow::changed($this->entries(), null));
    }

    public function test_the_key_file_answers_only_for_the_configured_key(): void
    {
        config(['seo.indexnow_key' => 'abcdef123456']);

        $this->get('/abcdef123456.txt')->assertOk()->assertSee('abcdef123456', false);
        $this->get('/zzzzzzzz9999.txt')->assertNotFound();
    }

    public function test_without_a_key_nothing_is_sent_and_with_one_the_changes_are(): void
    {
        Http::fake();
        $this->artisan('indexnow:submit')->assertSuccessful();
        Http::assertNothingSent();

        config(['seo.indexnow_key' => 'abcdef123456', 'shop.url' => 'https://fevehan.com']);
        Cache::forget(IndexNow::LAST_KEY);
        $this->app->instance(PublicAddresses::class, new class extends PublicAddresses
        {
            public function all(): array
            {
                return [['key' => 'home', 'urls' => ['tr' => 'https://fevehan.com/'], 'lastmod' => null, 'images' => []]];
            }
        });

        $this->artisan('indexnow:submit')->assertSuccessful();

        Http::assertSent(fn ($request): bool => $request->url() === IndexNow::ENDPOINT
            && $request['host'] === 'fevehan.com'
            && $request['keyLocation'] === 'https://fevehan.com/abcdef123456.txt'
            && $request['urlList'] === ['https://fevehan.com/']);
    }
}
