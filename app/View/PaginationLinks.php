<?php

namespace App\View;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * The addresses and the page window of <x-pagination>.
 *
 * Every storefront address ends with a slash (EnsureTrailingSlash answers
 * the other form with a 301), but the paginator builds its links from
 * Request::url(), which drops it: the links get it back here. The first
 * page is the address itself, without ?page=1, so it has one URL.
 */
final class PaginationLinks
{
    public function __construct(private readonly Paginator $paginator) {}

    /** The address of a page: trailing slash, the paginator's query and fragment, no page=1. */
    public function url(int $page): string
    {
        [$address, $fragment] = array_pad(explode('#', $this->paginator->url(max(1, $page)), 2), 2, null);
        [$path, $query] = array_pad(explode('?', $address, 2), 2, '');

        parse_str($query, $parameters);

        if ($page <= 1) {
            unset($parameters[$this->paginator->getPageName()]);
        }

        $query = Arr::query($parameters);

        return Str::finish($path, '/').($query !== '' ? '?'.$query : '').($fragment !== null ? '#'.$fragment : '');
    }

    public function previous(): ?string
    {
        return $this->paginator->onFirstPage() ? null : $this->url($this->paginator->currentPage() - 1);
    }

    public function next(): ?string
    {
        return $this->paginator->hasMorePages() ? $this->url($this->paginator->currentPage() + 1) : null;
    }

    /**
     * The page numbers to show, with null for a gap (“…”): the first and
     * the last page, the current one and $eachSide pages around it
     * (styleguide › Pagination: ‹ 1 2 … 8 ›). A gap of a single page shows
     * that page instead.
     *
     * @return list<int|null>
     */
    public function window(int $eachSide = 0): array
    {
        $current = $this->paginator->currentPage();
        $last = $this->paginator instanceof LengthAwarePaginator ? $this->paginator->lastPage() : $current + ($this->paginator->hasMorePages() ? 1 : 0);

        $pages = array_unique(array_filter(
            [1, ...range(max(1, $current - $eachSide), min($last, $current + $eachSide)), $last],
            fn (int $page): bool => $page >= 1 && $page <= $last,
        ));
        sort($pages);

        $window = [];
        $previous = 0;

        foreach ($pages as $page) {
            if ($page - $previous === 2) {
                $window[] = $page - 1;
            } elseif ($page - $previous > 2) {
                $window[] = null;
            }

            $window[] = $page;
            $previous = $page;
        }

        return $window;
    }
}
