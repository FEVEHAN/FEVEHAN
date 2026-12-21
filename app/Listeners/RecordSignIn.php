<?php

namespace App\Listeners;

use App\Domain\Auth\SignInRecorder;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Every sign-in is written to the history and its device recognised
 * (a new device sends NewDeviceLogin); a wrong password for an existing
 * account is written as a blocked attempt (App\Domain\Auth\SignInRecorder).
 */
class RecordSignIn
{
    public function __construct(private SignInRecorder $recorder, private Request $request) {}

    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->recorder->succeeded($event->user, $this->request, $event->remember);
        }
    }

    public function handleFailed(Failed $event): void
    {
        if ($event->user instanceof User) {
            $this->recorder->failed($event->user, $this->request);
        }
    }
}
