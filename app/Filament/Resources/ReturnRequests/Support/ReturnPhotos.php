<?php

namespace App\Filament\Resources\ReturnRequests\Support;

use App\Models\ReturnRequest;
use Illuminate\Support\Facades\Storage;

/**
 * The photos a customer sent with a return, on the private disk
 * (ReturnRequestService::keepPhotos: returns/iad-2026-000046/1.jpg). The
 * list is read from the return's own folder only, so a download can never
 * reach another file.
 */
final class ReturnPhotos
{
    public const DISK = 'local';

    /** @return array<string, string> file name => path, in order */
    public static function for(ReturnRequest $return): array
    {
        $folder = 'returns/'.strtolower((string) $return->number);

        return collect(Storage::disk(self::DISK)->files($folder))
            ->filter(fn (string $path): bool => preg_match('/\.(jpe?g|png|webp)$/i', $path) === 1)
            ->sort(SORT_NATURAL)
            ->mapWithKeys(fn (string $path): array => [basename($path) => $path])
            ->all();
    }
}
