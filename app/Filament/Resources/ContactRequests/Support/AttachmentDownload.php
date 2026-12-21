<?php

namespace App\Filament\Resources\ContactRequests\Support;

use App\Models\AdminNote;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * “Dosyayı İndir” for a record's attachments (a KVKK application's
 * documents, a careers form's CV). The person picks one by its position;
 * the path is read from the record on the server, never from the request,
 * and only from the private disk. Every download is written to the
 * record's notes (who downloaded what, when).
 *
 * An attachment is a path on the private disk ("form-submissions/careers/x.pdf")
 * or ['path' => …, 'name' => …, 'disk' => 'local'].
 */
final class AttachmentDownload
{
    /** Disks an attachment may be read from: private ones only. */
    public const DISKS = ['local'];

    /**
     * @param  Closure(Model): bool  $authorize  whether the signed-in user may download this record's files
     */
    public static function make(Closure $authorize, string $name = 'downloadAttachment'): Action
    {
        return Action::make($name)
            ->label(__('Dosyayı İndir'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize(fn (Model $record): bool => $authorize($record))
            ->visible(fn (Model $record): bool => self::files($record) !== [])
            ->modalHeading(__('Dosyayı İndir'))
            ->modalSubmitActionLabel(__('İndir'))
            ->schema(fn (Model $record): array => [
                Select::make('file')
                    ->label(__('Dosya'))
                    ->options(collect(self::files($record))->map(fn (array $file): string => $file['name'])->all())
                    ->default(array_key_first(self::files($record)))
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(function (array $data, Model $record, Component $livewire): ?StreamedResponse {
                $files = self::files($record);
                $file = $files[(int) ($data['file'] ?? -1)] ?? null;

                if ($file === null || ! Storage::disk($file['disk'])->exists($file['path'])) {
                    Notification::make()
                        ->title(__('Dosya bulunamadı.'))
                        ->danger()
                        ->send();

                    return null;
                }

                AdminNote::query()->create([
                    'notable_type' => $record->getMorphClass(),
                    'notable_id' => $record->getKey(),
                    'user_id' => auth()->id(),
                    'body' => __('Dosya indirildi: :name.', ['name' => $file['name']]),
                ]);
                $livewire->dispatch('admin-notes-updated');

                return Storage::disk($file['disk'])->download($file['path'], $file['name']);
            });
    }

    /**
     * The record's attachments that may be served: position => path, name, disk.
     *
     * @return array<int, array{path: string, name: string, disk: string}>
     */
    public static function files(Model $record): array
    {
        $files = [];

        foreach ((array) $record->getAttribute('attachments') as $index => $attachment) {
            $path = is_array($attachment) ? ($attachment['path'] ?? null) : $attachment;
            $disk = is_array($attachment) ? ($attachment['disk'] ?? 'local') : 'local';

            if (! is_string($path) || $path === '' || str_contains($path, '..') || str_starts_with($path, '/') || ! in_array($disk, self::DISKS, true)) {
                continue;
            }

            $name = is_array($attachment) && filled($attachment['name'] ?? null) ? (string) $attachment['name'] : basename($path);

            $files[(int) $index] = ['path' => $path, 'name' => basename(str_replace('\\', '/', $name)), 'disk' => $disk];
        }

        return $files;
    }
}
