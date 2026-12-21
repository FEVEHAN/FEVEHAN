<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\SearchLogger;
use App\Enums\UserRole;
use App\Filament\Resources\SearchLogs\Pages\ListSearchLogs;
use App\Models\SearchLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SearchLogResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_week_lists_what_was_searched_twice_and_found(): void
    {
        foreach (['Sedir', 'Sedir', 'SEDİR', 'Nadir Koku', 'Aranan Ama Yok', 'Aranan Ama Yok'] as $text) {
            SearchLogger::record($text, $text === 'Aranan Ama Yok' ? 0 : 3);
        }
        SearchLog::query()->create(['phrase' => 'eski', 'query' => 'Eski', 'results_count' => 4, 'locale' => 'tr'])
            ->forceFill(['created_at' => now()->subDays(10)])->save();
        SearchLog::query()->create(['phrase' => 'eski', 'query' => 'Eski', 'results_count' => 4, 'locale' => 'tr'])
            ->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->assertSame(['Sedir'], SearchLogger::weekly());
    }

    public function test_the_search_page_logs_each_search_once_and_keeps_visitors_out(): void
    {
        $this->withoutVite();
        $this->get(route('search', ['q' => 'lavanta']))->assertOk();
        $this->get(route('search', ['q' => 'lavanta', 'page' => 2]));

        $this->assertSame(1, SearchLog::query()->count());
        $this->assertSame(['id', 'phrase', 'query', 'results_count', 'locale', 'created_at'], array_keys(SearchLog::query()->first()->getAttributes()), 'Ziyaretçiye ait hiçbir alan yok.');
    }

    public function test_the_editor_sees_the_searches_that_found_nothing(): void
    {
        SearchLogger::record('Yok Bu Koku', 0);
        SearchLogger::record('Yok Bu Koku', 0);
        SearchLogger::record('Sedir', 5);

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Editor]));

        Livewire::test(ListSearchLogs::class)
            ->assertCanSeeTableRecords(SearchLog::query()->selectRaw('min(id) as id')->groupBy('phrase')->get())
            ->filterTable('found', '0')
            ->assertSee('Yok Bu Koku')
            ->assertDontSee('Sedir');
    }

    public function test_support_staff_do_not_see_the_searches(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Support]));

        $this->get('/admin/search-logs')->assertForbidden();
    }
}
