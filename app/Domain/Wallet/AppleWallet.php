<?php

namespace App\Domain\Wallet;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Apple Wallet: a .pkpass is a zip of pass.json, the icons, a manifest with
 * each file's SHA-1 and the manifest's detached signature (DER) made with
 * the Pass Type ID certificate. Off until config/wallet.php has every key.
 */
class AppleWallet
{
    public const MIME = 'application/vnd.apple.pkpass';

    /** Names in the pass => files of the shop. */
    private const IMAGES = [
        'icon.png' => 'assets/icons/icon-192.png',
        'icon@2x.png' => 'assets/icons/icon-192.png',
        'logo.png' => 'assets/icons/icon-192.png',
    ];

    public function available(): bool
    {
        $config = (array) config('wallet.apple');

        return filled($config['pass_type_id'] ?? null)
            && filled($config['team_id'] ?? null)
            && collect(['certificate', 'private_key', 'wwdr_certificate'])
                ->every(fn (string $key): bool => filled($config[$key] ?? null) && File::isReadable($config[$key]));
    }

    /** The .pkpass file's bytes. */
    public function pass(WalletCard $card): string
    {
        $files = ['pass.json' => json_encode($this->definition($card), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];

        foreach (self::IMAGES as $name => $path) {
            $files[$name] = File::get(public_path($path));
        }

        $files['manifest.json'] = json_encode(array_map(fn (string $content): string => sha1($content), $files), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $files['signature'] = $this->sign($files['manifest.json']);

        return $this->zip($files);
    }

    /** @return array<string, mixed> */
    private function definition(WalletCard $card): array
    {
        $fields = collect($card->fields)
            ->map(fn (array $field, string $key): array => ['key' => $key, 'label' => $field[0], 'value' => $field[1]])
            ->values();

        return array_filter([
            'formatVersion' => 1,
            'passTypeIdentifier' => (string) config('wallet.apple.pass_type_id'),
            'teamIdentifier' => (string) config('wallet.apple.team_id'),
            'serialNumber' => $card->serial,
            'organizationName' => (string) config('shop.brand'),
            'description' => labelled((string) config('shop.brand'), (string) $card->title),
            'logoText' => (string) config('shop.brand'),
            'foregroundColor' => $this->rgb((string) config('wallet.foreground')),
            'labelColor' => $this->rgb((string) config('wallet.foreground')),
            'backgroundColor' => $this->rgb((string) config('wallet.background')),
            'expirationDate' => $card->expiresAt?->toIso8601String(),
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR',
                'message' => $card->barcode,
                'messageEncoding' => 'iso-8859-1',
                'altText' => $card->barcode,
            ]],
            'storeCard' => [
                'primaryFields' => [['key' => 'value', 'label' => $card->label, 'value' => $card->value]],
                'secondaryFields' => $fields->all(),
                'backFields' => [['key' => 'site', 'label' => __('Mağaza'), 'value' => shop_url('/')]],
            ],
        ], fn (mixed $value): bool => $value !== null);
    }

    private function sign(string $manifest): string
    {
        $directory = $this->workspace();

        try {
            File::put($directory.'/manifest.json', $manifest);

            $signed = openssl_cms_sign(
                $directory.'/manifest.json',
                $directory.'/signature',
                'file://'.config('wallet.apple.certificate'),
                ['file://'.config('wallet.apple.private_key'), (string) config('wallet.apple.private_key_password')],
                [],
                OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED,
                OPENSSL_ENCODING_DER,
                (string) config('wallet.apple.wwdr_certificate'),
            );

            if (! $signed) {
                throw new RuntimeException('The wallet pass could not be signed: '.openssl_error_string());
            }

            return File::get($directory.'/signature');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $directory = $this->workspace();

        try {
            $zip = new ZipArchive;
            $zip->open($directory.'/card.pkpass', ZipArchive::CREATE | ZipArchive::OVERWRITE);

            foreach ($files as $name => $content) {
                $zip->addFromString($name, $content);
            }

            $zip->close();

            return File::get($directory.'/card.pkpass');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function workspace(): string
    {
        $directory = storage_path('app/private/wallet/'.Str::random(24));
        File::ensureDirectoryExists($directory, 0700);

        return $directory;
    }

    /** "#1F3A2E" → "rgb(31, 58, 46)", the form pass.json takes. */
    private function rgb(string $hex): string
    {
        [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x');

        return "rgb({$red}, {$green}, {$blue})";
    }
}
