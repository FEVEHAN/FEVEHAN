<?php

namespace App\Observers;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes what a panel member changes to the activity log: the event, the
 * record and, for an update, the columns that changed with the old and the
 * new value. Only a signed-in panel member is recorded (the shop's own
 * work, such as an order paying, is not); secrets are never written and
 * long values are cut. Registered by AdminServiceProvider for the models
 * listed there.
 */
class ActivityObserver
{
    /** Columns never written, whatever the model. */
    private const HIDDEN = [
        'password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes',
        'updated_at', 'created_at', 'deleted_at', 'national_id', 'search_text',
    ];

    /** A setting whose key says it is a secret keeps its value out of the log. */
    private const SECRET_KEY = '/(secret|token|password|api[_-]?key|private|iban|credential)/i';

    private const VALUE_LIMIT = 300;

    public function created(Model $model): void
    {
        $this->write('created', $model, $this->values($model, $model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = [];

        foreach ($this->visible($model->getChanges(), $model) as $column => $new) {
            $changes[$column] = [
                'old' => $this->cut($model->getRawOriginal($column), $model, $column),
                'new' => $this->cut($new, $model, $column),
            ];
        }

        if ($changes !== []) {
            $this->write('updated', $model, $changes);
        }
    }

    public function deleted(Model $model): void
    {
        if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
            return;
        }

        $this->write('deleted', $model);
    }

    public function restored(Model $model): void
    {
        $this->write('restored', $model);
    }

    public function forceDeleted(Model $model): void
    {
        $this->write('force_deleted', $model);
    }

    /**
     * @param  array<string, mixed>|null  $changes
     */
    private function write(string $event, Model $model, ?array $changes = null): void
    {
        $actor = auth()->user();

        if (! $actor instanceof User || ! $actor->is_admin) {
            return;
        }

        ActivityLog::query()->create([
            'user_id' => $actor->getKey(),
            'event' => $event,
            'subject_type' => $model->getMorphClass(),
            'subject_id' => $model->getKey(),
            'subject_label' => $this->label($model),
            'changes' => $changes === [] ? null : $changes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function visible(array $attributes, Model $model): array
    {
        return array_diff_key($attributes, array_flip(self::HIDDEN), array_flip($model->getHidden()));
    }

    /**
     * What a new record starts with: the filled columns, as the new value.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, array{old: null, new: mixed}>
     */
    private function values(Model $model, array $attributes): array
    {
        $values = [];

        foreach ($this->visible($attributes, $model) as $column => $value) {
            if ($value !== null && $value !== '') {
                $values[$column] = ['old' => null, 'new' => $this->cut($value, $model, $column)];
            }
        }

        return $values;
    }

    private function cut(mixed $value, Model $model, string $column): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($model instanceof Setting && $column === 'value' && preg_match(self::SECRET_KEY, (string) $model->getAttribute('key'))) {
            return '••••';
        }

        $text = is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);

        return Str::limit($text, self::VALUE_LIMIT, '…');
    }

    /** A readable name for the record that outlives it. */
    private function label(Model $model): string
    {
        $attributes = $model->getAttributes();

        foreach (['name', 'title', 'number', 'key', 'code', 'sku', 'email', 'phrase'] as $column) {
            if (! array_key_exists($column, $attributes) || blank($attributes[$column])) {
                continue;
            }

            $value = method_exists($model, 'translate') && in_array($column, ['name', 'title'], true)
                ? $model->translate($column, 'tr')
                : $attributes[$column];
            $value = is_scalar($value) ? (string) $value : '';

            if ($value !== '') {
                return Str::limit($value, 180, '…');
            }
        }

        return '#'.$model->getKey();
    }
}
