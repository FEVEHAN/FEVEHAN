<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailables\Address;

/**
 * Favorilerdeki değişiklik: fiyatı eklendiği günün altına inen ve yeniden satışa giren ürünler; günde en çok bir kez (İzinli). Otomasyon: automations:favourites.
 *
 * The subject names what happened: one favourite with its price or its
 * return, several with their number.
 *
 * Design system: design-system/emails/favourites-update.html (75-emails.md).
 */
class FavouritesUpdate extends ShopMailable
{
    /**
     * @param  Collection<int, WishlistItem>  $cheaper  the price fell since they were saved
     * @param  Collection<int, WishlistItem>  $restocked  they can be bought again
     */
    public function __construct(
        public User $user,
        public Collection $cheaper,
        public Collection $restocked,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        $count = $this->cheaper->count() + $this->restocked->count();
        $only = $count === 1 ? ($this->cheaper->first() ?? $this->restocked->first()) : null;

        return match (true) {
            $only !== null && $this->cheaper->isNotEmpty() => __(':product Şimdi :price', ['product' => $only->product->name, 'price' => money((int) $only->currentPrice())]),
            $only !== null => __(':product Yeniden Stokta', ['product' => $only->product->name]),
            $this->restocked->isEmpty() => __(':count Favorinizin Fiyatı Düştü', ['count' => $count]),
            $this->cheaper->isEmpty() => __(':count Favoriniz Yeniden Stokta', ['count' => $count]),
            default => __('Favorilerinizde :count Değişiklik Var', ['count' => $count]),
        };
    }

    public function preheader(): string
    {
        return match (true) {
            $this->restocked->isEmpty() => __('Listenize eklediğiniz günden daha ucuz.'),
            $this->cheaper->isEmpty() => __('Tükenmişti; şimdi satın alabilirsiniz.'),
            default => __('Fiyatı düşenler ve yeniden satışa girenler.'),
        };
    }

    public function isMarketing(): bool
    {
        return true;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        return ['lines' => MailLines::fromFavourites($this->cheaper, $this->restocked)];
    }
}
