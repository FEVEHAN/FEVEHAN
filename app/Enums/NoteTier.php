<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a note sits in a scent (data.py › NOTE_TIERS). A note's usual tier
 * is scent_notes.tier (0, 1, 2 = index()); its tier in one product is
 * product_scent_note.tier (top, heart, base).
 */
enum NoteTier: string implements HasLabel
{
    use HasLabelOptions;

    case Top = 'top';
    case Heart = 'heart';
    case Base = 'base';

    public function label(): string
    {
        return match ($this) {
            self::Top => __('Üst Notalar'),
            self::Heart => __('Orta Notalar'),
            self::Base => __('Alt Notalar'),
        };
    }

    /** When the tier is smelt (NOTE_TIERS › when). */
    public function when(): string
    {
        return match ($this) {
            self::Top => __('İlk 15 Dakika'),
            self::Heart => __('1–3 Saat'),
            self::Base => __('Saatlerce'),
        };
    }

    public function index(): int
    {
        return match ($this) {
            self::Top => 0,
            self::Heart => 1,
            self::Base => 2,
        };
    }

    public static function fromIndex(int $index): self
    {
        return [self::Top, self::Heart, self::Base][$index] ?? self::Heart;
    }
}
