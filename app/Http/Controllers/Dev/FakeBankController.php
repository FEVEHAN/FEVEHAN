<?php

namespace App\Http\Controllers\Dev;

use App\Domain\Payments\Gateways\FakeGateway;
use App\Http\Controllers\Controller;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The test bank's 3D Secure page (FakeGateway with payments.fake.bank_page;
 * never in production): approve, refuse or go back to the shop, so a whole
 * card order can be walked through without a provider.
 */
class FakeBankController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_if(app()->isProduction() || ! config('payments.fake.bank_page'), 404);

        $fields = [];

        foreach (['payment', 'status', 'amount', 'installments', 'brand', 'last4', 'card_token'] as $key) {
            $fields[$key] = (string) $request->query($key, '');
        }

        abort_unless(hash_equals(FakeGateway::sign($fields), (string) $request->query('signature', '')), 404);

        $callback = (string) $request->query('return', '');
        abort_unless(str_starts_with($callback, rtrim(url('/'), '/').'/'), 404);

        /* The page speaks the language of the shop page it came from: the callback address tells it. */
        $locale = Locales::ofPath((string) parse_url($callback, PHP_URL_PATH));
        app()->setLocale(Locales::isActive($locale) ? $locale : Locales::DEFAULT);

        /* A payment already refused (token "fail") cannot be approved here. */
        $approve = $fields;
        $decline = array_replace($fields, ['status' => 'declined', 'card_token' => '']);

        return view('pages.dev.fake-bank', [
            'callback' => $callback,
            'amount' => (int) $fields['amount'],
            'installments' => (int) $fields['installments'],
            'card' => $fields['brand'].' •••• '.$fields['last4'],
            'approve' => $fields['status'] === 'approved' ? $approve + ['signature' => FakeGateway::sign($approve)] : null,
            'decline' => $decline + ['signature' => FakeGateway::sign($decline)],
        ]);
    }
}
