<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Reviews\ReviewModeration;
use App\Enums\ReviewStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ProductQuestions\Pages\ListProductQuestions;
use App\Filament\Resources\ProductQuestions\Pages\ViewProductQuestion;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\PointEntry;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/product-questions.md and reviews.md */
class ModerationBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    // ---- product-questions.md --------------------------------------------

    public function test_questions_open_for_admin_editor_and_support_and_have_list_and_view_only(): void
    {
        $this->assertOnlyRolesOpen(ProductQuestionResource::getUrl('index'), [UserRole::Admin, UserRole::Editor, UserRole::Support]);
        $this->assertSame(['index', 'view'], array_keys(ProductQuestionResource::getPages()));
        $this->assertFalse(ProductQuestionResource::canCreate());
    }

    public function test_the_question_badge_counts_pending_questions_in_yellow(): void
    {
        $this->actingAsAdmin();
        ProductQuestion::factory()->count(2)->create(['status' => ReviewStatus::Pending]);
        ProductQuestion::factory()->create(['status' => ReviewStatus::Published]);

        $this->assertSame('2', ProductQuestionResource::getNavigationBadge());
        $this->assertSame('warning', ProductQuestionResource::getNavigationBadgeColor());
    }

    public function test_the_question_table_columns_filters_and_default_filter(): void
    {
        $this->actingAsAdmin();
        $pending = ProductQuestion::factory()->create(['status' => ReviewStatus::Pending, 'answer' => null]);
        $published = ProductQuestion::factory()->create(['status' => ReviewStatus::Published, 'answer' => 'Evet.']);

        $this->assertListHas(ListProductQuestions::class, columns: ['created_at', 'product', 'question', 'author_name', 'locale', 'status', 'helpful_count'], filters: ['status', 'answered', 'product_id'], rowActions: ['view'], bulkActions: ['delete']);

        Livewire::test(ListProductQuestions::class)
            ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$published])
            ->removeTableFilter('status')
            ->filterTable('answered', true)->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_answering_a_question_requires_an_answer_and_publishes_unless_held_back(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $question = ProductQuestion::factory()->create(['status' => ReviewStatus::Pending, 'answer' => null, 'answered_at' => null]);

        Livewire::test(ListProductQuestions::class)->callAction(TestAction::make('answer')->table($question), ['answer' => '', 'publish' => true])->assertHasActionErrors(['answer' => 'required']);
        Livewire::test(ListProductQuestions::class)->callAction(TestAction::make('answer')->table($question), ['answer' => str_repeat('a', 2001), 'publish' => true])->assertHasActionErrors(['answer' => 'max']);

        Livewire::test(ListProductQuestions::class)->callAction(TestAction::make('answer')->table($question), ['answer' => 'Evet, 40 saat yanar.', 'publish' => false]);
        $this->assertSame(ReviewStatus::Pending, $question->fresh()->status);
        $this->assertSame('Evet, 40 saat yanar.', $question->fresh()->answer);

        Livewire::test(ListProductQuestions::class)->callAction(TestAction::make('answer')->table($question), ['answer' => 'Evet, 40 saat yanar.', 'publish' => true]);
        $this->assertSame(ReviewStatus::Published, $question->fresh()->status);
        $this->assertNotNull($question->fresh()->answered_at);
    }

    public function test_a_question_is_rejected_and_the_answer_action_hides_for_a_removed_question(): void
    {
        $this->actingAsAdmin();
        $question = ProductQuestion::factory()->create(['status' => ReviewStatus::Pending]);
        $removed = ProductQuestion::factory()->create(['status' => ReviewStatus::Removed]);

        Livewire::test(ListProductQuestions::class)->callAction(TestAction::make('reject')->table($question));
        $this->assertSame(ReviewStatus::Rejected, $question->fresh()->status);

        Livewire::test(ListProductQuestions::class)->removeTableFilter('status')->assertTableActionHidden('answer', $removed)->assertTableActionHidden('reject', $removed);
    }

    public function test_only_the_administrator_deletes_a_question(): void
    {
        $question = ProductQuestion::factory()->create();

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewProductQuestion::class, ['record' => $question->getRouteKey()])->assertActionHidden(DeleteAction::class);

        $this->actingAsAdmin();
        Livewire::test(ViewProductQuestion::class, ['record' => $question->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelMissing($question);
    }

    public function test_only_answered_published_questions_show_on_the_product_page(): void
    {
        $product = Product::factory()->withDefaultVariant()->create();
        ProductQuestion::factory()->create(['product_id' => $product->getKey(), 'status' => ReviewStatus::Published, 'question' => 'Gösterilen soru?', 'answer' => 'Gösterilen yanıt.']);
        ProductQuestion::factory()->create(['product_id' => $product->getKey(), 'status' => ReviewStatus::Pending, 'question' => 'Bekleyen soru?', 'answer' => null]);

        $visible = $product->questions()->published()->pluck('question')->all();
        $this->assertSame(['Gösterilen soru?'], $visible);
    }

    // ---- reviews.md -------------------------------------------------------

    public function test_reviews_open_for_the_three_panel_roles_and_have_list_and_view_only(): void
    {
        $this->assertOnlyRolesOpen(ReviewResource::getUrl('index'), [UserRole::Admin, UserRole::Editor, UserRole::Support]);
        $this->assertSame(['index', 'view'], array_keys(ReviewResource::getPages()));
        $this->assertFalse(ReviewResource::canCreate());
    }

    public function test_the_review_badge_counts_pending_reviews_in_yellow_and_the_default_filter_is_pending(): void
    {
        $this->actingAsAdmin();
        $pending = Review::factory()->pending()->create();
        $published = Review::factory()->create();

        $this->assertSame('1', ReviewResource::getNavigationBadge());
        $this->assertSame('warning', ReviewResource::getNavigationBadgeColor());

        Livewire::test(ListReviews::class)->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$published]);
    }

    public function test_review_table_columns_filters_and_actions(): void
    {
        $this->actingAsAdmin();
        $this->assertListHas(ListReviews::class, columns: ['created_at', 'product', 'rating', 'body', 'author_name', 'is_verified', 'has_photos', 'status', 'rewarded_points'], filters: ['status', 'rating', 'product_id', 'photos']);
    }

    public function test_publish_is_offered_for_pending_and_rejected_reject_only_for_pending_reply_and_remove_only_for_published(): void
    {
        $this->actingAsAdmin();
        $pending = Review::factory()->pending()->create();
        $rejected = Review::factory()->rejected()->create();
        $published = Review::factory()->create();

        $list = Livewire::test(ListReviews::class)->removeTableFilter('status');
        $list->assertTableActionVisible('publish', $pending)->assertTableActionVisible('publish', $rejected)->assertTableActionHidden('publish', $published)
            ->assertTableActionVisible('reject', $pending)->assertTableActionHidden('reject', $rejected)->assertTableActionHidden('reject', $published);

        $view = fn (Review $review) => Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()]);
        $view($published)->assertActionVisible('reply')->assertActionVisible('remove');
        $view($pending)->assertActionHidden('reply')->assertActionHidden('remove');
    }

    public function test_a_review_text_and_rating_are_not_editable_and_the_reply_is_capped_at_a_thousand(): void
    {
        $this->actingAsAdmin();
        $review = Review::factory()->create();

        $this->assertSame(['index', 'view'], array_keys(ReviewResource::getPages()));
        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('reply', ['reply' => str_repeat('a', 1001)])->assertHasActionErrors(['reply' => 'max']);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('reply', ['reply' => 'Teşekkürler.']);
        $this->assertSame('Teşekkürler.', $review->fresh()->reply);
        $this->assertNotNull($review->fresh()->replied_at);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('reply', ['reply' => '']);
        $this->assertNull($review->fresh()->reply);
    }

    public function test_a_written_review_earns_the_review_points_a_photo_review_the_photo_points_valid_twelve_months(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();
        $written = Review::factory()->pending()->create(['user_id' => $user->getKey(), 'photos' => null]);
        $photo = Review::factory()->pending()->create(['user_id' => $user->getKey(), 'photos' => ['reviews/a.jpg']]);

        Livewire::test(ViewReview::class, ['record' => $written->getRouteKey()])->callAction('publish', []);
        Livewire::test(ViewReview::class, ['record' => $photo->getRouteKey()])->callAction('publish', []);

        $this->assertSame(25, $written->fresh()->rewarded_points);
        $this->assertSame(50, $photo->fresh()->rewarded_points);

        $entry = PointEntry::query()->where('idempotency_key', 'review:review:'.$written->getKey())->firstOrFail();
        $this->assertSame('available', $entry->status->value);
        $this->assertEqualsWithDelta(now()->addMonths((int) config('loyalty.expiry_months', 12))->timestamp, $entry->expires_at->timestamp, 86400 * 2);
    }

    public function test_the_sixth_review_of_a_month_is_published_without_a_reward_and_a_review_pays_only_once(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();
        $reviews = Review::factory()->count(6)->pending()->create(['user_id' => $user->getKey(), 'photos' => null]);

        foreach ($reviews as $review) {
            Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('publish', []);
        }

        $this->assertSame(5, Review::query()->where('rewarded_points', '>', 0)->count());
        $this->assertSame(0, $reviews->last()->fresh()->rewarded_points);
        $this->assertSame(ReviewStatus::Published, $reviews->last()->fresh()->status);

        $first = $reviews->first()->fresh();
        app(ReviewModeration::class)->publish($first);
        $this->assertSame(5, PointEntry::query()->where('idempotency_key', 'like', 'review:review:%')->count());
    }

    public function test_the_first_published_review_of_an_order_gets_a_single_use_coupon_and_a_guest_gets_the_coupon_without_points(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->getKey()]);
        $first = Review::factory()->pending()->create(['user_id' => $user->getKey(), 'order_id' => $order->getKey()]);
        $second = Review::factory()->pending()->create(['user_id' => $user->getKey(), 'order_id' => $order->getKey()]);

        Livewire::test(ViewReview::class, ['record' => $first->getRouteKey()])->callAction('publish', []);
        Livewire::test(ViewReview::class, ['record' => $second->getRouteKey()])->callAction('publish', []);

        $coupon = Coupon::query()->findOrFail($first->fresh()->reward_coupon_id);
        $this->assertSame(10, $coupon->value);
        $this->assertSame('percent', $coupon->type->value);
        $this->assertSame(50000, $coupon->min_basket);
        $this->assertSame(1, $coupon->usage_limit);
        $this->assertSame(1, $coupon->usesPerMember());
        $this->assertEqualsWithDelta(now()->addDays(30)->endOfDay()->timestamp, $coupon->expires_at->timestamp, 5);
        $this->assertNull($second->fresh()->reward_coupon_id);

        $guestOrder = Order::factory()->create(['user_id' => null]);
        $guest = Review::factory()->pending()->create(['user_id' => null, 'order_id' => $guestOrder->getKey()]);
        Livewire::test(ViewReview::class, ['record' => $guest->getRouteKey()])->callAction('publish', []);

        $this->assertSame(0, $guest->fresh()->rewarded_points);
        $this->assertNotNull($guest->fresh()->reward_coupon_id);
    }

    public function test_publishing_recounts_the_product_rating_and_removing_takes_back_points_and_closes_the_unused_coupon(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->getKey()]);
        $product = Product::factory()->withDefaultVariant()->create();
        $review = Review::factory()->for($product)->pending()->rating(4)->create(['user_id' => $user->getKey(), 'order_id' => $order->getKey()]);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('publish', []);
        $this->assertEquals(4.0, $product->fresh()->rating_avg);
        $this->assertSame(1, $product->fresh()->rating_count);
        $couponId = $review->fresh()->reward_coupon_id;

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('remove', ['reason' => 'off_topic']);

        $this->assertSame(ReviewStatus::Removed, $review->fresh()->status);
        $this->assertSame(0, $product->fresh()->rating_count);
        $this->assertFalse((bool) Coupon::query()->findOrFail($couponId)->is_active);
        $this->assertSame(0, $user->loyaltyAccount->fresh()->balance_available);
    }

    public function test_rejecting_needs_a_reason_and_the_reason_sentence_is_stored_up_to_255_characters(): void
    {
        $this->actingAsAdmin();
        $review = Review::factory()->pending()->create();

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('reject', ['reason' => null])->assertHasActionErrors(['reason' => 'required']);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])->callAction('reject', ['reason' => 'health_claim', 'note' => str_repeat('x', 150)]);
        $review->refresh();
        $this->assertSame(ReviewStatus::Rejected, $review->status);
        $this->assertLessThanOrEqual(255, mb_strlen($review->reject_reason));
        $this->assertStringContainsString('sağlık iddiası', $review->reject_reason);
        $this->assertSame(0, (int) $review->rewarded_points);
    }

    public function test_bulk_publish_takes_only_pending_and_bulk_reject_takes_one_reason(): void
    {
        $this->actingAsAdmin();
        $a = Review::factory()->pending()->create();
        $b = Review::factory()->pending()->create();
        $done = Review::factory()->create();

        Livewire::test(ListReviews::class)->removeTableFilter('status')->selectTableRecords([$a->getKey(), $done->getKey()])->callAction(TestAction::make('publish')->table()->bulk());
        $this->assertSame(ReviewStatus::Published, $a->fresh()->status);

        Livewire::test(ListReviews::class)->removeTableFilter('status')->selectTableRecords([$b->getKey()])->callAction(TestAction::make('reject')->table()->bulk(), ['reason' => 'off_topic']);
        $this->assertSame(ReviewStatus::Rejected, $b->fresh()->status);
    }
}
