<?php

namespace App\Mail;

use App\Domain\Content\Pages\DiscoveryProgramPage;
use App\Mail\Support\MailLines;
use App\Models\Product;
use App\Models\User;
use App\View\Storefront;
use Illuminate\Mail\Mailables\Address;

/**
 * Bir haftada üç kez bakılan ürün; haftada en çok bir kez, indirimsiz (İzinli). Otomasyon: ürün görüntülemeleri.
 *
 * The tip is the Önce Deneyin offer (discovery-program): its terms from
 * DiscoveryProgramPage::terms(), the set from the storefront, the return
 * window from config/loyalty.php.
 *
 * Design system: design-system/emails/browse-abandonment.html (75-emails.md).
 */
class BrowseAbandonment extends ShopMailable
{
    public function __construct(
        public User $user,
        public Product $product,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Merak Ettiğiniz Koku: :product', ['product' => $this->product->name]);
    }

    public function preheader(): string
    {
        return __('Keşif Seti’yle önce deneyebilirsiniz.');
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
        $variant = $this->product->variants->sortByDesc('is_default')->first();
        $lines = [];

        if ($variant !== null) {
            /* The size as the product card writes it ("220 g"). */
            $lines = MailLines::fromVariant($variant);
            $lines[0]['meta'] = __(':size · :count adet', ['size' => (string) $variant->name, 'count' => 1]);
        }

        $terms = DiscoveryProgramPage::terms();

        return [
            'lines' => $lines,
            'productSuffix' => tr_suffix((string) $this->product->name, 'dative'),
            'set' => app(Storefront::class)->discoverySet(),
            'setDays' => $terms['days'],
            'setOff' => money($terms['off'], false),
            'returnDays' => (int) config('loyalty.return_window_days'),
        ];
    }
}
