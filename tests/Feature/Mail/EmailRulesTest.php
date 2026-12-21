<?php

namespace Tests\Feature\Mail;

use App\Domain\Content\TextOverrides;
use App\Http\Controllers\Dev\MailPreviewController;
use App\Mail\LoginCode;
use App\Mail\ShopMailable;
use App\Models\TextOverride;
use Dom\HTMLDocument;

/**
 * emails.html › Kurallar, checked on every e-mail in both languages with
 * the seeded shop: the size limit, no script, web font or background
 * image, absolute addresses, no emoji, the footer, the order number and
 * the login code that stays out of the subject.
 */
class EmailRulesTest extends MailTestCase
{
    /**
     * Mails that follow an order but are not order mails: care and survey
     * messages, the points notice, the account opened by an order, the
     * tickets and the gift recipient's mail (which never names the order).
     *
     * @var list<string>
     */
    private const NO_ORDER_NUMBER = [
        'first-burn-care', 'gift-order-shipped', 'points-earned', 'satisfaction-survey', 'activate-account', 'event-tickets', 'event-confirmed',
    ];

    private const EMOJI = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{1F000}-\x{1F2FF}\x{FE0F}]/u';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    /** @return iterable<string, array{ShopMailable, string, string, string}> */
    private function renderedMails(): iterable
    {
        foreach (array_keys(MailPreviewController::templates()) as $template) {
            foreach (['tr', 'en'] as $locale) {
                $mail = (new MailPreviewController)->mailable($template);
                $mail->locale($locale);

                yield "{$template} ({$locale})" => [$mail, $mail->render(), $mail->renderText(), $template];
            }
        }
    }

    public function test_every_email_keeps_to_the_layout_rules(): void
    {
        foreach ($this->renderedMails() as $label => [$mail, $html, $text]) {
            $this->assertLessThan(102 * 1024, strlen($html), "{$label}: Gmail cuts messages over 102 KB.");
            $this->assertStringNotContainsString('<script', $html, $label);
            $this->assertStringNotContainsString('@font-face', $html, $label);
            $this->assertDoesNotMatchRegularExpression('/background(-image)?\s*:[^;"]*url\(/i', $html, "{$label}: no background image.");
            $this->assertDoesNotMatchRegularExpression(self::EMOJI, $mail->subjectLine().$html.$text, "{$label}: no emoji.");
            $this->assertStringContainsString('max-width:600px', str_replace(' ', '', $html), "{$label}: 600 px column.");
        }
    }

    /** Token and signed links are built in the recipient's language (their account's), so only the others follow the forced one. */
    public function test_every_address_and_image_is_absolute(): void
    {
        foreach ($this->renderedMails() as $label => [, $html]) {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

            foreach ($document->querySelectorAll('a[href]') as $link) {
                $this->assertMatchesRegularExpression('~^(https://|mailto:|tel:)~', (string) $link->getAttribute('href'), "{$label}: relative link.");

                $href = (string) $link->getAttribute('href');

                if (str_ends_with($label, '(en)') && ! preg_match('/[?&](signature|t)=/', $href) && str_starts_with($href, self::SITE.'/') && ! preg_match('~^'.preg_quote(self::SITE, '~').'/(en/|admin|storage|assets|build|js|css)~', $href)) {
                    $this->assertTrue($href === self::SITE.'/', "{$label}: {$href} is not an English address.");
                }
            }

            foreach ($document->querySelectorAll('img[src]') as $image) {
                $this->assertMatchesRegularExpression('~^(https://|data:)~', (string) $image->getAttribute('src'), "{$label}: relative image.");
            }
        }
    }

    public function test_the_footer_names_the_company_and_the_order_number_is_in_the_subject(): void
    {
        foreach ($this->renderedMails() as $label => [$mail, $html, , $template]) {
            if (! $mail->isForTeam()) {
                $this->assertStringContainsString('tel:', $html, "{$label}: a tappable phone number.");
                $this->assertStringContainsString('MERSİS', $html, "{$label}: MERSİS in the footer.");
                $this->assertStringContainsString('KVKK', $html, "{$label}: the privacy notice link.");
            }

            $order = $mail->order ?? null;

            if ($order !== null && ! in_array($template, self::NO_ORDER_NUMBER, true)) {
                $this->assertStringContainsString($order->number, $mail->subjectLine(), "{$label}: the order number is in the subject.");
                $this->assertStringContainsString($order->number, $html, "{$label}: the order number is in the body.");
            }
        }
    }

    public function test_the_login_code_is_not_in_the_subject_or_the_preview_text(): void
    {
        $mail = (new MailPreviewController)->mailable('login-code');

        $this->assertInstanceOf(LoginCode::class, $mail);
        $this->assertDoesNotMatchRegularExpression('/\d{4,}/', $mail->subjectLine());
        $this->assertDoesNotMatchRegularExpression('/\d{4,}/', $mail->preheader());
    }

    public function test_a_sentence_the_panel_rewrote_changes_the_email_in_both_languages(): void
    {
        $source = 'Teşekkürler, Siparişiniz Alındı';

        foreach (['tr' => 'Siparişiniz Bizde', 'en' => 'Your Order Is With Us'] as $locale => $value) {
            TextOverride::factory()->create(['locale' => $locale, 'source' => $source, 'source_hash' => TextOverrides::hash($source), 'value' => $value]);

            $mail = (new MailPreviewController)->mailable('order-confirmation');
            $mail->locale($locale);

            $this->assertStringContainsString($value, $mail->render(), $locale);
        }

        $this->assertContains($source, TextOverrides::sentences('mail.order-confirmation'));

    }
}
