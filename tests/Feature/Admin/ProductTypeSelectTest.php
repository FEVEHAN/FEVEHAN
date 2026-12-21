<?php

namespace Tests\Feature\Admin;

use App\Enums\ProductType;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Product;
use App\Models\ProductTypeOption;
use App\Models\ProductVariant;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ProductTypeSelectTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
    }

    public function test_a_type_is_added_from_the_product_form_and_takes_its_behaviour(): void
    {
        $product = Product::factory()->ofType(ProductType::RoomSpray)->create(['kind_name' => null]);
        ProductVariant::factory()->for($product)->create();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->callAction(TestAction::make('createOption')->schemaComponent('general.product_type_id'), [
                'name' => ['tr' => 'Araç Kokusu', 'en' => 'Car Fragrance'],
                'behavior' => ProductType::RoomSpray->value,
            ])
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $option = ProductTypeOption::query()->where('name->tr', 'Araç Kokusu')->sole();
        $product->refresh();

        $this->assertSame($option->getKey(), (int) $product->product_type_id);
        $this->assertSame(ProductType::RoomSpray, $product->type);
        $this->assertSame('Araç Kokusu', $product->kind_label);
    }

    public function test_renaming_a_ready_type_renames_it_everywhere(): void
    {
        $product = Product::factory()->ofType(ProductType::RoomSpray)->create(['kind_name' => null]);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->callAction(TestAction::make('editOption')->schemaComponent('general.product_type_id'), [
                'name' => ['tr' => 'Oda Kokusu', 'en' => 'Room Fragrance'],
            ])
            ->assertHasNoFormErrors();

        $this->assertSame('Oda Kokusu', ProductType::RoomSpray->label('tr'));
        $this->assertSame('Oda Kokusu', $product->refresh()->kind_label);
        $this->assertSame(ProductType::RoomSpray, $product->type);
    }

    public function test_a_type_with_products_stays_and_an_unused_one_is_deleted(): void
    {
        $product = Product::factory()->ofType(ProductType::RoomSpray)->create();
        $unused = ProductTypeOption::query()->create(['name' => ['tr' => 'Araç Kokusu'], 'behavior' => ProductType::RoomSpray]);
        $delete = TestAction::make('deleteProductType')->schemaComponent('general.product_type_id');
        $page = Livewire::test(EditProduct::class, ['record' => $product->getKey()]);

        $page->callAction($delete)->assertNotified('Tür silinemedi.');
        $this->assertSame(1, ProductTypeOption::query()->where('key', ProductType::RoomSpray->value)->count());

        $page->fillForm(['product_type_id' => $unused->getKey()])->callAction($delete)->assertNotified('Tür silindi.');
        $this->assertModelMissing($unused);
    }
}
