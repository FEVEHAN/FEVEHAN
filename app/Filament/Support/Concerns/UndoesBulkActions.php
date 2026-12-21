<?php

namespace App\Filament\Support\Concerns;

use App\Filament\Support\BulkUndo;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;

/**
 * A list page whose bulk actions can be undone (BulkUndo): the notice's
 * "Geri Al" button reaches it as the bulk-undo event.
 */
trait UndoesBulkActions
{
    #[On('bulk-undo')]
    public function undoBulk(string $token): void
    {
        if (BulkUndo::undo($token)) {
            Notification::make()->success()->title(__('İşlem geri alındı.'))->send();
            $this->flushCachedTableRecords();

            return;
        }

        Notification::make()->warning()->title(__('Geri alma süresi doldu.'))->send();
    }
}
