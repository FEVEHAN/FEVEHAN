<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Careers;
use App\View\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Careers (pages_info.py › careers): the open positions (Careers) with
 * their JobPosting JSON-LD, the working hours and the careers address
 * for the open application.
 */
class CareersPage implements ContentPage
{
    public function __construct(private Careers $careers, private Storefront $storefront) {}

    /**
     * @return array{jobs: Collection<int, array<string, mixed>>, jobsLd: list<array<string, mixed>>, hours: string, careersMail: string}
     */
    public function data(Request $request): array
    {
        $jobs = $this->careers->open();

        return [
            'jobs' => $jobs,
            'jobsLd' => $jobs->map(fn (array $job): array => Careers::jsonLd($job))->all(),
            'hours' => $this->storefront->hours(),
            'careersMail' => (string) config('shop.company.careers'),
        ];
    }
}
