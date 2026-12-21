<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Horizon (/horizon): the queue's dashboard when QUEUE_CONNECTION=redis
 * (docs/20-architecture/10-stack.md). Outside the local environment only
 * the administrator opens it, with the panel's session.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user !== null && $user->is_admin && $user->role === UserRole::Admin);
    }
}
