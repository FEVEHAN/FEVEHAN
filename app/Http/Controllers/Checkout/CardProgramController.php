<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Payments\PaymentException;
use App\Domain\Payments\PaymentManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The card's programme from its first digits (js/modules/fields.js asks as
 * soon as six digits are typed): {program: "Bonus kart · Garanti BBVA",
 * counts: [1, 2, 3]}. Only the BIN (6 to 8 digits) is accepted, never a
 * whole card number, and it is neither stored nor logged. Where the
 * provider cannot tell, every count is allowed and no programme is named.
 */
class CardProgramController extends Controller
{
    public function __invoke(Request $request, PaymentManager $payments): JsonResponse
    {
        $bin = (string) $request->query('bin', '');

        abort_unless(preg_match('/^\d{6,8}$/', $bin) === 1, 404);

        try {
            $program = $payments->gateway()->cardProgram($bin);
        } catch (PaymentException) {
            $program = null;
        }

        return response()->json([
            'program' => $program?->name,
            'counts' => $program?->counts,
        ])->header('Cache-Control', 'private, no-store');
    }
}
