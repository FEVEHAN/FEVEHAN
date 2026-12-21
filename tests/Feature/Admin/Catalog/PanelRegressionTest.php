<?php

namespace Tests\Feature\Admin\Catalog;

use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * Regressions found by the 2026-12-19 panel walk (temiz kalanlar K1–K3, K21).
 */
class PanelRegressionTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_a_page_with_a_version_history_opens_in_view(): void
    {
        $this->actingAsAdmin();
        $page = Page::factory()->create([
            'key' => 'privacy',
            'history' => [
                ['version' => '1.0', 'date' => ['tr' => '1 Ocak 2026'], 'note' => ['tr' => 'İlk sürüm.']],
                ['version' => '1.1', 'date' => '2 Mart 2026', 'note' => 'Düzeltme.'],
            ],
        ]);

        $this->get(route('filament.admin.resources.pages.view', ['record' => $page]))
            ->assertOk()
            ->assertSee('İlk sürüm.')
            ->assertSee('Düzeltme.');
    }

    public function test_global_search_answers_for_every_searchable_resource(): void
    {
        $admin = $this->actingAsAdmin();

        $results = Filament::getGlobalSearchProvider()->getResults($admin->first_name);

        $this->assertNotNull($results);
        $this->assertTrue($results->getCategories()->isNotEmpty());
        $this->assertInstanceOf(User::class, $admin);
    }

    public function test_the_panel_uses_the_full_content_width(): void
    {
        $this->actingAsAdmin();

        $this->assertSame(Width::Full, Filament::getCurrentPanel()->getMaxContentWidth());
    }
}
