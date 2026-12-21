<?php

namespace App\Domain\Orders;

use App\Models\RecordCounter;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Record numbers (docs/20-architecture/15-laravel-build.md § 8): a yearly
 * counter per prefix, ORD-2026-000123; the customer number has no year,
 * MUS-000123. The counter row is locked while it is increased, so two
 * requests never get the same number. Shown upper case, lower case in URLs.
 */
class RecordNumber
{
    /** Prefixes and what they number. */
    public const PREFIXES = [
        'ORD' => 'order',
        'IAD' => 'return',
        'ABN' => 'subscription',
        'TLP' => 'contact request',
        'KRM' => 'corporate quote',
        'KVKK' => 'KVKK request',
        'HF' => 'gift receipt',
        'MUS' => 'customer',
    ];

    /** Prefixes without a year in the number. */
    public const YEARLESS = ['MUS'];

    public const DIGITS = 6;

    public static function next(string $prefix): string
    {
        $prefix = self::prefix($prefix);
        $year = self::year($prefix);

        $value = DB::transaction(function () use ($prefix, $year): int {
            RecordCounter::query()->insertOrIgnore([
                'prefix' => $prefix,
                'year' => $year,
                'value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = RecordCounter::query()
                ->where('prefix', $prefix)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $counter->increment('value');

            return $counter->value;
        });

        return self::format($prefix, $value, $year);
    }

    /** The number for a value: format('ORD', 318, 2026) → ORD-2026-000318. */
    public static function format(string $prefix, int $value, ?int $year = null): string
    {
        $prefix = self::prefix($prefix);
        $number = str_pad((string) $value, self::DIGITS, '0', STR_PAD_LEFT);

        if (in_array($prefix, self::YEARLESS, true)) {
            return "{$prefix}-{$number}";
        }

        return "{$prefix}-".($year ?? (int) now()->format('Y'))."-{$number}";
    }

    /**
     * Moves a counter forward to at least the value of an existing number
     * (imports, seed data), so next() never hands out a number in use.
     */
    public static function reserve(string $number): void
    {
        $parsed = self::parse($number);

        if ($parsed === null) {
            throw new InvalidArgumentException("Not a record number: {$number}");
        }

        DB::transaction(function () use ($parsed): void {
            RecordCounter::query()->insertOrIgnore([
                'prefix' => $parsed['prefix'],
                'year' => $parsed['year'],
                'value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            RecordCounter::query()
                ->where('prefix', $parsed['prefix'])
                ->where('year', $parsed['year'])
                ->where('value', '<', $parsed['value'])
                ->lockForUpdate()
                ->update(['value' => $parsed['value'], 'updated_at' => now()]);
        });
    }

    /**
     * @return array{prefix: string, year: int, value: int}|null
     */
    public static function parse(string $number): ?array
    {
        if (preg_match('/^([A-Z]+)-(?:(\d{4})-)?(\d+)$/', strtoupper(trim($number)), $matches) !== 1) {
            return null;
        }

        if (! array_key_exists($matches[1], self::PREFIXES)) {
            return null;
        }

        $yearless = in_array($matches[1], self::YEARLESS, true);

        if ($yearless === ($matches[2] !== '')) {
            return null;
        }

        return [
            'prefix' => $matches[1],
            'year' => $yearless ? 0 : (int) $matches[2],
            'value' => (int) $matches[3],
        ];
    }

    private static function prefix(string $prefix): string
    {
        $prefix = strtoupper($prefix);

        if (! array_key_exists($prefix, self::PREFIXES)) {
            throw new InvalidArgumentException("Unknown record number prefix: {$prefix}");
        }

        return $prefix;
    }

    private static function year(string $prefix): int
    {
        return in_array($prefix, self::YEARLESS, true) ? 0 : (int) now()->format('Y');
    }
}
