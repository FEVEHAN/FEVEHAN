<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Turkish is the source language: every text is written in Turkish and
 * translated through lang/en.json. Each text the application translates
 * has its English, and each English line keeps the Turkish line's
 * placeholders and tags.
 */
class TranslationsTest extends TestCase
{
    /** @return array<string, string> */
    private function english(): array
    {
        return json_decode(File::get(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, string> the key and the file it was first seen in */
    private function usedKeys(): array
    {
        $keys = [];
        $files = [...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))];

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $file->getContents(), $matches);

            foreach ($matches[1] as $key) {
                $key = str_replace(["\\'", '\\\\'], ["'", '\\'], $key);

                if (str_contains($key, '::') || preg_match('/^(validation|passwords|auth|pagination|filament)[.-]/', $key)) {
                    continue;
                }

                $keys[$key] ??= $file->getRelativePathname();
            }
        }

        return $keys;
    }

    public function test_every_text_has_its_english(): void
    {
        $missing = array_diff_key($this->usedKeys(), $this->english());

        $this->assertSame([], array_map(fn (string $key, string $file): string => "{$file}: {$key}", array_keys($missing), $missing));
    }

    public function test_an_english_line_with_singular_and_plural_halves_is_only_asked_for_with_its_number(): void
    {
        $halves = array_filter($this->english(), fn (string $english): bool => preg_match('/^\s*(\{\d+\}|\[\d)/', $english) === 1);
        $raw = [];

        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all("/(?<![A-Za-z_])__\\(\s*'((?:[^'\\\\]|\\\\.)*)'/u", $file->getContents(), $matches);

            foreach ($matches[1] as $key) {
                if (isset($halves[str_replace(["\\'", '\\\\'], ["'", '\\'], $key)])) {
                    $raw[] = $file->getRelativePathname().': '.$key;
                }
            }
        }

        $this->assertSame([], $raw);
    }

    public function test_an_english_line_with_a_last_hour_names_its_time_zone(): void
    {
        $silent = [];

        foreach ($this->english() as $turkish => $english) {
            $isDeadline = preg_match('/(?::time|:cutoff|:deadline|\d{1,2}:\d{2})[^.;]{0,20}\bkadar\b|\bson (?:ödeme|gün)\b/iu', $turkish) === 1;
            $hasHour = preg_match('/:time\b|:cutoff\b|:deadline\b|\b\d{1,2}:\d{2}\b/', $english) === 1;

            if ($isDeadline && $hasHour && ! str_contains(strtolower($english), 'istanbul time')) {
                $silent[] = "“{$turkish}” → “{$english}”";
            }
        }

        $this->assertSame([], $silent);
    }

    public function test_every_english_line_keeps_the_placeholders_and_tags(): void
    {
        $broken = [];

        foreach ($this->english() as $turkish => $english) {
            if (trim($english) === '') {
                $broken[] = "“{$turkish}” has no English.";

                continue;
            }

            preg_match_all('/:[a-z_]+\d*|<\/?\d+\/?>/', $turkish, $placeholders);
            preg_match_all('/:[a-z_]+\d*/', $english, $englishPlaceholders);

            /* Worded with its own values (:lower for a lower-case name, :words for a number in words): checked by the page tests. */
            if (array_diff($englishPlaceholders[0], $placeholders[0]) !== []) {
                continue;
            }

            /* Turkish case endings and postpositions (tr_suffix: :suffix, :at, :from, :with, :day_suffix …): English has none. */
            $grammar = fn (string $placeholder): bool => (bool) preg_match('/^:(suffix\w*|at\d*|from|with|\w+_suffix)$/', $placeholder);

            foreach (array_unique(array_filter($placeholders[0], fn (string $placeholder): bool => ! $grammar($placeholder))) as $placeholder) {
                if (! str_contains($english, $placeholder)) {
                    $broken[] = "“{$turkish}” loses {$placeholder}.";
                }
            }
        }

        $this->assertSame([], $broken);
    }
}
