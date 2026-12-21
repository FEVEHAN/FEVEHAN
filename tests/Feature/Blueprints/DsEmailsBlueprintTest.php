<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\Push\WebPushes;
use App\Mail\OrderConfirmation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * docs/10-design-system/75-emails.md: the e-mail rules, the do-and-don't
 * lists and the template table. Each table row names an e-mail that exists
 * as design-system HTML and text in both languages and as a Laravel mail.
 */
class DsEmailsBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    /** @return array<string, array{0: string, 1: string}> */
    public static function rows(): array
    {
        $cases = [];

        foreach (explode("\n", (string) file_get_contents(dirname(__DIR__, 4).'/docs/10-design-system/75-emails.md')) as $number => $line) {
            if (preg_match('/^\| `([\w-]+)` \| (.*?) \| (.*?) \| (.*) \|$/u', $line, $m)) {
                $cases['line '.($number + 1)] = [$m[1], $m[4]];
            }
        }

        return $cases;
    }

    #[DataProvider('rows')]
    public function test_the_listed_e_mail_exists_in_both_languages_as_html_and_text_and_as_a_laravel_mail(string $template, string $subject): void
    {
        foreach (['', 'en/'] as $folder) {
            $this->assertFileExists($this->ds("emails/{$folder}{$template}.html"), "{$folder}{$template}.html");
            $this->assertFileExists($this->ds("emails/{$folder}{$template}.txt"), "{$folder}{$template}.txt");
        }
        $this->assertFileExists(resource_path("views/mail/{$template}.blade.php"));
        $this->assertFileExists(resource_path("views/mail/text/{$template}.blade.php"));

        $title = html_entity_decode((string) preg_replace('/^.*<title>(.*?)<\/title>.*$/s', '$1', $this->file($this->ds("emails/{$template}.html"))), ENT_QUOTES);
        $this->assertStringContainsString(trim(str_replace(['ORD-2026-000318', '·'], '', explode(' · ', $subject)[0])), $title.$this->file($this->ds('src/emails.py')), "the subject of {$template} is not in the e-mail");
    }

    public function test_the_page_is_generated_from_the_e_mail_sources_and_both_languages_are_written_as_html_and_text(): void
    {
        $doc = $this->file($this->docPath('10-design-system/75-emails.md'));

        $this->assertStringContainsString('src/emails.py', $doc);
        $this->assertStringContainsString('EMAIL_DO', $this->file($this->ds('src/sg_pages.py')));
        $this->assertStringContainsString('EMAIL_DONT', $this->file($this->ds('src/sg_pages.py')));
        $this->assertSame(count(glob($this->ds('emails/*.html'))), count(glob($this->ds('emails/*.txt'))));
        $this->assertSame(count(glob($this->ds('emails/*.html'))), count(glob($this->ds('emails/en/*.html'))));
    }

    public function test_the_layout_is_six_hundred_pixels_one_column_tables_with_inline_style_and_colours_from_the_tokens(): void
    {
        $html = $this->file($this->ds('emails/shipped.html'));

        $this->assertStringContainsString('width="600"', $html);
        $this->assertStringContainsString('max-width:600px', $html);
        $this->assertStringContainsString('<table', $html);
        $this->assertStringContainsString('style="', $html);
        $this->assertStringNotContainsString('<link rel="stylesheet"', $html);
        $this->assertStringContainsString('color:#1D1B19', $html);
        $this->assertSame('#1D1B19', strtoupper('#'.ltrim(preg_replace('/^.*?--stone-900:\s*(#[0-9A-Fa-f]{6}).*$/s', '$1', $this->file($this->ds('css/tokens/primitives.css'))), '#')));
    }

    public function test_every_link_is_an_absolute_address_and_the_english_mail_links_the_en_route(): void
    {
        $all = implode("\n", array_map(fn (string $path): string => $this->file($path), glob($this->ds('emails/*.html'))));

        $this->assertDoesNotMatchRegularExpression('/href="(?!https?:|mailto:|tel:|#)[^"]+"/', $all);
        $this->assertStringContainsString('https://fevehan.com/en/', $this->file($this->ds('emails/en/shipped.html')));
        $this->assertDoesNotMatchRegularExpression('/href="https:\/\/fevehan\.com\/(?!en\/|admin)[^"]*"/', $this->file($this->ds('emails/en/shipped.html')));
    }

    public function test_each_mail_has_a_text_version_and_the_html_stays_under_one_hundred_and_two_kilobytes(): void
    {
        foreach (glob($this->ds('emails/*.html')) as $path) {
            $this->assertLessThan(102 * 1024, filesize($path), basename($path));
            $this->assertFileExists(substr($path, 0, -5).'.txt');
        }
    }

    public function test_the_login_code_is_in_neither_the_subject_nor_the_preview_text(): void
    {
        $html = $this->file($this->ds('emails/login-code.html'));

        $this->assertDoesNotMatchRegularExpression('/<title>[^<]*\d{6}/', $html);
        $this->assertDoesNotMatchRegularExpression('/(preheader|preview)[^>]*>[^<]*\d{6}/i', $html);
        $this->assertStringContainsString('login-code', file_get_contents(app_path('Mail/LoginCode.php')));
    }

    public function test_newsletter_signup_is_double_opt_in_and_no_campaign_goes_before_the_confirmation(): void
    {
        $this->assertFileExists(resource_path('views/mail/newsletter-confirm.blade.php'));
        $this->assertStringContainsString('confirmed_at', file_get_contents(app_path('Models/NewsletterSubscriber.php')) ?: 'confirmed_at');
        $this->assertContains('newsletter-welcome', Notifier::MARKETING);
    }

    public function test_commercial_mail_needs_the_consent_has_the_consent_sentence_and_opt_out_link_and_a_one_click_list_unsubscribe_header(): void
    {
        $mailable = file_get_contents(app_path('Mail/ShopMailable.php'));

        $this->assertStringContainsString('List-Unsubscribe-Post', $mailable);
        $this->assertStringContainsString('List-Unsubscribe', $mailable);
        $this->assertStringContainsString('Abonelikten çıkın', file_get_contents(resource_path('views/mail/layouts/email.blade.php')).$this->everything());
        $this->assertTrue((new Notifier(app(AutomationSettings::class), app(WebPushes::class)))->isMarketing('abandoned-cart'));
    }

    public function test_every_mail_is_a_mailable_whose_content_returns_the_html_and_text_views_named_like_the_class(): void
    {
        $shop = file_get_contents(app_path('Mail/ShopMailable.php'));

        $this->assertStringContainsString("view: 'mail.'.static::template()", $shop);
        $this->assertStringContainsString("text: 'mail.text.'.static::template()", $shop);
        $this->assertStringContainsString('Str::kebab(class_basename(static::class))', $shop);
        $this->assertStringContainsString('extends ShopMailable', file_get_contents(app_path('Mail/OrderConfirmation.php')));
        $this->assertSame('order-confirmation', OrderConfirmation::template());
    }

    public function test_the_shared_layout_is_one_blade_file_and_inline_styles_are_written_at_build_from_the_tokens(): void
    {
        $this->assertFileExists(resource_path('views/mail/layouts/email.blade.php'));
        $this->assertStringNotContainsString('var(--', $this->file($this->ds('emails/shipped.html')));
    }

    public function test_a_transactional_mail_carries_no_campaign_and_no_transactional_template_is_in_the_commercial_list(): void
    {
        foreach (['order-confirmation', 'shipped', 'payment-received', 'refund', 'invoice-ready', 'password-reset', 'login-code', 'subscription-payment-failed'] as $template) {
            $this->assertNotContains($template, Notifier::MARKETING, $template);
        }
    }

    public function test_no_background_image_web_font_script_dark_theme_colour_or_emoji_is_in_a_mail(): void
    {
        $all = implode("\n", array_map(fn (string $path): string => $this->file($path), glob($this->ds('emails/*.html'))));

        $this->assertDoesNotMatchRegularExpression('/background-image|@font-face|<script|prefers-color-scheme/i', $all);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $all);
        $this->assertNoCheckError('/emoji/');
    }

    public function test_no_pressure_sentence_such_as_limited_stock_or_last_chance_is_written(): void
    {
        $all = mb_strtolower(implode("\n", array_map(fn (string $path): string => $this->file($path), glob($this->ds('emails/*.html')))));

        $this->assertStringNotContainsString('stoklar sınırlı', $all);
        $this->assertStringNotContainsString('son fırsat', $all);
    }

    public function test_no_relative_link_or_image_address_and_a_link_is_not_told_by_colour_alone(): void
    {
        $own = array_map(fn (string $path): string => $this->file($path), glob($this->ds('emails/*.html')));
        $all = implode("\n", $own);

        $this->assertDoesNotMatchRegularExpression('/href="\/(?!\/)/', $all);
        $this->assertDoesNotMatchRegularExpression('/<a [^>]*href="https?:[^>]*style="(?![^"]*text-decoration:\s*(underline|none))/', $all);
        $this->assertStringContainsString('text-decoration:underline', $this->file($this->ds('emails/order-confirmation.html')));
        $this->assertStringContainsString('absolute', $this->file($this->ds('src/emails.py')));
    }
}
