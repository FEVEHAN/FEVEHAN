<?php

namespace App\Observers;

use App\Domain\Content\MarkupForm;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps a value as it is stored when a save only writes it another way: a
 * text in the editor's form of the same markup (App\Domain\Content\MarkupForm),
 * a setting with its keys in another order, nothing written as null where
 * an empty list stood. The record then has nothing to update, so a form
 * saved untouched moves no "updated" time and leaves no line in the
 * activity log. Registered by AdminServiceProvider for the models listed
 * there.
 */
class UnchangedValueObserver
{
    public function saving(Model $model): void
    {
        if (! $model->exists) {
            return;
        }

        $attributes = $model->getAttributes();
        $kept = false;

        foreach ($model->getDirty() as $column => $new) {
            $stored = $model->getRawOriginal($column);

            if ($this->writtenAnotherWay($stored, $new)) {
                $attributes[$column] = $stored;
                $kept = true;
            }
        }

        if ($kept) {
            $model->setRawAttributes($attributes);
        }
    }

    /** Whether the new raw value of a column says what the stored one says. Only texts and JSON are weighed. */
    private function writtenAnotherWay(mixed $stored, mixed $new): bool
    {
        if (($stored !== null && ! is_string($stored)) || ($new !== null && ! is_string($new))) {
            return false;
        }

        $stored = $this->decoded($stored);
        $new = $this->decoded($new);

        if ($this->isEmpty($stored) && $this->isEmpty($new)) {
            return true;
        }

        return $this->same($stored, $new);
    }

    private function decoded(?string $value): mixed
    {
        return $value !== null && in_array($value[0] ?? '', ['{', '['], true) && json_validate($value) ? json_decode($value, true) : $value;
    }

    /** Nothing, or a structure that holds nothing ({"tr": [], "en": null}). */
    private function isEmpty(mixed $value): bool
    {
        if (is_array($value)) {
            return array_filter($value, fn (mixed $item): bool => ! $this->isEmpty($item)) === [];
        }

        return $value === null || $value === '';
    }

    /** The same keys with the same values, in any order of keys; two texts by what they say. */
    private function same(mixed $stored, mixed $new): bool
    {
        if ($stored === $new) {
            return true;
        }

        if (is_array($stored) && is_array($new)) {
            if (count($stored) !== count($new) || array_diff_key($stored, $new) !== []) {
                return false;
            }

            foreach ($stored as $key => $value) {
                if (! $this->same($value, $new[$key])) {
                    return false;
                }
            }

            return true;
        }

        if (is_string($stored) && is_string($new) && (str_contains($stored, '<') || str_contains($new, '<'))) {
            return MarkupForm::same($stored, $new);
        }

        return false;
    }
}
