<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The framework's own sentences ("Too Many Attempts.", "(and 2 more
 * errors)") reach a visitor in a JSON answer: lang/tr.json holds their
 * Turkish, the other languages keep the framework's English.
 */
class FrameworkSentencesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/_test/limited', fn () => ['ok' => true])->middleware('throttle:1,1');
        Route::post('/_test/form', fn (Request $request) => $request->validate(['a' => 'required', 'b' => 'required', 'c' => 'required']));
        Route::post('/_test/members', fn () => ['ok' => true])->middleware('auth');
    }

    public function test_a_turkish_validation_answer_counts_the_other_errors_in_turkish(): void
    {
        $message = (string) $this->postJson('/_test/form')->assertUnprocessable()->json('message');

        $this->assertStringEndsWith('(ve 2 hata daha)', $message);
        $this->assertStringNotContainsString('more error', $message);
    }

    public function test_a_turkish_rate_limit_answer_is_in_turkish(): void
    {
        $this->postJson('/_test/limited')->assertOk();

        $this->postJson('/_test/limited')->assertTooManyRequests()->assertJsonPath('message', 'Çok fazla deneme yapıldı. Biraz sonra tekrar deneyin.');
    }

    public function test_a_turkish_sign_in_demand_is_in_turkish(): void
    {
        $this->postJson('/_test/members')->assertUnauthorized()->assertJsonPath('message', 'Bu işlem için giriş yapmanız gerekiyor.');
    }

    public function test_another_language_keeps_the_frameworks_sentence(): void
    {
        $this->app->setLocale('en');
        Route::post('/_test/english', fn () => ['ok' => true])->middleware('auth');

        $this->postJson('/_test/english')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_every_turkish_line_is_a_framework_sentence_and_ends_as_turkish_does(): void
    {
        $lines = json_decode((string) file_get_contents(lang_path('tr.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($lines as $english => $turkish) {
            /* Turkish is the source language: only the framework's English keys belong here. */
            $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $english);
            $this->assertMatchesRegularExpression('/[.)]$/u', $turkish, $english);
        }
    }
}
