<?php

/*
|--------------------------------------------------------------------------
| Web push (docs/30-operations/60-web-push.md)
|--------------------------------------------------------------------------
|
| The VAPID key pair that signs the shop's notifications: made once with
| `php artisan webpush:keys` and never changed (every browser would have to
| say yes again). Without the keys the feature is off and nothing of it
| shows.
|
*/

return [

    'subject' => env('WEBPUSH_SUBJECT'),

    'public_key' => env('WEBPUSH_PUBLIC_KEY'),

    'private_key' => env('WEBPUSH_PRIVATE_KEY'),

    /* Seconds a push service keeps a message for a browser that is off. */
    'ttl' => 86400,

    /*
     * The push services of the browsers. The server sends a request to the
     * address a browser gives, so only these hosts (and their subdomains)
     * are accepted.
     */
    'hosts' => ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'],

];
