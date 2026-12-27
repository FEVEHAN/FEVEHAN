<?php

namespace App\Filament\Resources\Shared;

use App\Models\AdminNote;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * “Kimlik Numarasını Göster”: a T.C. kimlik no. stands masked on the page.
 * This opens the whole number in a window, to those the resource's
 * revealIdentity ability allows, and writes every opening to the notes.
 */
final class RevealIdentity
{
    /**
     * @param  class-string<resource>  $resource
     * @param  string  $purpose  what the number may be used for, said in the window
     */
    public static function action(string $resource, string $purpose): Action
    {
        return Action::make('revealIdentity')
            ->label(__('Kimlik Numarasını Göster'))
            ->icon(Heroicon::OutlinedIdentification)
            ->authorize(fn (): bool => $resource::allows('revealIdentity'))
            ->modalHeading(__('Kimlik Numarası'))
            ->modalDescription($purpose)
            ->mountUsing(function (Schema $schema, Model $record): void {
                $schema->fill();

                AdminNote::query()->create([
                    'notable_type' => $record->getMorphClass(),
                    'notable_id' => $record->getKey(),
                    'user_id' => auth()->id(),
                    'body' => __('Kimlik numarası görüntülendi.'),
                ]);
            })
            ->schema([
                TextEntry::make('national_id_revealed')
                    ->hiddenLabel()
                    ->state(fn (Model $record): ?string => $record->getAttribute('national_id'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable(),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Kapat'));
    }
}
