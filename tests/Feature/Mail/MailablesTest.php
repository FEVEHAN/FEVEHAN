<?php

namespace Tests\Feature\Mail;

use App\Http\Controllers\Dev\MailPreviewController;
use App\Mail\OrderConfirmation;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\StockAlert;
use App\Models\Subscription;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Route;

/**
 * All 74 e-mails with the seeded shop (the mail preview's samples): each
 * renders as HTML and text in Turkish and English, addresses someone, is
 * queued after the transaction, and only the commercial ones carry the
 * opt-out link and the List-Unsubscribe headers.
 */
class MailablesTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function preview(): MailPreviewController
    {
        return new MailPreviewController;
    }

    public function test_every_email_of_the_design_system_exists(): void
    {
        $templates = MailPreviewController::templates();

        $designs = array_map(fn (string $path): string => basename($path, '.txt'), glob(base_path('../design-system/emails/*.txt')) ?: []);
        $this->assertEqualsCanonicalizing($designs, array_keys($templates));

        foreach (array_keys($templates) as $template) {
            $this->assertFileExists(resource_path("views/mail/{$template}.blade.php"));
            $this->assertFileExists(resource_path("views/mail/text/{$template}.blade.php"));
        }
    }

    public function test_every_email_renders_in_both_languages(): void
    {
        foreach (array_keys(MailPreviewController::templates()) as $template) {
            foreach (['tr', 'en'] as $locale) {
                $mail = $this->preview()->mailable($template);
                $mail->locale($locale);

                $html = $mail->render();
                $text = $mail->renderText();

                $this->assertStringStartsWith('<!DOCTYPE html>', ltrim($html), "{$template} ({$locale})");
                $this->assertStringContainsString('<html lang="'.$locale.'"', $html, "{$template} ({$locale})");
                $this->assertStringNotContainsString('<', $text, "{$template} ({$locale}): the text part has no markup.");
                $this->assertNotSame('', trim($text), "{$template} ({$locale})");
                $this->assertNotSame('', $mail->subjectLine(), "{$template} ({$locale})");
                $this->assertInstanceOf(ShouldQueueAfterCommit::class, $mail);
                $this->assertNotEmpty($mail->envelope()->to, "{$template} has a recipient.");
            }
        }
    }

    public function test_only_commercial_emails_carry_the_opt_out(): void
    {
        $marketing = [];

        foreach (array_keys(MailPreviewController::templates()) as $template) {
            $mail = $this->preview()->mailable($template);
            $html = $mail->render();
            $headers = $mail->headers()->text;

            if ($mail->isMarketing()) {
                $marketing[] = $template;
                $this->assertStringContainsString('Abonelikten çıkın', $html, $template);
                $this->assertMatchesRegularExpression('~href="https://fevehan\.com/e-posta-tercihleri/\\?t=[^"]+&amp;signature=~', $html, $template);
                $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post'] ?? null, $template);
                $this->assertMatchesRegularExpression('~^<https://fevehan\.com/e-posta-tercihleri/\\?t=[^>]+&signature=[^>]+>, <mailto:info@fevehan\.com\\?subject=unsubscribe>$~', $headers['List-Unsubscribe'] ?? '', $template);
            } else {
                $this->assertStringNotContainsString('Abonelikten çıkın', $html, $template);
                $this->assertStringNotContainsString('/e-posta-tercihleri/', $html, $template);
                $this->assertArrayNotHasKey('List-Unsubscribe', $headers, $template);
            }
        }

        sort($marketing);
        $this->assertSame([
            'abandoned-cart', 'abandoned-cart-reminder', 'browse-abandonment', 'coupon-assigned', 'date-reminder', 'favourites-update', 'newsletter-welcome', 'reorder-reminder',
            'satisfaction-survey',
        ], $marketing);
    }

    public function test_the_team_email_has_the_team_footer(): void
    {
        $html = $this->preview()->mailable('low-stock-alert')->render();

        $this->assertStringContainsString('Bu e-posta mağaza ekibine gönderilir.', $html);
        $this->assertStringNotContainsString('KVKK Aydınlatma Metni', $html);
    }

    public function test_the_order_confirmation_attaches_the_contract_documents(): void
    {
        $order = Order::query()->where('number', 'ORD-2026-000318')->firstOrFail();
        $mail = new OrderConfirmation($order);

        $mail->assertHasAttachedData(view('mail.attachments.pre-information', ['order' => $order])->render(), 'on-bilgilendirme-formu-ord-2026-000318.html', ['mime' => 'text/html']);
        $mail->assertHasAttachedData(view('mail.attachments.distance-sales', ['order' => $order])->render(), 'mesafeli-satis-sozlesmesi-ord-2026-000318.html', ['mime' => 'text/html']);

        $document = view('mail.attachments.pre-information', ['order' => $order])->render();
        $this->assertStringContainsString('ORD-2026-000318', $document);
        $this->assertStringContainsString('Amber ve Sedir', $document);
    }

    public function test_the_preview_renders_when_the_newest_product_has_no_size_yet(): void
    {
        /* None of the sample products are there, and the newest one is a draft without a size. */
        Product::query()->delete();
        ProductVariant::factory()->create();
        Product::factory()->create();

        $this->assertNotEmpty($this->preview()->mailable('abandoned-cart')->render());
    }

    public function test_the_previews_render_without_a_subscription_a_review_a_stock_alert_or_the_ordered_products(): void
    {
        Subscription::query()->delete();
        Review::query()->delete();
        StockAlert::query()->delete();
        OrderItem::query()->update(['product_id' => null, 'product_variant_id' => null]);

        foreach (array_keys(MailPreviewController::templates()) as $template) {
            foreach (['tr', 'en'] as $locale) {
                $mail = $this->preview()->mailable($template);
                $mail->locale($locale);

                $this->assertStringContainsString('<html lang="'.$locale.'"', $mail->render(), "{$template} ({$locale})");
                $this->assertNotSame('', trim($mail->renderText()), "{$template} ({$locale})");
            }
        }

        $this->assertSame([0, 0, 0], [Subscription::query()->count(), Review::query()->count(), StockAlert::query()->count()]);
    }

    public function test_the_list_names_an_email_that_has_no_sample_record(): void
    {
        Route::get('_mail', [MailPreviewController::class, 'index']);
        GiftCard::query()->delete();

        $this->get('/_mail')
            ->assertOk()
            ->assertSee('<code>gift-card-received</code></td><td colspan="3">Örnek kayıt yok</td>', false)
            ->assertSee('/_mail/order-confirmation/?lang=en', false);
    }

    public function test_the_preview_pages_render_without_writing(): void
    {
        Route::get('_mail', [MailPreviewController::class, 'index']);
        Route::get('_mail/{template}', [MailPreviewController::class, 'show'])->where('template', '[a-z0-9-]+(\.txt)?');

        $orders = Order::query()->count();

        $this->get('/_mail')->assertOk()->assertSee('order-confirmation');
        $this->get('/_mail/shipped?lang=en')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')->assertSee('<html lang="en"', false);
        $this->get('/_mail/shipped.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->get('/_mail/no-such-mail')->assertNotFound();

        $this->assertSame($orders, Order::query()->count());
    }
}
