<?php

namespace App\Http\Controllers\Account;

use App\Domain\Notifications\Push\WebPushes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\PushSubscriptionRequest;
use App\Models\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** “Anlık Bildirimler” on the communication page: this browser's subscription, saved and removed. */
class PushSubscriptionController extends Controller
{
    public function store(PushSubscriptionRequest $request): Response
    {
        abort_unless(WebPushes::enabled(), 404);

        $userId = $request->user()->id;
        $endpoint = (string) $request->validated('endpoint');

        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hash($endpoint)],
            [
                'user_id' => $userId,
                'endpoint' => $endpoint,
                'public_key' => rtrim((string) $request->validated('keys.p256dh'), '='),
                'auth_token' => rtrim((string) $request->validated('keys.auth'), '='),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        $kept = PushSubscription::query()->where('user_id', $userId)->latest('updated_at')->latest('id')->limit(PushSubscription::PER_USER)->pluck('id');
        PushSubscription::query()->where('user_id', $userId)->whereNotIn('id', $kept)->delete();

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        PushSubscription::query()
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', PushSubscription::hash((string) $request->input('endpoint')))
            ->delete();

        return response()->noContent();
    }
}
