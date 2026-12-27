<?php

namespace App\Http\Controllers\Shop;

use App\Models\Campaign;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Campaigns (design-system/src/pages_promo.py › campaigns, campaign_expired;
 * decision 0096).
 *
 * index: every campaign running today, the one that ends first large
 * (the featured one, else the first by end date), the rest in a grid; how a
 * code is used; the campaigns that have ended (their addresses keep
 * working); the newsletter band.
 *
 * show (/kampanyalar/{campaign}/): an ended campaign's address keeps
 * working for the links in old e-mails and ads: it says so at once and
 * offers everything valid now (campaign-expired). A running campaign has
 * no page of its own: its address shows the campaigns page with that
 * campaign large (200, no redirect before launch; the canonical address is
 * the campaigns page), and becomes the ended page later. An address written with the other language's slug answers as
 * this language's address does (200 in the language of the address, its
 * canonical the campaign's own address; no redirect between the two); an
 * inactive or not yet started campaign is 404.
 */
class CampaignController
{
    public function index(): View
    {
        [$featured, $others] = $this->running();

        return view('pages.shop.campaigns', [
            'featured' => $featured,
            'campaigns' => $others,
            'ended' => Campaign::query()->ended()->where('is_active', true)->get(),
        ]);
    }

    public function show(Request $request, Campaign $campaign): View
    {
        abort_unless($campaign->is_active && ($campaign->starts_at === null || $campaign->starts_at->isPast()), 404);

        [$featured, $others] = $this->running();

        if (! $campaign->is_ended) {
            Locales::setAlternates(collect(Locales::all())->mapWithKeys(fn (string $code): array => [$code => Locales::in($code, fn (): string => route('campaigns'))])->all());

            return view('pages.shop.campaigns', [
                'featured' => $campaign,
                'campaigns' => collect([$featured])->filter()->merge($others)->reject(fn (Campaign $other): bool => $other->is($campaign))->values(),
                'ended' => Campaign::query()->ended()->where('is_active', true)->get(),
            ]);
        }

        return view('pages.shop.campaign-expired', [
            'campaign' => $campaign,
            'featured' => $featured,
            'campaigns' => $others,
        ]);
    }

    /**
     * The campaigns running today: the featured one (else the one that ends
     * first) and the others in their order.
     *
     * @return array{0: Campaign|null, 1: Collection<int, Campaign>}
     */
    private function running(): array
    {
        $current = Campaign::query()->current()->get();

        $featured = $current->firstWhere('is_featured', true)
            ?? $current->filter(fn (Campaign $campaign): bool => $campaign->ends_at !== null)->sortBy('ends_at')->first()
            ?? $current->first();

        return [$featured, $current->reject(fn (Campaign $campaign): bool => $featured !== null && $campaign->is($featured))->values()];
    }
}
