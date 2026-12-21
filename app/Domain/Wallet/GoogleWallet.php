<?php

namespace App\Domain\Wallet;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Google Wallet: the card travels inside a signed link ("Save to Google
 * Wallet" JWT, RS256 with the service account's key); no request leaves the
 * shop. Off until config/wallet.php has the issuer id and the key file.
 */
class GoogleWallet
{
    private const SAVE_URL = 'https://pay.google.com/gp/v/save/';

    public function available(): bool
    {
        $file = config('wallet.google.service_account');

        return filled(config('wallet.google.issuer_id')) && filled($file) && File::isReadable($file);
    }

    public function link(WalletCard $card): string
    {
        $account = json_decode(File::get((string) config('wallet.google.service_account')), true, flags: JSON_THROW_ON_ERROR);

        $token = $this->encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $account['private_key_id'] ?? null]).'.'.$this->encode([
            'iss' => $account['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => now()->getTimestamp(),
            'origins' => [rtrim(shop_url('/'), '/')],
            'payload' => $this->payload($card),
        ]);

        if (! openssl_sign($token, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The Google Wallet link could not be signed.');
        }

        return self::SAVE_URL.$token.'.'.$this->base64($signature);
    }

    /** @return array<string, mixed> */
    private function payload(WalletCard $card): array
    {
        $issuer = (string) config('wallet.google.issuer_id');
        $class = $issuer.'.'.$card->kind;

        return [
            'genericClasses' => [['id' => $class]],
            'genericObjects' => [array_filter([
                'id' => $issuer.'.'.$card->serial,
                'classId' => $class,
                'state' => 'ACTIVE',
                'cardTitle' => $this->text((string) config('shop.brand')),
                'subheader' => $this->text($card->label),
                'header' => $this->text($card->value),
                'hexBackgroundColor' => (string) config('wallet.background'),
                'logo' => ['sourceUri' => ['uri' => shop_url('/assets/icons/icon-512.png')]],
                'barcode' => ['type' => 'QR_CODE', 'value' => $card->barcode, 'alternateText' => $card->barcode],
                'validTimeInterval' => $card->expiresAt ? ['end' => ['date' => $card->expiresAt->toIso8601String()]] : null,
                'textModulesData' => collect($card->fields)
                    ->map(fn (array $field, string $key): array => ['id' => $key, 'header' => $field[0], 'body' => $field[1]])
                    ->values()
                    ->all(),
            ], fn (mixed $value): bool => $value !== null)],
        ];
    }

    /** @return array{defaultValue: array{language: string, value: string}} */
    private function text(string $value): array
    {
        return ['defaultValue' => ['language' => app()->getLocale(), 'value' => $value]];
    }

    /** @param array<string, mixed> $part */
    private function encode(array $part): string
    {
        return $this->base64(json_encode(array_filter($part, fn (mixed $value): bool => $value !== null), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function base64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
