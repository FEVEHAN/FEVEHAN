<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\BoxSet;
use Illuminate\Http\Request;

/**
 * Build your own set: the page around <livewire:box-builder /> reads the
 * set's discount for its title line and promises.
 */
class BoxBuilderPage implements ContentPage
{
    public function __construct(private BoxSet $set) {}

    /**
     * @return array{discount: string, size: int}
     */
    public function data(Request $request): array
    {
        return [
            'discount' => percent($this->set->discount()),
            'size' => $this->set->size(),
        ];
    }
}
