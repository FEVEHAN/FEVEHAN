<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Checkout\AddressDirectory;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The address picker's data (js/modules/address.js; decision 0106):
 * provinces.json with each province's districts, district/<id>.json with
 * its neighbourhoods and villages and their postal codes, and “Konumumu
 * Kullan”: the browser's coordinates turned into our ids, nothing kept.
 * The lists change only with an import, so the browser may keep them a day.
 */
class AddressLookupController extends Controller
{
    public function __construct(private AddressDirectory $directory) {}

    public function provinces(): JsonResponse
    {
        return response()->json($this->directory->provinces(), 200, ['Cache-Control' => 'public, max-age=86400'], JSON_UNESCAPED_UNICODE);
    }

    public function district(int $district): JsonResponse
    {
        $places = $this->directory->places($district);

        abort_if($places === null, 404);

        return response()->json($places, 200, ['Cache-Control' => 'public, max-age=86400'], JSON_UNESCAPED_UNICODE);
    }

    /** ?lat=…&lng=… → {"city": 34, "district": 1421, "place": 40512}; 422 outside Türkiye or without a match. */
    public function locate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $ids = $this->directory->locate((float) $data['lat'], (float) $data['lng']);

        if ($ids === null) {
            return response()->json(['message' => __('Konumunuzdan adres bulunamadı. İl, ilçe ve mahalleyi kendiniz seçin.')], 422, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
        }

        return response()->json($ids, 200, ['Cache-Control' => 'no-store']);
    }
}
