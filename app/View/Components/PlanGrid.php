<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * <x-plan-grid>: plan cards side by side at one height (ul.plan-grid). Each
 * <x-plan-card> in its slot sees inPlanGrid through @aware and draws its
 * own <li>, so the page writes only the cards.
 */
class PlanGrid extends Component
{
    public bool $inPlanGrid = true;

    public function render(): View|Closure|string
    {
        return view('components.plan-grid');
    }
}
