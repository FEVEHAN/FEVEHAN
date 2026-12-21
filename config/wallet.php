<?php

/*
|--------------------------------------------------------------------------
| Apple Wallet and Google Wallet cards
|--------------------------------------------------------------------------
|
| App\Domain\Wallet. The membership card and the gift card in the phone's
| wallet. Nothing shows in the shop until a side has all its keys:
|
| - Apple: a Pass Type ID certificate and its key (PEM), Apple's WWDR
|   intermediate certificate (PEM), the team's id. The paths point outside
|   public/ and the repository.
| - Google: the issuer id and the service account's JSON key file.
|
*/

return [
    'apple' => [
        'pass_type_id' => env('APPLE_WALLET_PASS_TYPE_ID'),
        'team_id' => env('APPLE_WALLET_TEAM_ID'),
        'certificate' => env('APPLE_WALLET_CERTIFICATE'),
        'private_key' => env('APPLE_WALLET_PRIVATE_KEY'),
        'private_key_password' => env('APPLE_WALLET_PRIVATE_KEY_PASSWORD', ''),
        'wwdr_certificate' => env('APPLE_WALLET_WWDR_CERTIFICATE'),
    ],

    'google' => [
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        'service_account' => env('GOOGLE_WALLET_SERVICE_ACCOUNT'),
    ],

    /* Orman 600 under white text, as the member card. */
    'background' => '#1F3A2E',
    'foreground' => '#FFFFFF',
];
