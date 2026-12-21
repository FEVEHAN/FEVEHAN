<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A record whose changes in the panel are written to the activity log
 * (App\Observers\ActivityObserver) and shown on its page.
 *
 * @mixin Model
 */
trait Audited
{
    /** @return MorphMany<ActivityLog, $this> */
    public function activities(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('created_at')->latest('id');
    }
}
