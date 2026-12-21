<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Filament\Resources\Authors\Pages\ViewAuthor;
use App\Filament\Resources\Categories\Pages\ViewCategory;
use App\Filament\Resources\Customers\Widgets\CustomerOverview;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\QuestionsRelationManager;
use App\Filament\Resources\Products\RelationManagers\ReviewsRelationManager;
use App\Filament\Resources\Shared\PostsRelationManager;
use App\Filament\Resources\Shared\ProductsRelationManager;
use App\Models\Author;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * A category lists its products, an author its articles, a product its
 * reviews and questions: on the record's own page, read only.
 */
class RelatedListsTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_a_category_lists_its_products(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        Livewire::test(ProductsRelationManager::class, ['ownerRecord' => $category, 'pageClass' => ViewCategory::class])
            ->assertCanSeeTableRecords([$product]);
    }

    public function test_an_author_lists_their_articles(): void
    {
        $author = Author::factory()->create();
        $post = BlogPost::factory()->create(['author_id' => $author->id]);

        Livewire::test(PostsRelationManager::class, ['ownerRecord' => $author, 'pageClass' => ViewAuthor::class])
            ->assertCanSeeTableRecords([$post]);
    }

    public function test_a_product_lists_its_reviews_and_questions(): void
    {
        $product = Product::factory()->create();
        $review = Review::factory()->create(['product_id' => $product->id]);
        $question = ProductQuestion::factory()->create(['product_id' => $product->id]);

        Livewire::test(ReviewsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => ViewProduct::class])
            ->assertCanSeeTableRecords([$review]);
        Livewire::test(QuestionsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => ViewProduct::class])
            ->assertCanSeeTableRecords([$question]);
    }

    public function test_a_customer_page_shows_the_orders_and_the_spending_at_the_top(): void
    {
        $customer = User::factory()->create();
        Order::factory()->create(['user_id' => $customer->id, 'grand_total' => 250000, 'status' => OrderStatus::Delivered]);
        Order::factory()->create(['user_id' => $customer->id, 'grand_total' => 99900, 'status' => OrderStatus::Cancelled]);

        Livewire::test(CustomerOverview::class, ['record' => $customer])
            ->assertSee(money(250000))
            ->assertDontSee(money(349900));
    }
}
