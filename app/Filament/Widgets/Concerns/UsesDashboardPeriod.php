<?php

namespace App\Filament\Widgets\Concerns;

use App\Domain\Reports\Period;
use App\Enums\UserRole;
use App\Models\User;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Throwable;

/**
 * A dashboard widget that follows the period chosen at the top of the page
 * (default: the last 7 days) and is for the administrator only, like the
 * sales figures themselves.
 */
trait UsesDashboardPeriod
{
    use InteractsWithPageFilters;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin && $user->role === UserRole::Admin;
    }

    protected function period(): Period
    {
        try {
            return Period::fromPreset(
                $this->pageFilters['period'] ?? '7d',
                $this->pageFilters['from'] ?? null,
                $this->pageFilters['until'] ?? null,
            );
        } catch (Throwable) {
            return Period::fromPreset('7d');
        }
    }
}
