<?php

namespace App\Filament\Imports;

use App\Models\ProductVariant;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Model;

/**
 * Stok sayımı: a file of SKU and the counted stock; each row sets that
 * size's stock (the same save as the "Stok Düzelt" window, so the stock
 * alerts and the low-stock mail follow). An unknown SKU, or a size whose
 * stock is not counted, fails its row and nothing else.
 */
class StockCountImporter extends Importer
{
    protected static ?string $model = ProductVariant::class;

    /** @return array<int, ImportColumn> */
    public static function getColumns(): array
    {
        return [
            ImportColumn::make('sku')
                ->label(__('SKU'))
                ->requiredMapping()
                ->rules(['required', 'string', 'max:64'])
                ->guess(['sku', 'SKU', 'stok kodu']),
            ImportColumn::make('stock')
                ->label(__('Stok'))
                ->requiredMapping()
                ->numeric(decimalPlaces: 0)
                ->rules(['required', 'integer', 'min:0', 'max:1000000'])
                ->guess(['stock', 'stok', 'adet']),
        ];
    }

    public function resolveRecord(): ?Model
    {
        $variant = ProductVariant::query()->where('sku', mb_strtoupper(trim((string) ($this->data['sku'] ?? ''))))->first();

        if ($variant === null) {
            throw new RowImportFailedException(__('Bu SKU ile bir boy yok.'));
        }

        if ($variant->stock === null) {
            throw new RowImportFailedException(__('Bu boyun stoğu sayılmıyor.'));
        }

        return $variant;
    }

    /** Only the stock changes: the SKU stays as it is written on the size. */
    public function fillRecord(): void
    {
        $this->record->stock = (int) $this->data['stock'];
    }

    public static function getCompletedNotificationTitle(Import $import): string
    {
        return __('Stok sayımı bitti');
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = __(':count boyun stoğu güncellendi.', ['count' => number_text($import->successful_rows)]);

        if ($failed = $import->getFailedRowsCount()) {
            $body .= ' '.__(':count satır alınamadı; hatalı satırları indirebilirsiniz.', ['count' => number_text($failed)]);
        }

        return $body;
    }
}
