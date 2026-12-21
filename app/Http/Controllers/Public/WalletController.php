<?php

namespace App\Http\Controllers\Public;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Wallet\AppleWallet;
use App\Domain\Wallet\GoogleWallet;
use App\Domain\Wallet\WalletCard;
use App\Models\GiftCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Adds a card to the phone's wallet: the signed-in member's own card, or a
 * gift card from its signed link. A side without keys answers 404 and has
 * no button (<x-wallet-buttons>).
 */
class WalletController
{
    public function __construct(private AppleWallet $apple, private GoogleWallet $google) {}

    public function loyalty(Request $request, string $wallet, LoyaltyService $loyalty): Response|RedirectResponse
    {
        $user = $request->user();

        return $this->add($wallet, fn (): WalletCard => WalletCard::loyalty($user, $loyalty->account($user)), 'uyelik-karti');
    }

    public function giftCard(Request $request, string $wallet): Response|RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);

        $card = GiftCard::query()->where('token', (string) $request->query('t'))->where('is_active', true)->firstOrFail();

        return $this->add($wallet, fn (): WalletCard => WalletCard::giftCard($card), 'hediye-karti');
    }

    /** @param callable(): WalletCard $card */
    private function add(string $wallet, callable $card, string $file): Response|RedirectResponse
    {
        if ($wallet === 'google') {
            abort_unless($this->google->available(), 404);

            return redirect()->away($this->google->link($card()));
        }

        abort_unless($this->apple->available(), 404);

        return response($this->apple->pass($card()), 200, [
            'Content-Type' => AppleWallet::MIME,
            'Content-Disposition' => 'attachment; filename="'.$file.'.pkpass"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
