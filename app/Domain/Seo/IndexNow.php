<?php

namespace App\Domain\Seo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * IndexNow (Bing, Yandex, Seznam, Naver): tells the search engines which
 * addresses are new or changed instead of waiting for them to crawl. The
 * key (INDEXNOW_KEY, 8 to 128 letters, digits and dashes) is proved by the
 * file <key>.txt at the site's root (routes/web.php). Every hour
 * indexnow:submit sends the addresses whose lastmod in PublicAddresses is
 * newer than the last submission; the first run sends them all. Off without
 * a key, so a local or test site never pings anyone.
 */
class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/IndexNow';

    public const LAST_KEY = 'indexnow:last';

    public const BATCH = 10000;

    public static function key(): ?string
    {
        $key = (string) config('seo.indexnow_key');

        return preg_match('/^[A-Za-z0-9-]{8,128}$/', $key) === 1 ? $key : null;
    }

    /**
     * The addresses (every locale) changed after $since; all of them when null.
     *
     * @param  list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>  $entries
     * @return list<string>
     */
    public static function changed(array $entries, ?int $since): array
    {
        $urls = [];

        foreach ($entries as $entry) {
            if ($since !== null && ($entry['lastmod'] === null || strtotime($entry['lastmod']) <= $since)) {
                continue;
            }

            array_push($urls, ...array_values($entry['urls']));
        }

        return array_values(array_unique($urls));
    }

    /**
     * Sends what changed since the last submission; returns how many addresses went.
     */
    public function submitChanged(PublicAddresses $addresses): int
    {
        if (self::key() === null) {
            return 0;
        }

        $started = now()->timestamp;
        $urls = self::changed($addresses->all(), Cache::get(self::LAST_KEY));

        if ($urls === []) {
            Cache::forever(self::LAST_KEY, $started);

            return 0;
        }

        foreach (array_chunk($urls, self::BATCH) as $batch) {
            if (! $this->send($batch)) {
                return 0;
            }
        }

        Cache::forever(self::LAST_KEY, $started);

        return count($urls);
    }

    /** @param  list<string>  $urls */
    public function send(array $urls): bool
    {
        $host = (string) parse_url((string) config('shop.url'), PHP_URL_HOST);

        try {
            return Http::timeout(10)->acceptJson()->post(self::ENDPOINT, [
                'host' => $host,
                'key' => self::key(),
                'keyLocation' => shop_url(self::key().'.txt'),
                'urlList' => $urls,
            ])->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
