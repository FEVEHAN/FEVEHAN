<?php

namespace App\Domain\Notifications\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** The browsers' push services (RFC 8030, VAPID RFC 8292), with encrypted messages (RFC 8291). */
final class WebPushGateway implements PushGateway
{
    public function deliver(Collection $subscriptions, PushMessage $message): array
    {
        $client = new WebPush(['VAPID' => [
            'subject' => (string) (config('webpush.subject') ?: 'mailto:'.config('shop.company.email')),
            'publicKey' => (string) config('webpush.public_key'),
            'privateKey' => (string) config('webpush.private_key'),
        ]], ['TTL' => (int) config('webpush.ttl')]);

        foreach ($subscriptions as $subscription) {
            $client->queueNotification(
                new Subscription($subscription->endpoint, $subscription->public_key, $subscription->auth_token, ContentEncoding::aes128gcm),
                $message->payload(),
            );
        }

        $results = [];

        foreach ($client->flush() as $report) {
            $results[PushSubscription::hash($report->getEndpoint())] = match (true) {
                $report->isSuccess() => self::SENT,
                $report->isSubscriptionExpired() => self::GONE,
                default => self::FAILED,
            };

            if (! $report->isSuccess() && ! $report->isSubscriptionExpired()) {
                Log::warning('Web push failed.', ['host' => parse_url($report->getEndpoint(), PHP_URL_HOST), 'status' => $report->getResponse()?->getStatusCode()]);
            }
        }

        return $results;
    }
}
