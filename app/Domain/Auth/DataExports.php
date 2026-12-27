<?php

namespace App\Domain\Auth;

use App\Events\DataExportRequested;
use App\Jobs\BuildDataExport;
use App\Models\DataExport;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * The KVKK data copy (KVKK m. 11; Hesap Bilgilerim › Veri Kopyası İste):
 * the account, the consents, addresses, orders with their lines, returns,
 * reviews, subscriptions, stock alerts, points and the sign-in history,
 * as one JSON file and a CSV per table, zipped on the private disk.
 *
 * request() starts the job (App\Jobs\BuildDataExport); build() writes the
 * zip and then raises DataExportRequested: the data-export-ready e-mail
 * carries AuthLinks::dataExport(DataExports::latestReady($user)), a link
 * that works DOWNLOAD_DAYS and only for its owner, signed in. prune()
 * removes copies past their days.
 */
final class DataExports
{
    public const DISK = 'local';

    public const DIRECTORY = 'data-exports';

    /** Columns never written into the copy (internal keys and secrets). */
    private const INTERNAL = ['id', 'user_id', 'password', 'remember_token', 'token', 'code_hash', 'session_id', 'raw', 'share_token'];

    /** Starts a copy, unless one is still being prepared. */
    public function request(User $user): DataExport
    {
        $pending = $user->dataExports()
            ->whereNull('ready_at')
            ->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->first();

        if ($pending instanceof DataExport) {
            return $pending;
        }

        $export = $user->dataExports()->create(['token' => Str::random(48)]);

        BuildDataExport::dispatch($export);

        return $export;
    }

    /** Writes the zip, marks the copy ready for DOWNLOAD_DAYS and raises DataExportRequested. */
    public function build(DataExport $export): void
    {
        $user = User::query()->whereKey($export->user_id)->first();

        if ($user === null) {
            $export->delete();

            return;
        }

        $tables = $this->tables($user);
        $file = tempnam(sys_get_temp_dir(), 'export');
        $zip = new ZipArchive;

        if ($file === false || $zip->open($file, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The data copy could not be written.');
        }

        $zip->addFromString('account.json', (string) json_encode(
            ['generated_at' => now()->toIso8601String()] + $tables,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        foreach (Arr::except($tables, ['account', 'consents', 'loyalty']) as $name => $rows) {
            $zip->addFromString(Str::kebab($name).'.csv', $this->csv($rows));
        }

        $zip->addFromString('account.csv', $this->csv([$tables['account'] + $tables['consents']]));
        $zip->close();

        $path = self::DIRECTORY.'/'.$user->getKey().'/'.$export->token.'.zip';
        $stream = fopen($file, 'rb');
        Storage::disk(self::DISK)->put($path, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        $size = (int) filesize($file);
        @unlink($file);

        $export->forceFill([
            'path' => $path,
            'size' => $size,
            'ready_at' => now(),
            'expires_at' => now()->addDays(DataExport::DOWNLOAD_DAYS),
        ])->save();

        $this->removeOlder($export);

        DataExportRequested::dispatch($user);
    }

    /** The newest copy that can still be downloaded. */
    public static function latestReady(User $user): ?DataExport
    {
        return $user->dataExports()
            ->whereNotNull('ready_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    /** Removes copies past their download days (files and rows). */
    public static function prune(): int
    {
        $expired = DataExport::query()->where('expires_at', '<', now())->get();

        Storage::disk(self::DISK)->delete($expired->pluck('path')->filter()->all());

        return DataExport::query()->whereKey($expired->modelKeys())->delete();
    }

    /** "veri-kopyasi-2026-12-18.zip" / "data-export-2026-12-18.zip". */
    public static function downloadName(DataExport $export): string
    {
        $base = app()->getLocale() !== 'tr' ? 'data-export' : 'veri-kopyasi';

        return $base.'-'.($export->ready_at ?? now())->format('Y-m-d').'.zip';
    }

    /**
     * @return array{account: array<string, mixed>, consents: array<string, mixed>, loyalty: array<string, mixed>, addresses: list<array<string, mixed>>, orders: list<array<string, mixed>>, orderItems: list<array<string, mixed>>, returns: list<array<string, mixed>>, reviews: list<array<string, mixed>>, subscriptions: list<array<string, mixed>>, stockAlerts: list<array<string, mixed>>, signIns: list<array<string, mixed>>}
     */
    private function tables(User $user): array
    {
        $orders = $user->orders()->with('items')->orderBy('id')->get();
        $account = $user->loyaltyAccount;

        return [
            'account' => [
                'customer_number' => $user->customer_number,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'email_verified_at' => $this->value($user->email_verified_at),
                'phone' => $user->phone,
                'phone_country' => $user->phone_country,
                'phone_verified_at' => $this->value($user->phone_verified_at),
                'birth_date' => $user->birth_date?->toDateString(),
                'locale' => $user->locale,
                'referral_code' => $user->referral_code,
                'created_at' => $this->value($user->created_at),
                'last_login_at' => $this->value($user->last_login_at),
            ],
            'consents' => [
                'marketing_email' => (bool) $user->marketing_email,
                'marketing_sms' => (bool) $user->marketing_sms,
                'marketing_phone' => (bool) $user->marketing_phone,
                'marketing_consented_at' => $this->value($user->marketing_consented_at),
                'notification_preferences' => $user->notification_preferences ?? [],
            ],
            'loyalty' => $account !== null ? $this->row($account) : [],
            'addresses' => $this->rows($user->addresses()->orderBy('id')->get()),
            'orders' => $this->rows($orders),
            'orderItems' => $this->rows($orders->flatMap(fn (Model $order): Collection => $order->items->map(
                fn (Model $item): Model => $item->setAttribute('order_number', $order->number),
            ))),
            'returns' => $this->rows($user->returns()->orderBy('id')->get()),
            'reviews' => $this->rows($user->reviews()->orderBy('id')->get()),
            'subscriptions' => $this->rows($user->subscriptions()->orderBy('id')->get()),
            'stockAlerts' => $this->rows($user->stockAlerts()->orderBy('id')->get()),
            'signIns' => $this->rows($user->loginActivities()->orderBy('id')->get()),
        ];
    }

    /**
     * @param  iterable<Model>  $models
     * @return list<array<string, mixed>>
     */
    private function rows(iterable $models): array
    {
        $rows = [];

        foreach ($models as $model) {
            $rows[] = $this->row($model);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(Model $model): array
    {
        $model->setRelations([])->makeVisible('national_id');

        return array_map(fn (mixed $value): mixed => $this->value($value), Arr::except($model->attributesToArray(), self::INTERNAL));
    }

    private function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        };
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function csv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\u{FEFF}");
        $columns = collect($rows)->flatMap(fn (array $row): array => array_keys($row))->unique()->values()->all();

        if ($columns !== []) {
            fputcsv($handle, $columns, ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($handle, array_map(
                    fn (string $column): string => is_array($row[$column] ?? null)
                        ? (string) json_encode($row[$column], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : (is_bool($row[$column] ?? null) ? ($row[$column] ? '1' : '0') : (string) ($row[$column] ?? '')),
                    $columns,
                ), ',', '"', '');
            }
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** One copy at a time: an older one goes when a new one is ready. */
    private function removeOlder(DataExport $export): void
    {
        $older = DataExport::query()
            ->where('user_id', $export->user_id)
            ->whereKeyNot($export->getKey())
            ->get();

        Storage::disk(self::DISK)->delete($older->pluck('path')->filter()->all());
        DataExport::query()->whereKey($older->modelKeys())->delete();
    }
}
