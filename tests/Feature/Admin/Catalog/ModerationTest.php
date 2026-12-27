<?php

namespace Tests\Feature\Admin\Catalog;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Reviews\ReviewModeration;
use App\Enums\ReviewStatus;
use App\Enums\UserRole;
use App\Events\ReviewPublished;
use App\Events\ReviewRejected;
use App\Events\ReviewRemoved;
use App\Filament\Resources\ProductQuestions\Pages\ListProductQuestions;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Mail\ReviewRemoved as ReviewRemovedMail;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_moderation_pages_open_for_support_and_not_for_customers(): void
    {
        $review = Review::factory()->pending()->create();
        $question = ProductQuestion::factory()->create();

        $this->actingAsAdmin(UserRole::Support);

        $this->get(ReviewResource::getUrl('index'))->assertOk()->assertSee($review->author_name);
        $this->get(ReviewResource::getUrl('view', ['record' => $review]))->assertOk();
        $this->get(ProductQuestionResource::getUrl('index'))->assertOk();
        $this->get(ProductQuestionResource::getUrl('view', ['record' => $question]))->assertOk();
        $this->assertSame('1', ReviewResource::getNavigationBadge());

        $this->actingAsCustomer();

        $this->get(ReviewResource::getUrl('index'))->assertForbidden();
        $this->get(ProductQuestionResource::getUrl('index'))->assertForbidden();
    }

    public function test_publishing_a_review_rewards_points_recounts_the_rating_and_tells_the_author(): void
    {
        Event::fake([ReviewPublished::class]);
        $this->actingAsAdmin();
        $customer = User::factory()->create();
        $product = Product::factory()->withDefaultVariant()->create();
        Review::factory()->for($product)->rating(5)->create();
        $review = Review::factory()->for($product)->pending()->rating(3)->create(['user_id' => $customer->getKey()]);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])
            ->callAction('publish', ['reply' => 'Teşekkür ederiz.'])
            ->assertHasNoActionErrors();

        $review->refresh();

        $this->assertSame(ReviewStatus::Published, $review->status);
        $this->assertSame('Teşekkür ederiz.', $review->reply);
        $this->assertSame((int) config('loyalty.review_points'), $review->rewarded_points);
        $this->assertEquals(4.0, $product->refresh()->rating_avg);
        Event::assertDispatched(ReviewPublished::class, fn (ReviewPublished $event): bool => $event->review->is($review));
    }

    public function test_rejecting_a_review_sends_the_reason(): void
    {
        Event::fake([ReviewRejected::class]);
        $this->actingAsAdmin(UserRole::Support);
        $review = Review::factory()->pending()->create();

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])
            ->callAction('reject', ['reason' => 'personal_data', 'note' => 'Telefon numarası yazılmış.'])
            ->assertHasNoActionErrors();

        $review->refresh();

        $this->assertSame(ReviewStatus::Rejected, $review->status);
        $this->assertStringStartsWith('Değerlendirme kişisel veri', $review->reject_reason);
        $this->assertStringEndsWith('Telefon numarası yazılmış.', $review->reject_reason);
        Event::assertDispatched(ReviewRejected::class);
    }

    public function test_removing_a_published_review_needs_a_reason_and_sends_it(): void
    {
        Event::fake([ReviewRemoved::class]);
        $this->actingAsAdmin(UserRole::Support);
        $review = Review::factory()->create(['status' => ReviewStatus::Published, 'published_at' => now()]);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])
            ->callAction('remove', [])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame(ReviewStatus::Published, $review->fresh()->status);
        Event::assertNotDispatched(ReviewRemoved::class);

        Livewire::test(ViewReview::class, ['record' => $review->getRouteKey()])
            ->callAction('remove', ['reason' => 'health_claim', 'note' => '“Baş ağrımı geçirdi” ifadesi.'])
            ->assertHasNoActionErrors();

        $review->refresh();

        $this->assertSame(ReviewStatus::Removed, $review->status);
        $this->assertStringStartsWith('Değerlendirme bir sağlık iddiası', $review->reject_reason);
        $this->assertStringEndsWith('“Baş ağrımı geçirdi” ifadesi.', $review->reject_reason);
        Event::assertDispatched(ReviewRemoved::class, fn (ReviewRemoved $event): bool => $event->review->is($review));
    }

    public function test_the_author_of_a_removed_review_gets_the_reason_by_e_mail_once(): void
    {
        Mail::fake();
        $customer = User::factory()->create();
        $review = Review::factory()->create(['user_id' => $customer->getKey(), 'status' => ReviewStatus::Published, 'published_at' => now(), 'locale' => 'en']);

        app(ReviewModeration::class)->remove($review, 'Değerlendirme kişisel veri içeriyor.');

        Mail::assertQueued(ReviewRemovedMail::class, fn (ReviewRemovedMail $mail): bool => $mail->review->is($review)
            && $mail->hasTo($customer->email)
            && $mail->locale === 'en'
            && $mail->review->reject_reason === 'Değerlendirme kişisel veri içeriyor.');
        Mail::assertQueuedCount(1);
    }

    public function test_publishing_writes_the_reward_once(): void
    {
        $customer = User::factory()->create();
        $review = Review::factory()->pending()->create(['user_id' => $customer->getKey(), 'photos' => null]);
        $loyalty = $this->spy(LoyaltyService::class);

        app(ReviewModeration::class)->publish($review);

        $loyalty->shouldHaveReceived('rewardReview')->once();
    }

    public function test_a_reason_is_required_and_pending_reviews_are_published_in_bulk(): void
    {
        Event::fake([ReviewPublished::class]);
        $this->actingAsAdmin();
        $reviews = Review::factory()->count(2)->pending()->create();

        Livewire::test(ViewReview::class, ['record' => $reviews[0]->getRouteKey()])
            ->callAction('reject', ['reason' => null])
            ->assertHasActionErrors(['reason' => 'required']);

        Livewire::test(ListReviews::class)
            ->selectTableRecords($reviews->modelKeys())
            ->callAction(TestAction::make('publish')->table()->bulk())
            ->assertHasNoActionErrors();

        $this->assertSame(2, Review::query()->where('status', ReviewStatus::Published)->count());
        Event::assertDispatchedTimes(ReviewPublished::class, 2);
    }

    public function test_a_question_is_answered_and_published(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $question = ProductQuestion::factory()->create();

        Livewire::test(ListProductQuestions::class)
            ->callAction(TestAction::make('answer')->table($question), ['answer' => 'Evet, yeniden doldurulabilir.', 'publish' => true])
            ->assertHasNoActionErrors();

        $question->refresh();

        $this->assertSame(ReviewStatus::Published, $question->status);
        $this->assertSame('Evet, yeniden doldurulabilir.', $question->answer);
        $this->assertNotNull($question->answered_at);
    }
}
