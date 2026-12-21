<?php

namespace App\Domain\Newsletter;

use App\Enums\NewsletterAudience;
use App\Models\Newsletter;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Support\Localization\Locales;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The people of the chosen audiences, each address once: the subscribers
 * first, then the customers who are not already among them. Someone who
 * unsubscribed is in neither, and neither is an account being closed.
 */
final readonly class AudienceQuery
{
    /** @param  list<NewsletterAudience>  $audiences */
    public function __construct(
        private array $audiences,
        private string $locale = 'tr',
        private ?CarbonInterface $until = null,
    ) {}

    /** The newsletter's people; once it has started, the ones who were there when it did. */
    public static function for(Newsletter $newsletter): self
    {
        return new self($newsletter->audienceList(), $newsletter->locale, $newsletter->started_at);
    }

    /** @return Builder<NewsletterSubscriber> */
    public function subscribers(): Builder
    {
        return NewsletterSubscriber::query()
            ->where(fn (Builder $query) => $this->chosen($query->getQuery()))
            ->when($this->locales() !== null, fn (Builder $query) => $query->whereIn('locale', $this->locales()))
            ->when($this->until, fn (Builder $query) => $query->where('created_at', '<=', $this->until));
    }

    /** @return Builder<User> */
    public function customers(): Builder
    {
        $query = User::query()->customers()
            ->where('marketing_email', true)
            ->whereNotNull('email')
            ->whereNull('deletion_requested_at')
            ->when($this->locales() !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('locale', $this->locales())
                ->when($this->locale === Locales::DEFAULT, fn (Builder $query) => $query->orWhereNull('locale'))))
            ->when($this->until, fn (Builder $query) => $query->where('created_at', '<=', $this->until));

        if (! in_array(NewsletterAudience::Customers, $this->audiences, true)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereNotExists(fn (QueryBuilder $exists) => $exists->from('newsletter_subscribers')
            ->whereColumn('newsletter_subscribers.email', 'users.email')
            ->where(fn (QueryBuilder $either) => $either
                ->where(fn (QueryBuilder $left) => $left->whereNotNull('unsubscribed_at')
                    ->where(fn (QueryBuilder $later) => $later->whereNull('users.marketing_consented_at')
                        ->orWhereColumn('unsubscribed_at', '>', 'users.marketing_consented_at')))
                ->orWhere(fn (QueryBuilder $listed) => $this->chosen($listed)
                    ->when($this->locales() !== null, fn (QueryBuilder $same) => $same->whereIn('newsletter_subscribers.locale', $this->locales())))));
    }

    public function count(): int
    {
        return $this->subscribers()->count() + $this->customers()->count();
    }

    /** Subscriptions of the chosen kinds that have not ended. */
    private function chosen(QueryBuilder $query): QueryBuilder
    {
        $confirmed = in_array(NewsletterAudience::Confirmed, $this->audiences, true);
        $pending = in_array(NewsletterAudience::Pending, $this->audiences, true);

        if (! $confirmed && ! $pending) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereNull('unsubscribed_at')->where(fn (QueryBuilder $kinds) => $kinds
            ->when($confirmed, fn (QueryBuilder $kind) => $kind->orWhereNotNull('confirmed_at'))
            ->when($pending, fn (QueryBuilder $kind) => $kind->orWhere(fn (QueryBuilder $waiting) => $waiting->whereNull('confirmed_at')->whereNotNull('consented_at'))));
    }

    /**
     * With one language open everyone gets the newsletter; with more, only
     * the people who chose its language.
     *
     * @return list<string>|null
     */
    private function locales(): ?array
    {
        return count(Locales::all()) > 1 ? [$this->locale] : null;
    }
}
