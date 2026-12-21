<?php

namespace App\Domain\ScentFinder;

/**
 * How one product meets the five answers (decision 0118): how many it
 * matches and, honestly, how it differs (“daha yoğun”, “isli”). The card's
 * status line says both (pages_shop.py › finder_note).
 */
final readonly class FinderMatch
{
    /** @param  list<string>  $misses  how it differs, in question order */
    public function __construct(public int $matches, public array $misses) {}

    /**
     * The product card's status line: [text, tone] (success when every
     * answer matches, info otherwise). The separator stays at the end of
     * its line (a no-break space before “·”), never opens the next one.
     *
     * @return array{0: string, 1: string}
     */
    public function note(): array
    {
        $count = match ($this->matches) {
            5 => __('5 yanıtınızın 5’i uyuyor'),
            4 => __('5 yanıtınızın 4’ü uyuyor'),
            3 => __('5 yanıtınızın 3’ü uyuyor'),
            2 => __('5 yanıtınızın 2’si uyuyor'),
            default => __('5 yanıtınızın 1’i uyuyor'),
        };

        if ($this->misses === []) {
            return [$count, 'success'];
        }

        return [__(":matches\u{00A0}· :misses", ['matches' => $count, 'misses' => implode(', ', $this->misses)]), 'info'];
    }
}
