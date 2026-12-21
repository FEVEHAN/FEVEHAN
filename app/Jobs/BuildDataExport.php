<?php

namespace App\Jobs;

use App\Domain\Auth\DataExports;
use App\Models\DataExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Builds a KVKK data copy (App\Domain\Auth\DataExports::build): a zip of
 * JSON and CSV on the private disk, ready for DataExport::DOWNLOAD_DAYS;
 * then DataExportRequested sends the data-export-ready e-mail with the
 * signed link.
 */
class BuildDataExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public DataExport $export) {}

    public function handle(DataExports $exports): void
    {
        $exports->build($this->export);
    }
}
