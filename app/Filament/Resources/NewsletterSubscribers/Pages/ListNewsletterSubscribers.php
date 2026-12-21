<?php

namespace App\Filament\Resources\NewsletterSubscribers\Pages;

use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Models\NewsletterSubscriber;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListNewsletterSubscribers extends ListRecords
{
    protected static string $resource = NewsletterSubscriberResource::class;

    /** The CSV columns; the token, the IP address and the preferences never leave the panel. */
    public const CSV_COLUMNS = ['email', 'first_name', 'locale', 'source', 'consented_at', 'confirmed_at', 'unsubscribed_at'];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label(__('CSV İndir'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => NewsletterSubscriberResource::allows('export'))
                ->authorize(fn (): bool => NewsletterSubscriberResource::allows('export'))
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    /**
     * The table as it stands (search, filters, order) as UTF-8 CSV with a
     * BOM, so spreadsheet programs read Turkish letters right.
     */
    public function exportCsv(): StreamedResponse
    {
        abort_unless(NewsletterSubscriberResource::allows('export'), 403);

        $query = $this->getTableQueryForExport();

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, self::CSV_COLUMNS, ',', '"', '');

            foreach ($query->cursor() as $subscriber) {
                /** @var NewsletterSubscriber $subscriber */
                fputcsv($output, [
                    self::cell($subscriber->email),
                    self::cell($subscriber->first_name),
                    $subscriber->locale,
                    self::cell($subscriber->source),
                    $subscriber->consented_at?->toIso8601String(),
                    $subscriber->confirmed_at?->toIso8601String(),
                    $subscriber->unsubscribed_at?->toIso8601String(),
                ], ',', '"', '');
            }

            fclose($output);
        }, 'bulten-aboneleri-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A cell a spreadsheet will not run as a formula (=, +, -, @ at the start). */
    private static function cell(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
