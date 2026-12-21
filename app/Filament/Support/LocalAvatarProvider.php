<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Database\Eloquent\Model;

/**
 * The initials of the person as a small SVG, drawn here. Filament's own
 * default asks ui-avatars.com for it and so tells a third party the name
 * of everyone who signs in to the panel.
 */
final class LocalAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $initials = str((string) Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->map(function (string $segment): string {
                $letters = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment);

                return filled($letters) ? mb_strtoupper(mb_substr($letters, 0, 1)) : '';
            })
            ->filter()
            ->take(2)
            ->join('');

        $background = Color::convertToHex(FilamentColor::getColor('gray')[950] ?? Color::Gray[950]);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="'.e($background).'"/>'
            .'<text x="32" y="32" fill="#fff" font-family="system-ui,sans-serif" font-size="26" font-weight="600" '
            .'text-anchor="middle" dominant-baseline="central">'.e($initials).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
