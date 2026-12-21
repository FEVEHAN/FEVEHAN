<?php

namespace App\Http\Controllers\Account;

use App\Domain\Subscriptions\SubscriptionManager;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SubscriptionUpdateRequest;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Aboneliklerim (pages_account.subscriptions): each refill subscription
 * with its next delivery, its cycle (reminder, payment, shipping,
 * delivery) and its controls (skip, send now, change how often, pause,
 * resume, cancel), what it has saved, its past deliveries. Another
 * customer's subscription answers 404 (SubscriptionPolicy).
 */
class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $subscriptions = Subscription::query()
            ->where('user_id', $user->getKey())
            ->with(['variant.product.images', 'address.city', 'address.district', 'paymentMethod', 'orders.items.product'])
            ->orderByRaw('case status when ? then 0 when ? then 1 else 2 end', [SubscriptionStatus::Active->value, SubscriptionStatus::Paused->value])
            ->latest('started_at')
            ->latest('id')
            ->get();

        return $this->page($subscriptions, null);
    }

    public function show(Subscription $subscription): View
    {
        Gate::authorize('show', $subscription);

        $subscription->load(['variant.product.images', 'address.city', 'address.district', 'paymentMethod', 'orders.items.product']);

        return $this->page(collect([$subscription]), $subscription);
    }

    public function update(SubscriptionUpdateRequest $request, Subscription $subscription, SubscriptionManager $manager): RedirectResponse
    {
        Gate::authorize('manage', $subscription);

        $message = match ($request->action()) {
            'skip' => __('Bu gönderim atlandı. Sonraki gönderim :date.', ['date' => date_text($manager->skip($subscription), 'day')]),
            'send_now' => $this->sendNow($subscription, $manager),
            'interval' => __('Gönderim sıklığı değişti. Sonraki gönderim :date.', ['date' => date_text($manager->changeInterval($subscription, (int) $request->validated('interval')), 'day')]),
            'pause' => __('Aboneliğiniz :date tarihine kadar duraklatıldı.', ['date' => date_text($manager->pause($subscription, (int) $request->validated('pause_months')), 'day')]),
            'resume' => __('Aboneliğiniz devam ediyor. Sonraki gönderim :date.', ['date' => date_text($manager->resume($subscription), 'day')]),
            'cancel' => $this->cancel($subscription, $manager, $request->validated('reason')),
            default => null,
        };

        return redirect()->to($this->back($request, $subscription))->setStatusCode(303)->with('status', $message);
    }

    /** “Bu Gönderimi Atla” from the reminder e-mail or the page. */
    /**
     * The upcoming e-mail's “Bu Gönderimi Atla” (a GET link): it opens the
     * subscription, whose button skips, so a mail scanner never skips one.
     */
    public function skipLink(Subscription $subscription): RedirectResponse
    {
        Gate::authorize('show', $subscription);

        return redirect()->route('subscription-detail', $subscription);
    }

    public function skip(Request $request, Subscription $subscription, SubscriptionManager $manager): RedirectResponse
    {
        Gate::authorize('manage', $subscription);

        $next = $manager->skip($subscription);

        return redirect()->to($this->back($request, $subscription))->setStatusCode(303)
            ->with('status', __('Bu gönderim atlandı. Sonraki gönderim :date.', ['date' => date_text($next, 'day')]));
    }

    /** @param  Collection<int, Subscription>  $subscriptions */
    private function page(Collection $subscriptions, ?Subscription $single): View
    {
        return view('pages.account.subscriptions', [
            'subscriptions' => $subscriptions,
            'single' => $single,
        ]);
    }

    private function sendNow(Subscription $subscription, SubscriptionManager $manager): string
    {
        $manager->sendNow($subscription);

        return __('Gönderiminiz bugün hazırlanıyor; ödeme kartınızdan çekilince e-posta gelir.');
    }

    private function cancel(Subscription $subscription, SubscriptionManager $manager, ?string $reason): string
    {
        $manager->cancel($subscription, $reason);

        return __('Aboneliğiniz iptal edildi. Sonraki gönderimler durdu; ücret alınmaz.');
    }

    /** Back to the page the form was on: the list or the subscription's own page. */
    private function back(Request $request, Subscription $subscription): string
    {
        $previous = url()->previous();

        return str_starts_with($previous, route('subscription-detail', $subscription)) ? route('subscription-detail', $subscription) : route('subscriptions');
    }
}
