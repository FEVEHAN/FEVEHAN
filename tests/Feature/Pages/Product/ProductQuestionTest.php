<?php

namespace Tests\Feature\Pages\Product;

use App\Enums\ReviewStatus;
use App\Models\ProductQuestion;
use PHPUnit\Framework\Attributes\DataProvider;

class ProductQuestionTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    private function askUrl(string $locale): string
    {
        return $locale === 'tr' ? route('product-question.store') : route('en.product-question.store');
    }

    #[DataProvider('locales')]
    public function test_a_guests_question_waits_for_moderation(string $locale): void
    {
        $productUrl = $this->productUrl('amber-ve-sedir', $locale);

        $this->post($this->askUrl($locale), [
            'product' => 'amber-ve-sedir',
            'question' => '  Mum kavanozu bitince geri dönüştürülebilir mi?  ',
            'name' => 'Deniz K.',
            'email' => 'Deniz@Fevehan.com',
        ])
            ->assertStatus(303)
            ->assertRedirect($productUrl.'#qa-title')
            ->assertSessionHas('status', __('Sorunuz bize ulaştı. Yanıtımızı e-postayla göndereceğiz; yanıtlanan sorular bu sayfada da yayınlanır.', [], $locale));

        $question = ProductQuestion::query()->latest('id')->firstOrFail();
        $this->assertSame('Mum kavanozu bitince geri dönüştürülebilir mi?', $question->question);
        $this->assertSame('deniz@fevehan.com', $question->email);
        $this->assertSame($locale, $question->locale);
        $this->assertSame(ReviewStatus::Pending, $question->status);

        $this->get($productUrl)->assertDontSee('Mum kavanozu bitince geri dönüştürülebilir mi?');
    }

    public function test_a_member_asks_without_name_or_email(): void
    {
        $member = $this->elif();

        $this->actingAs($member)
            ->postJson(route('product-question.store'), ['product' => 'amber-ve-sedir', 'question' => 'Fitili kaç kez kısaltmak gerekir?'])
            ->assertCreated()
            ->assertJsonStructure(['message', 'id']);

        $question = ProductQuestion::query()->latest('id')->firstOrFail();
        $this->assertTrue($question->user_id === $member->getKey());
        $this->assertSame($member->email, $question->email);
    }

    public function test_a_guest_must_say_who_is_asking(): void
    {
        $this->postJson(route('product-question.store'), ['product' => 'amber-ve-sedir', 'question' => 'Kısa?'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['question', 'name', 'email']);

        $this->postJson(route('product-question.store'), ['product' => 'olmayan-urun', 'question' => 'Fitili kaç kez kısaltmak gerekir?', 'name' => 'Deniz', 'email' => 'deniz@fevehan.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product');

        $this->assertDatabaseMissing('product_questions', ['question' => 'Fitili kaç kez kısaltmak gerekir?']);
    }

    #[DataProvider('locales')]
    public function test_an_answered_question_is_shown_in_its_language(string $locale): void
    {
        $product = $this->product('amber-ve-sedir');
        ProductQuestion::factory()->answered()->for($product)->create(['locale' => $locale, 'question' => 'Cam kavanoz fırında kullanılabilir mi?']);

        $this->get($this->productUrl('amber-ve-sedir', $locale))
            ->assertOk()
            ->assertSee('Cam kavanoz fırında kullanılabilir mi?');

        $other = $locale === 'tr' ? 'en' : 'tr';
        $this->get($this->productUrl('amber-ve-sedir', $other))
            ->assertOk()
            ->assertDontSee('Cam kavanoz fırında kullanılabilir mi?');
    }
}
