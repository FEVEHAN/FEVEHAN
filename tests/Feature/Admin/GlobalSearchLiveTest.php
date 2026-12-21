<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The search box in the sidebar: typing a word returns grouped results
 * from the resources the panel user may open.
 */
class GlobalSearchLiveTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    public function test_typing_in_the_box_returns_results_from_several_resources(): void
    {
        Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Amber ve Sedir Mum', 'en' => 'Amber and Cedar Candle']]);
        Category::factory()->create(['name' => ['tr' => 'Amber Koleksiyonu', 'en' => 'Amber Collection']]);
        Page::factory()->create(['key' => 'amber-policy', 'title' => ['tr' => 'Amber Politikası', 'en' => 'Amber Policy']]);

        $component = Livewire::test(GlobalSearch::class)->set('search', 'amber');
        $groups = $component->viewData('results')->getCategories();

        $this->assertNotEmpty($groups, 'the box found nothing');
        $this->assertGreaterThanOrEqual(2, count($groups));
        $component->assertSee('Amber');
    }

    public function test_an_order_is_found_by_its_number(): void
    {
        $order = Order::factory()->create();

        Livewire::test(GlobalSearch::class)
            ->set('search', $order->number)
            ->assertSee($order->number);
    }
}
