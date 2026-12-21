<?php

namespace App\Enums\Concerns;

/**
 * Shared helpers of the labelled enums: Filament reads getLabel(), forms
 * and filters read options() (code => translated label).
 */
trait HasLabelOptions
{
    public function getLabel(): string
    {
        return $this->label();
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
