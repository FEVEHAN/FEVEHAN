<?php

namespace App\Console\Commands;

use App\Domain\Content\ContentCriteria;
use App\Models\BlogPost;
use App\Models\Page;
use App\Support\Localization\Locales;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('content:lint
    {--post=* : Blog post id or slug (repeatable)}
    {--all : Every blog post}
    {--page=* : Page key (repeatable)}
    {--pages : Every page with a body}
    {--file= : An HTML file to check instead of a post}
    {--against= : A folder of HTML drafts the file must not resemble (name.<locale>.html)}
    {--locale= : One language (default: every language that is on; tr for a file)}
    {--keyword=* : Focus phrase that may repeat (repeatable)}')]
#[Description('Checks content against the content production criteria (docs/10-design-system/66-content-production.md)')]
class ContentLint extends Command
{
    public function handle(): int
    {
        $locales = filled($this->option('locale')) ? [(string) $this->option('locale')] : Locales::all();
        $keywords = array_values(array_filter((array) $this->option('keyword')));
        $posts = BlogPost::query()->get();
        $failed = false;

        if (filled($this->option('file'))) {
            $path = (string) $this->option('file');

            if (! File::exists($path)) {
                $this->components->error($path.' bulunamadı.');

                return self::FAILURE;
            }

            $locale = (string) ($this->option('locale') ?: Locales::DEFAULT);

            $others = $this->others($posts, $locale);

            if (filled($this->option('against'))) {
                foreach (File::glob(rtrim((string) $this->option('against'), '/').'/*.'.$locale.'.html') as $draft) {
                    if (realpath($draft) !== realpath($path)) {
                        $others[basename($draft)] = File::get($draft);
                    }
                }
            }

            return $this->report($path, $locale, ContentCriteria::check(File::get($path), $locale, $others, $keywords)) ? self::FAILURE : self::SUCCESS;
        }

        if ($this->option('pages') || $this->option('page') !== []) {
            $pages = Page::query()->get()->filter(fn (Page $page): bool => trim((string) $page->translate('body', Locales::DEFAULT, false)) !== '');
            $wanted = array_map('strval', (array) $this->option('page'));

            foreach ($pages as $page) {
                if (! $this->option('pages') && ! in_array((string) $page->key, $wanted, true)) {
                    continue;
                }

                foreach ($locales as $locale) {
                    $others = $this->others($posts, $locale);

                    foreach ($pages as $other) {
                        if (! $other->is($page)) {
                            $others[(string) $other->key] = (string) $other->translate('body', $locale, false);
                        }
                    }

                    $label = $page->key.' ['.$locale.'] '.$page->translate('title', $locale);
                    $focus = [...$keywords, (string) $page->translate('title', $locale)];
                    $failed = $this->report($label, $locale, ContentCriteria::check((string) $page->translate('body', $locale, false), $locale, $others, $focus)) || $failed;
                }
            }

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $wanted = array_map('strval', (array) $this->option('post'));
        $targets = $this->option('all') ? $posts : $posts->filter(
            fn (BlogPost $post): bool => in_array((string) $post->getKey(), $wanted, true) || array_intersect($wanted, array_map('strval', array_values($post->getTranslations('slug')))) !== [],
        );

        if ($targets->isEmpty()) {
            $this->components->error('Denetlenecek içerik yok: --post=, --all ya da --file= verin.');

            return self::FAILURE;
        }

        foreach ($targets as $post) {
            foreach ($locales as $locale) {
                $body = (string) $post->translate('body', $locale, false);

                if (trim($body) === '') {
                    $this->components->warn('#'.$post->getKey().' ['.$locale.'] gövde yok.');
                    $failed = true;

                    continue;
                }

                $label = '#'.$post->getKey().' ['.$locale.'] '.$post->translate('title', $locale);
                $focus = [...$keywords, (string) $post->translate('title', $locale)];
                $failed = $this->report($label, $locale, ContentCriteria::check($body, $locale, $this->others($posts, $locale, $post), $focus)) || $failed;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The other posts' bodies in a language, by title.
     *
     * @param  iterable<BlogPost>  $posts
     * @return array<string, string>
     */
    private function others(iterable $posts, string $locale, ?BlogPost $except = null): array
    {
        $others = [];

        foreach ($posts as $post) {
            $body = (string) $post->translate('body', $locale, false);

            if (($except === null || ! $post->is($except)) && trim($body) !== '') {
                $others['#'.$post->getKey().' '.$post->translate('title', $locale)] = $body;
            }
        }

        return $others;
    }

    /**
     * Prints the issues of one text; true when it has errors.
     *
     * @param  list<array{level: string, rule: string, message: string}>  $issues
     */
    private function report(string $label, string $locale, array $issues): bool
    {
        $errors = count(array_filter($issues, fn (array $issue): bool => $issue['level'] === 'error'));
        $warnings = count($issues) - $errors;

        $this->line('');
        $this->line('<options=bold>'.$label.'</> ('.$locale.'): '.($issues === [] ? '<info>temiz</info>' : $errors.' hata, '.$warnings.' uyarı'));

        foreach ($issues as $issue) {
            $this->line('  '.($issue['level'] === 'error' ? '<fg=red>HATA </>' : '<fg=yellow>UYARI</>').' ['.$issue['rule'].'] '.$issue['message']);
        }

        return $errors > 0;
    }
}
