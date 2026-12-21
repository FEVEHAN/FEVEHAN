<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Seed data generated from the design system (design-system/src: data.py,
 * pages_*.py, the English templates and lang/en.json) into
 * database/data/seed/*.json, so the shop starts with the same catalogue,
 * texts and legal pages the design system shows.
 */
trait ReadsSeedData
{
    /** @return array<array-key, mixed> */
    protected function seedData(string $name): array
    {
        // The tests point a file at their own fixture: the shop's real catalogue changes with the shop.
        $path = config("shop.seed.{$name}") ?? database_path("data/seed/{$name}.json");

        if (! File::exists($path)) {
            throw new RuntimeException("Seed data missing: {$path}");
        }

        return json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
