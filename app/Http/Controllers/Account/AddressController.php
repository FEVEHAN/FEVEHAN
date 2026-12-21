<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AddressRequest;
use App\Models\Address;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Propaganistas\LaravelPhone\PhoneNumber;

/**
 * The address book (pages_account.addresses, address_form): the default
 * first, every action on its card; the form at full width. One default
 * delivery address and one billing address per customer: choosing one
 * clears the other rows in the same transaction. Changing an address never
 * changes an order already placed (orders keep a snapshot).
 */
class AddressController extends Controller
{
    public function index(Request $request): View
    {
        $addresses = $request->user()->addresses()
            ->with(['city', 'district', 'place'])
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('pages.account.addresses', ['addresses' => $addresses]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $first = ! $user->addresses()->exists();

        return view('pages.account.address-form', [
            'address' => null,
            'defaults' => [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'phone' => $this->nationalPhone((string) $user->phone, (string) ($user->phone_country ?: 'TR')),
                'phone_country' => $user->phone_country ?: 'TR',
                'is_default' => $first,
                'is_billing' => ! $user->addresses()->where('is_billing_default', true)->exists(),
            ],
        ]);
    }

    public function store(AddressRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            $first = ! $user->addresses()->lockForUpdate()->exists();
            $address = $user->addresses()->create($request->addressAttributes() + [
                'is_default' => false,
                'is_billing_default' => false,
            ]);

            $this->applyChoices($user, $address, $request->boolean('is_default') || $first, $request->boolean('is_billing') || $first);
        });

        return redirect()->route('addresses')->setStatusCode(303)->with('status', __('Adresiniz kaydedildi.'));
    }

    public function edit(Request $request, Address $address): View
    {
        Gate::authorize('view', $address);

        $address->loadMissing(['city', 'district', 'place']);

        return view('pages.account.address-form', [
            'address' => $address,
            'defaults' => [
                'first_name' => $address->first_name,
                'last_name' => $address->last_name,
                'phone' => $this->nationalPhone((string) $address->phone, (string) ($address->phone_country ?: 'TR')),
                'phone_country' => $address->phone_country ?: 'TR',
                'is_default' => $address->is_default,
                'is_billing' => $address->is_billing_default,
            ],
        ]);
    }

    public function update(AddressRequest $request, Address $address): RedirectResponse
    {
        Gate::authorize('update', $address);

        DB::transaction(function () use ($request, $address): void {
            $address->update($request->addressAttributes());

            $this->applyChoices(
                $request->user(),
                $address,
                $request->boolean('is_default') || $address->is_default,
                $request->boolean('is_billing'),
            );
        });

        return redirect()->route('addresses')->setStatusCode(303)->with('status', __('Adresiniz güncellendi.'));
    }

    public function destroy(Request $request, Address $address): RedirectResponse
    {
        Gate::authorize('delete', $address);

        $user = $request->user();
        $title = $this->titleOf($address);

        DB::transaction(function () use ($user, $address): void {
            $wasDefault = $address->is_default;
            $wasBilling = $address->is_billing_default;

            $address->delete();

            $next = $user->addresses()->latest('updated_at')->latest('id')->first();

            if ($next !== null && ($wasDefault || $wasBilling)) {
                $this->applyChoices($user, $next, $wasDefault || $next->is_default, $wasBilling || $next->is_billing_default);
            }
        });

        return redirect()->route('addresses')->setStatusCode(303)->with('status', __('“:title” adresi silindi.', ['title' => $title]));
    }

    public function makeDefault(Request $request, Address $address): RedirectResponse
    {
        Gate::authorize('update', $address);

        DB::transaction(fn () => $this->applyChoices($request->user(), $address, true, $address->is_billing_default));

        return redirect()->route('addresses')->setStatusCode(303)
            ->with('status', __('“:title” adresi varsayılan teslimat adresiniz oldu.', ['title' => $this->titleOf($address)]));
    }

    /**
     * One default delivery address and one billing address: the chosen
     * row is set, every other row of the customer is cleared. An address
     * that stops being the default keeps its place until another is chosen
     * (a customer always has a default while any address is left).
     */
    private function applyChoices(User $user, Address $address, bool $isDefault, bool $isBilling): void
    {
        if ($isDefault) {
            $user->addresses()->whereKeyNot($address->getKey())->where('is_default', true)->update(['is_default' => false]);
        }

        if ($isBilling) {
            $user->addresses()->whereKeyNot($address->getKey())->where('is_billing_default', true)->update(['is_billing_default' => false]);
        }

        $address->forceFill([
            'is_default' => $isDefault,
            'is_billing_default' => $isBilling,
        ])->save();
    }

    /**
     * The stored number (E.164) as typed into the one box beside its
     * country: "+905320000000" → "532 000 00 00"; another country in its
     * national format.
     */
    private function nationalPhone(string $phone, string $country): string
    {
        if ($phone === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($country === 'TR' && strlen($digits) === 12 && str_starts_with($digits, '90')) {
            return substr($digits, 2, 3).' '.substr($digits, 5, 3).' '.substr($digits, 8, 2).' '.substr($digits, 10, 2);
        }

        try {
            return (new PhoneNumber($phone, $country))->formatNational();
        } catch (\Throwable) {
            return $phone;
        }
    }

    /** The name the messages use: the address's title, else its first line. */
    private function titleOf(Address $address): string
    {
        return filled($address->title) ? (string) $address->title : (string) $address->line;
    }
}
