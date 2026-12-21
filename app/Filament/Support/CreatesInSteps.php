<?php

namespace App\Filament\Support;

use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Wizard\Step;

/**
 * A new record is entered step by step (Filament's wizard): the parts of
 * the resource's form, each as one step. The same parts sit one under the
 * other on the edit page, so nothing is asked twice and nothing is left out.
 */
trait CreatesInSteps
{
    use HasWizard;

    /**
     * The form's parts, each under its Turkish name.
     *
     * @return array<string, Component>
     */
    abstract protected function formParts(): array;

    /** @return array<int, Step> */
    protected function getSteps(): array
    {
        $steps = [];

        foreach ($this->formParts() as $label => $part) {
            $steps[] = Step::make(__($label))->schema([$part]);
        }

        return $steps;
    }
}
