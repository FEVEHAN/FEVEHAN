<?php

namespace App\Domain\Notifications\Push;

use Illuminate\Support\Str;

/** A notification: a title of at most 40 characters, a text of at most 120, and the page it opens. */
final readonly class PushMessage
{
    public string $title;

    public string $body;

    public function __construct(string $title, string $body, public string $url, public string $tag, public string $locale = 'tr')
    {
        $this->title = Str::limit(trim($title), 39, '…');
        $this->body = Str::limit(trim($body), 119, '…');
    }

    public function payload(): string
    {
        return json_encode([
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'tag' => $this->tag,
            'lang' => $this->locale,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
