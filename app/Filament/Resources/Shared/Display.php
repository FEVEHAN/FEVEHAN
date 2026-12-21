<?php

namespace App\Filament\Resources\Shared;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * The panel's display formats, the same as the storefront's
 * (app/Support/helpers.php): amounts are kuruş on the model and
 * "1.250,00 TL" on screen; a moment reads "17 Aralık 2026, 14:00".
 */
final class Display
{
    public static function money(int|float|null $kurus): string
    {
        return $kurus === null ? __('Yok') : money((int) $kurus);
    }

    /** A time of day reads 19:23 everywhere: panel, storefront and e-mails. */
    public static function time(DateTimeInterface|string|null $moment): ?string
    {
        return blank($moment) ? null : Carbon::parse($moment)->format('H:i');
    }

    public static function dateTime(DateTimeInterface|string|null $moment): ?string
    {
        if (blank($moment)) {
            return null;
        }

        return date_text($moment, 'long').', '.self::time($moment);
    }

    public static function date(DateTimeInterface|string|null $day): ?string
    {
        return blank($day) ? null : date_text($day, 'long');
    }

    /** Kuruş to the lira a form field shows (125000 → 1250.00). */
    public static function toLira(int|float|null $kurus): ?float
    {
        return $kurus === null ? null : round($kurus / 100, 2);
    }

    /** Lira typed in a form to kuruş (1250,5 → 125050). */
    public static function toKurus(int|float|string|null $lira): ?int
    {
        if ($lira === null || $lira === '') {
            return null;
        }

        return (int) round((float) str_replace(',', '.', (string) $lira) * 100);
    }
}
