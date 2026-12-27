<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Models\Coupon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The panel speaks in one voice: the packages' own lines follow the shop's
 * writing rules (lang/vendor) just as the application's do. A button, a
 * heading and a field label are in title case; a notification that stands
 * alone is a sentence with its period, one with a body carries a heading.
 */
class PanelWordingTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    /** The translation namespace of each package folder under vendor/filament. */
    private const PACKAGES = [
        'actions' => 'filament-actions', 'filament' => 'filament-panels', 'forms' => 'filament-forms',
        'infolists' => 'filament-infolists', 'notifications' => 'filament-notifications',
        'query-builder' => 'filament-query-builder', 'schemas' => 'filament-schemas', 'support' => 'filament',
        'tables' => 'filament-tables', 'widgets' => 'filament-widgets',
    ];

    /** Words that stay small inside a heading, and size names that are written as they are. */
    private const SMALL = [
        'tr' => ['ve', 'ile', 'veya', 'ya', 'da', 'de', 'xl'],
        'en' => ['a', 'an', 'the', 'and', 'or', 'to', 'of', 'in', 'on', 'as', 'by', 'for', 'at', 'with', 'from', 'per', 'into', 'xl'],
    ];

    /** Links that sit inside a sentence, and the selection line the design system words itself. */
    private const INSIDE_A_SENTENCE = [
        'filament-panels::auth/pages/login.actions.register.label',
        'filament-panels::auth/pages/register.actions.login.label',
        'filament-panels::auth/pages/password-reset/request-password-reset.actions.login.label',
        'filament-panels::auth/pages/email-verification/email-verification-prompt.actions.resend_notification.label',
        'filament-panels::auth/multi-factor/recovery-codes-modal-content.actions.copy.label',
        'filament-panels::auth/multi-factor/recovery-codes-modal-content.actions.download.label',
        'filament-tables::table.selection_indicator.actions.select_all.label',
        'filament-tables::table.selection_indicator.actions.deselect_all.label',
    ];

    /** Notifications whose body is written by the importer or exporter class, not by a line of the package. */
    private const BODY_IN_CODE = [
        'filament-actions::import.notifications.completed.title',
        'filament-actions::export.notifications.completed.title',
    ];

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['Turkish' => ['tr'], 'English' => ['en']];
    }

    #[DataProvider('locales')]
    public function test_a_button_or_heading_of_the_packages_is_in_title_case(string $locale): void
    {
        $left = [];

        foreach ($this->lines($locale) as $key => $text) {
            $named = preg_match('/(^|\.)(label|plural_label|heading)$/', $key) === 1
                || (str_ends_with($key, '.title') && ! str_contains($key, 'notification'));

            if ($named && ! in_array($key, self::INSIDE_A_SENTENCE, true) && ! $this->isSentence($text) && ! $this->isHeading($text, $locale)) {
                $left[] = $key.': '.$text;
            }
        }

        $this->assertSame([], $left);
    }

    #[DataProvider('locales')]
    public function test_a_notification_of_the_packages_is_a_sentence_alone_and_a_heading_over_its_body(string $locale): void
    {
        $lines = $this->lines($locale);
        $wrong = [];

        foreach ($lines as $key => $text) {
            if (! str_contains($key, 'notification') || ! str_ends_with($key, '.title')) {
                continue;
            }

            $hasBody = array_key_exists(substr($key, 0, -5).'body', $lines) || in_array($key, self::BODY_IN_CODE, true);

            if (! $this->isSentence($text) && ! ($hasBody && $this->isHeading($text, $locale))) {
                $wrong[] = $key.': '.$text;
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_an_edit_page_saves_with_the_same_words_in_both_languages(): void
    {
        $this->actingAsAdmin();
        $coupon = Coupon::factory()->create();

        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])
            ->assertSee('Değişiklikleri Kaydet')
            ->call('save')
            ->assertNotified('Kaydedildi.');

        app()->setLocale('en');

        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])
            ->assertSee('Save Changes')
            ->call('save')
            ->assertNotified('Saved.');
    }

    /**
     * Every line of the packages in one language, as the panel reads it: the
     * shop's own file laid over the package's.
     *
     * @return array<string, string>
     */
    private function lines(string $locale): array
    {
        $lines = [];

        foreach (self::PACKAGES as $package => $namespace) {
            $folder = base_path("vendor/filament/{$package}/resources/lang/{$locale}");

            foreach (File::allFiles($folder) as $file) {
                $group = str_replace('\\', '/', substr($file->getRelativePathname(), 0, -4));

                foreach (Arr::dot((array) trans("{$namespace}::{$group}", [], $locale)) as $key => $text) {
                    if (is_string($text)) {
                        $lines["{$namespace}::{$group}.{$key}"] = $text;
                    }
                }
            }
        }

        return $lines;
    }

    private function isSentence(string $text): bool
    {
        return preg_match('/[.?!…:]$/u', trim($text)) === 1;
    }

    /** Each word after the first starts with a capital, but for the small words; a placeholder or a figure is left alone. */
    private function isHeading(string $text, string $locale): bool
    {
        foreach (explode('|', $text) as $form) {
            $words = explode(' ', trim($form));

            foreach (array_slice($words, 1, null, true) as $position => $word) {
                $bare = ltrim($word, '(“"\'');
                $small = in_array(mb_strtolower(rtrim($bare, ')”"\',')), self::SMALL[$locale], true);
                $last = $position === count($words) - 1;

                if (preg_match('/^\p{Ll}/u', $bare) === 1 && (! $small || ($last && $locale === 'en'))) {
                    return false;
                }
            }
        }

        return true;
    }
}
