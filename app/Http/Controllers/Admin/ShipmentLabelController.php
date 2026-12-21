<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Orders\OrderResource;
use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The parcel label of an order (panel only): the file on the private disk
 * that "Kargoya Ver" wrote, shown in the browser so it can be printed. The
 * path comes from the parcel's own record, never from the request.
 */
class ShipmentLabelController extends Controller
{
    public function __invoke(Shipment $shipment): Response
    {
        abort_unless(OrderResource::allows('ship'), 403);
        abort_unless(filled($shipment->label) && Storage::disk('local')->exists($shipment->label), 404);

        return response(Storage::disk('local')->get($shipment->label), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:",
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
