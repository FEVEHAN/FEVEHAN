<?php

namespace App\Jobs;

use App\Domain\Orders\BulkOrderRunner;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A long bulk move on orders (admin.html › Toplu İşlemler): runs in the
 * queue and, when it ends, tells the person who started it in the panel:
 * "245 sipariş güncellendi, 3 sipariş atlandı" and why each was skipped.
 */
class RunBulkOrders implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  'ship'|'cancel'  $operation
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $operation, public array $ids, public array $data, public int $userId) {}

    public function handle(BulkOrderRunner $runner): void
    {
        $user = User::query()->find($this->userId);

        $result = match ($this->operation) {
            'ship' => $runner->ship($this->ids, $this->data, $user),
            'cancel' => $runner->cancel($this->ids, (string) $this->data['reason'], (string) $this->data['note'], (bool) ($this->data['restock'] ?? true), $user),
        };

        if ($user !== null) {
            self::notification($result)->sendToDatabase($user);
        }
    }

    /**
     * The panel notice: "245 sipariş güncellendi, 3 sipariş atlandı" with the reasons.
     *
     * @param  array{done: int, skipped: array<string, string>}  $result
     */
    public static function notification(array $result): Notification
    {
        $skipped = count($result['skipped']);
        $title = $skipped > 0
            ? __(':done sipariş güncellendi, :skipped sipariş atlandı.', ['done' => $result['done'], 'skipped' => $skipped])
            : __(':done sipariş güncellendi.', ['done' => $result['done']]);

        $reasons = collect($result['skipped'])->take(10)->map(fn (string $reason, string $number): string => $number.': '.$reason)->implode("\n");

        if ($skipped > 10) {
            $reasons .= "\n".__('… ve :count sipariş daha.', ['count' => $skipped - 10]);
        }

        return Notification::make()
            ->title($title)
            ->body($reasons !== '' ? $reasons : null)
            ->status($skipped > 0 ? 'warning' : 'success')
            ->persistent();
    }
}
