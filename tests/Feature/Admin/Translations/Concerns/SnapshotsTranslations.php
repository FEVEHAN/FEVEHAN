<?php

namespace Tests\Feature\Admin\Translations\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The raw rows of every table that holds translated record content, so a
 * test can say exactly what a save changed: table › id › column, the stored
 * JSON byte for byte.
 */
trait SnapshotsTranslations
{
    /** @var list<string> */
    protected array $translatedTables = [
        'products', 'product_variants', 'product_images', 'product_types', 'categories', 'scents', 'scent_families',
        'scent_notes', 'occasions', 'campaigns', 'coupons', 'blog_posts', 'blog_categories', 'authors', 'pages',
        'slugs', 'slug_redirects',
    ];

    /** Columns a save may touch without changing any content ("sort": a repeater renumbers its rows from 1). */
    private const VOLATILE = ['updated_at', 'search_text', 'sort'];

    /**
     * Every row as it is stored. A JSON value is kept byte for byte, except
     * that "nothing written" has one form: an empty leaf (null, "", [])
     * is left out, a value with nothing left is null, and the keys of an
     * object are in one order. So {"tr": null} and null are the same, and
     * any text that changes is seen.
     *
     * @param  list<string>|null  $tables
     * @return array<string, array<int|string, array<string, mixed>>>
     */
    protected function snapshot(?array $tables = null): array
    {
        $snapshot = [];

        foreach ($tables ?? $this->translatedTables as $table) {
            $snapshot[$table] = [];

            foreach (DB::table($table)->orderBy('id')->get() as $row) {
                $row = (array) $row;

                foreach (self::VOLATILE as $column) {
                    unset($row[$column]);
                }

                foreach ($row as $column => $value) {
                    if (is_string($value) && $value !== '' && in_array($value[0], ['{', '['], true) && is_array($decoded = json_decode($value, true))) {
                        $decoded = $this->withoutEmptyLeaves($decoded);
                        $row[$column] = $decoded === null ? null : json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }

                $snapshot[$table][$row['id']] = $row;
            }
        }

        return $snapshot;
    }

    private function withoutEmptyLeaves(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value === '' ? null : $value;
        }

        $clean = [];

        foreach ($value as $key => $inner) {
            $inner = $this->withoutEmptyLeaves($inner);

            if ($inner !== null) {
                $clean[$key] = $inner;
            }
        }

        if (! array_is_list($clean)) {
            ksort($clean);
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * What differs between two snapshots, one line per column.
     *
     * @param  array<string, array<int|string, array<string, mixed>>>  $before
     * @param  array<string, array<int|string, array<string, mixed>>>  $after
     * @return list<string>
     */
    protected function differences(array $before, array $after): array
    {
        $lines = [];

        foreach ($before as $table => $rows) {
            foreach ($rows as $id => $row) {
                if (! isset($after[$table][$id])) {
                    $lines[] = "{$table}#{$id}: row gone";

                    continue;
                }

                foreach ($row as $column => $value) {
                    $now = $after[$table][$id][$column] ?? null;

                    if ($now !== $value) {
                        array_push($lines, ...$this->columnDifferences("{$table}#{$id}.{$column}", $value, $now));
                    }
                }
            }

            foreach (array_diff_key($after[$table] ?? [], $rows) as $id => $row) {
                $lines[] = "{$table}#{$id}: new row ".$this->shorten(json_encode($row, JSON_UNESCAPED_UNICODE));
            }
        }

        return $lines;
    }

    /**
     * A changed column, leaf by leaf when it holds JSON ("details.en.care.0").
     *
     * @return list<string>
     */
    private function columnDifferences(string $name, mixed $before, mixed $after): array
    {
        $old = is_string($before) ? json_decode($before, true) : null;
        $new = is_string($after) ? json_decode($after, true) : null;

        if (! is_array($old) && ! is_array($new)) {
            return ["{$name}: ".$this->shorten($before).' → '.$this->shorten($after)];
        }

        $old = Arr::dot((array) $old);
        $new = Arr::dot((array) $new);
        $lines = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $path) {
            $was = array_key_exists($path, $old) ? $this->shorten($old[$path]) : '(none)';
            $is = array_key_exists($path, $new) ? $this->shorten($new[$path]) : '(none)';

            if (is_string($old[$path] ?? null) && is_string($new[$path] ?? null) && $old[$path] !== $new[$path]) {
                [$was, $is] = $this->aroundFirstDifference($old[$path], $new[$path]);
            }

            if ($was !== $is) {
                $lines[] = "{$name} › {$path}: {$was} → {$is}";
            }
        }

        return $lines !== [] ? $lines : ["{$name}: same content, other bytes: ".$this->shorten($before).' → '.$this->shorten($after)];
    }

    /**
     * Two texts from a little before the first character that differs.
     *
     * @return array{0: string, 1: string}
     */
    private function aroundFirstDifference(string $before, string $after): array
    {
        $at = 0;
        $length = min(mb_strlen($before), mb_strlen($after));

        while ($at < $length && mb_substr($before, $at, 1) === mb_substr($after, $at, 1)) {
            $at++;
        }

        $from = max(0, $at - 40);

        return ['…'.mb_substr($before, $from, 120).'… ['.mb_strlen($before).']', '…'.mb_substr($after, $from, 120).'… ['.mb_strlen($after).']'];
    }

    private function shorten(mixed $value): string
    {
        $text = is_scalar($value) || $value === null ? var_export($value, true) : (string) json_encode($value, JSON_UNESCAPED_UNICODE);

        if (mb_strlen($text) <= 160) {
            return $text;
        }

        return mb_substr($text, 0, 80).' … '.mb_substr($text, -60).' ['.mb_strlen($text).']';
    }
}
