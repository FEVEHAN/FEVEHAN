<?php

/*
| Account pages (/hesabim/), signed e-mail links, offline page.
| Registered once per language (routes/web.php). Record numbers stay
| readable and lowercase in the address (ord-2026-000318).
*/

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\CommunicationController;
use App\Http\Controllers\Account\LoyaltyController;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\PaymentMethodController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\PushSubscriptionController;
use App\Http\Controllers\Account\ReturnController;
use App\Http\Controllers\Account\ReviewController as AccountReviewController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\StockAlertController as AccountStockAlertController;
use App\Http\Controllers\Account\SubscriptionController;
use App\Http\Controllers\Account\TasteController;
use App\Http\Controllers\Public\GiftLinkController;
use App\Http\Controllers\Public\OfflineController;
use App\Http\Controllers\Public\ReferralLandingController;
use App\Http\Controllers\Public\ReviewWriteController;
use App\Http\Controllers\Public\SatisfactionController;
use App\Http\Controllers\Public\TicketController;
use App\Http\Controllers\Public\UnsubscribeController;
use App\Http\Controllers\Public\WalletController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix(lp('hesabim', 'account'))->group(function (): void {
    Route::get('/', [AccountController::class, 'show'])->name('account')->kind('private');

    Route::get(lp('siparisler', 'orders'), [OrderController::class, 'index'])->name('orders')->kind('private');
    Route::get(lp('siparisler/{order}', 'orders/{order}'), [OrderController::class, 'show'])->name('order-detail')->kind('private');
    Route::get(lp('siparisler/{order}/fatura', 'orders/{order}/invoice'), [OrderController::class, 'invoice'])->name('order-invoice')->kind('private');
    Route::get(lp('siparisler/{order}/iptal', 'orders/{order}/cancel'), [OrderController::class, 'cancelForm'])->name('order-cancel')->kind('private');
    Route::post(lp('siparisler/{order}/iptal', 'orders/{order}/cancel'), [OrderController::class, 'cancel'])->name('order-cancel.store');
    Route::get(lp('siparisler/{order}/yeniden', 'orders/{order}/reorder'), [OrderController::class, 'reorderLink'])->name('order-reorder.link')->kind('private');
    Route::post(lp('siparisler/{order}/yeniden', 'orders/{order}/reorder'), [OrderController::class, 'reorder'])->name('order-reorder');
    Route::get(lp('siparisler/{order}/iade', 'orders/{order}/return'), [ReturnController::class, 'create'])->name('return-request')->kind('private');
    Route::post(lp('siparisler/{order}/iade', 'orders/{order}/return'), [ReturnController::class, 'store'])->name('return-request.store');
    Route::get(lp('iadeler', 'returns'), [ReturnController::class, 'index'])->name('returns')->kind('private');
    Route::get(lp('iadeler/{return}', 'returns/{return}'), [ReturnController::class, 'show'])->name('return-detail')->kind('private');
    Route::post(lp('iadeler/{return}/yeni-kod', 'returns/{return}/new-code'), [ReturnController::class, 'renewCode'])->name('return-code.renew');

    Route::get(lp('abonelikler', 'subscriptions'), [SubscriptionController::class, 'index'])->name('subscriptions')->kind('private');
    Route::get(lp('abonelikler/{subscription}', 'subscriptions/{subscription}'), [SubscriptionController::class, 'show'])->name('subscription-detail')->kind('private');
    Route::post(lp('abonelikler/{subscription}', 'subscriptions/{subscription}'), [SubscriptionController::class, 'update'])->name('subscription.update');
    Route::get(lp('abonelikler/{subscription}/atla', 'subscriptions/{subscription}/skip'), [SubscriptionController::class, 'skipLink'])->name('subscription.skip.link')->kind('private');
    Route::post(lp('abonelikler/{subscription}/atla', 'subscriptions/{subscription}/skip'), [SubscriptionController::class, 'skip'])->name('subscription.skip');

    Route::get(lp('kuponlar', 'coupons'), [LoyaltyController::class, 'coupons'])->name('coupons')->kind('private');
    Route::get(lp('puanlar', 'points'), [LoyaltyController::class, 'points'])->name('points')->kind('private');
    Route::get(lp('puanlar/cuzdan/{wallet}', 'points/wallet/{wallet}'), [WalletController::class, 'loyalty'])->whereIn('wallet', ['apple', 'google'])->name('wallet.loyalty')->kind('private');
    Route::get(lp('davet', 'invite'), [LoyaltyController::class, 'referral'])->name('referral')->kind('private');
    Route::post(lp('davet', 'invite'), [LoyaltyController::class, 'sendReferralLink'])->middleware('throttle:forms')->name('referral.send');

    Route::get(lp('tekrar-al', 'buy-again'), [TasteController::class, 'buyAgain'])->name('buy-again')->kind('private');
    Route::get(lp('koku-profilim', 'scent-profile'), [TasteController::class, 'profile'])->name('scent-profile')->kind('private');
    Route::post(lp('koku-profilim', 'scent-profile'), [TasteController::class, 'updateProfile'])->name('scent-profile.update');
    Route::get(lp('hatirlaticilar', 'reminders'), [TasteController::class, 'reminders'])->name('reminders')->kind('private');
    Route::post(lp('hatirlaticilar', 'reminders'), [TasteController::class, 'updateReminders'])->name('reminders.update');

    Route::get(lp('guvenlik', 'security'), [SecurityController::class, 'show'])->name('account-security')->kind('private');
    Route::post(lp('guvenlik/sifre', 'security/password'), [SecurityController::class, 'password'])->name('account-security.password');
    Route::post(lp('guvenlik/oturumlar', 'security/sessions'), [SecurityController::class, 'logoutOthers'])->name('account-security.sessions');
    Route::get(lp('hesabi-sil', 'delete-account'), [ProfileController::class, 'deleteForm'])->name('delete-account')->kind('private');
    Route::delete(lp('hesabi-sil', 'delete-account'), [ProfileController::class, 'destroy'])->name('delete-account.destroy');
    Route::get(lp('veri-kopyasi', 'data-export'), [ProfileController::class, 'export'])->name('data-export')->kind('private');

    Route::get(lp('stok-bildirimleri', 'stock-alerts'), [AccountStockAlertController::class, 'index'])->name('stock-alerts')->kind('private');
    Route::delete(lp('stok-bildirimleri/{alert}', 'stock-alerts/{alert}'), [AccountStockAlertController::class, 'destroy'])->name('stock-alerts.destroy');

    Route::get(lp('adresler', 'addresses'), [AddressController::class, 'index'])->name('addresses')->kind('private');
    Route::get(lp('adresler/yeni', 'addresses/new'), [AddressController::class, 'create'])->name('address-form')->kind('private');
    Route::post(lp('adresler', 'addresses'), [AddressController::class, 'store'])->name('addresses.store');
    Route::get(lp('adresler/{address}', 'addresses/{address}'), [AddressController::class, 'edit'])->name('address-edit')->kind('private');
    Route::put(lp('adresler/{address}', 'addresses/{address}'), [AddressController::class, 'update'])->name('addresses.update');
    Route::delete(lp('adresler/{address}', 'addresses/{address}'), [AddressController::class, 'destroy'])->name('addresses.destroy');
    Route::post(lp('adresler/{address}/varsayilan', 'addresses/{address}/default'), [AddressController::class, 'makeDefault'])->name('addresses.default');

    Route::get(lp('kartlar', 'cards'), [PaymentMethodController::class, 'index'])->name('payment-methods')->kind('private');
    Route::delete(lp('kartlar/{card}', 'cards/{card}'), [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');

    Route::get(lp('bilgilerim', 'profile'), [ProfileController::class, 'edit'])->name('profile')->kind('private');
    Route::put(lp('bilgilerim', 'profile'), [ProfileController::class, 'update'])->name('profile.update');
    Route::get(lp('iletisim-tercihleri', 'communication'), [CommunicationController::class, 'edit'])->name('communication')->kind('private');
    Route::put(lp('iletisim-tercihleri', 'communication'), [CommunicationController::class, 'update'])->name('communication.update');
    Route::post(lp('iletisim-tercihleri/bildirim', 'communication/push'), [PushSubscriptionController::class, 'store'])->middleware('throttle:30,1')->name('communication.push.store');
    Route::delete(lp('iletisim-tercihleri/bildirim', 'communication/push'), [PushSubscriptionController::class, 'destroy'])->middleware('throttle:30,1')->name('communication.push.destroy');

    Route::get(lp('degerlendirmeler', 'reviews'), [AccountReviewController::class, 'index'])->name('account-reviews')->kind('private');
});

/* Signed links from e-mails: no account needed. */
Route::get(lp('memnuniyet/{order}', 'satisfaction/{order}'), [SatisfactionController::class, 'show'])->name('satisfaction')->kind('private');
Route::post(lp('memnuniyet/{order}', 'satisfaction/{order}'), [SatisfactionController::class, 'store'])->middleware('throttle:forms')->name('satisfaction.store');
Route::get(lp('degerlendir/{order}', 'review/{order}'), [ReviewWriteController::class, 'show'])->name('review-write')->kind('private');
Route::post(lp('degerlendir/{order}', 'review/{order}'), [ReviewWriteController::class, 'store'])->name('review-write.store');
Route::get(lp('hediye-kartiniz', 'your-gift-card'), [GiftLinkController::class, 'giftCard'])->name('gift-card-view')->kind('private');
Route::get(lp('bilet', 'ticket'), [TicketController::class, 'show'])->name('event-ticket')->kind('private');
Route::get(lp('hediye-kartiniz/cuzdan/{wallet}', 'your-gift-card/wallet/{wallet}'), [WalletController::class, 'giftCard'])->whereIn('wallet', ['apple', 'google'])->name('wallet.gift-card')->kind('private');
Route::get(lp('hediye-fisi', 'gift-receipt'), [GiftLinkController::class, 'giftReceipt'])->name('gift-receipt')->kind('private');
Route::get(lp('e-posta-tercihleri', 'email-preferences'), [UnsubscribeController::class, 'show'])->name('unsubscribe')->kind('private');
Route::post(lp('e-posta-tercihleri', 'email-preferences'), [UnsubscribeController::class, 'update'])->name('unsubscribe.update');
Route::get(lp('davet/{code}', 'invite/{code}'), ReferralLandingController::class)->name('referral-landing');

Route::get(lp('cevrimdisi', 'offline'), OfflineController::class)->name('offline')->kind('private');
