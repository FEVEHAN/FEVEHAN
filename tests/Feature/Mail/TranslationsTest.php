<?php

namespace Tests\Feature\Mail;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Every text the e-mails translate has its English in lang/en.json.
 */
class TranslationsTest extends TestCase
{
    /**
     * The keys of __('…') and __("…") in the Mailables, the e-mail views
     * and the e-mail components.
     *
     * @return array<string, true>
     */
    private function usedKeys(): array
    {
        $files = [
            ...File::allFiles(app_path('Mail')),
            ...File::allFiles(resource_path('views/mail')),
            ...File::allFiles(resource_path('views/components/mail')),
        ];
        $keys = [];

        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            $source = $file->getContents();

            preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $single);
            foreach ($single[1] as $key) {
                $keys[str_replace(["\\'", '\\\\'], ["'", '\\'], $key)] = true;
            }

            preg_match_all('/__\\(\\s*"((?:[^"\\\\]|\\\\.)*)"/', $source, $double);
            foreach ($double[1] as $key) {
                $keys[$this->unescapeDoubleQuoted($key)] = true;
            }
        }

        return $keys;
    }

    /** "Her 10\u{00A0}TL’ye" as PHP reads it. */
    private function unescapeDoubleQuoted(string $key): string
    {
        $key = (string) preg_replace_callback('/\\\\u\\{([0-9A-Fa-f]+)\\}/', fn (array $match): string => mb_chr((int) hexdec($match[1]), 'UTF-8'), $key);

        return str_replace(['\\"', '\\$', '\\\\'], ['"', '$', '\\'], $key);
    }

    /** @return array<string, string> */
    private function translations(string $path): array
    {
        $lines = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($lines, "{$path} is a JSON object.");

        return $lines;
    }

    public function test_every_text_has_its_english(): void
    {
        $known = $this->translations(lang_path('en.json'));
        $missing = array_keys(array_diff_key($this->usedKeys(), $known));

        $this->assertSame([], $missing, 'Texts without English: '.implode(' | ', $missing));
    }
}
