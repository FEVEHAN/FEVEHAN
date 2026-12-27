<?php

namespace App\Http\Controllers\Public;

use App\Domain\Orders\OrderAccess;
use App\Enums\FormType;
use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * The NPS question of a delivered order (pages_account.satisfaction,
 * /memnuniyet/ord-2026-000318/): opened only with the signed link of the
 * satisfaction-survey e-mail. One answer an order: a second one changes the
 * first. Kept with the panel's forms, shown nowhere on the site.
 */
class SatisfactionController extends Controller
{
    /** The e-mail's number is added to the signed link. */
    public const UNSIGNED_QUERY = ['score'];

    private const FORM_HOURS = 24;

    public function show(Request $request, Order $order): View
    {
        $this->authorizeLink($request, $order);
        OrderAccess::keepSignedAcrossLanguages($request, 'satisfaction', ['order' => $order], self::UNSIGNED_QUERY);

        $answer = $this->answer($order);
        $score = $request->query('score');

        return view('pages.public.satisfaction', [
            'action' => $this->signed('satisfaction.store', $order),
            'score' => is_string($score) && preg_match('/^(\d|10)$/', $score) === 1 ? (int) $score : data_get($answer, 'data.score'),
            'comment' => (string) data_get($answer, 'data.comment', ''),
        ]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeLink($request, $order);

        $validated = $request->validate([
            'score' => ['required', 'integer', 'between:0,10'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'score.*' => __('0 ile 10 arasında bir sayı seçin.'),
            'comment.*' => __('En fazla :max karakter yazabilirsiniz.'),
        ]);

        $answer = $this->answer($order) ?? new FormSubmission(['type' => FormType::Satisfaction]);
        $answer->fill([
            'user_id' => $order->user_id,
            'name' => $order->customer_name,
            'email' => $order->email,
            'phone' => null,
            'locale' => app()->getLocale(),
            'data' => [
                'order_number' => $order->number,
                'score' => (int) $validated['score'],
                'comment' => filled($validated['comment'] ?? null) ? trim($validated['comment']) : null,
            ],
        ])->save();

        return redirect()->to($this->signed('satisfaction', $order), 303)
            ->with('status', __('Yanıtınızı aldık. Her yorumu okuyoruz.'));
    }

    private function authorizeLink(Request $request, Order $order): void
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(self::UNSIGNED_QUERY) && $order->status->wasDelivered(), 403);
    }

    private function signed(string $route, Order $order): string
    {
        return URL::temporarySignedRoute($route, now()->addHours(self::FORM_HOURS), ['order' => $order]);
    }

    private function answer(Order $order): ?FormSubmission
    {
        return FormSubmission::query()->ofType(FormType::Satisfaction)->where('data->order_number', $order->number)->first();
    }
}
