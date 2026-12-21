<?php

namespace App\Domain\Notifications\Push;

use App\Models\PushSubscription;
use App\Models\User;
use Throwable;

/** The customer's browsers: whether push is on, and one message to all of them. */
final class WebPushes
{
    public function __construct(private PushGateway $gateway) {}

    public static function enabled(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    public static function reaches(?User $user): bool
    {
        return self::enabled() && $user !== null && PushSubscription::query()->where('user_id', $user->id)->exists();
    }

    /** True when at least one browser took the message; browsers that are gone are forgotten. */
    public function send(User $user, PushMessage $message): bool
    {
        $subscriptions = PushSubscription::query()->where('user_id', $user->id)->get();

        if (! self::enabled() || $subscriptions->isEmpty()) {
            return false;
        }

        try {
            $results = collect($this->gateway->deliver($subscriptions, $message));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        PushSubscription::query()->whereIn('endpoint_hash', $results->filter(fn (string $result): bool => $result === PushGateway::GONE)->keys())->delete();

        $sent = $results->filter(fn (string $result): bool => $result === PushGateway::SENT)->keys();
        PushSubscription::query()->whereIn('endpoint_hash', $sent)->update(['last_used_at' => now()]);

        return $sent->isNotEmpty();
    }
}
