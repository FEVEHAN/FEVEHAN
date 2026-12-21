<?php

namespace App\Domain\Notifications\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Collection;

/** Sends a message to browsers; the answer says what became of each. */
interface PushGateway
{
    public const SENT = 'sent';

    /** The browser took its permission back or is gone: the row is deleted. */
    public const GONE = 'gone';

    public const FAILED = 'failed';

    /**
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @return array<string, string> endpoint_hash => SENT, GONE or FAILED
     */
    public function deliver(Collection $subscriptions, PushMessage $message): array;
}
