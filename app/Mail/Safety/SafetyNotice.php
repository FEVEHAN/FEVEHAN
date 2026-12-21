<?php

namespace App\Mail\Safety;

use App\Domain\Content\SafetyNotices;
use App\Mail\ShopMailable;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * A product the person bought has an open safety notice (written in the
 * panel). Not one of the design system's e-mails, so it sits in its own
 * folder; it uses their frame and components.
 */
class SafetyNotice extends ShopMailable
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param  array<string, mixed>  $notice */
    public function __construct(public Order $order, public array $notice)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Önemli Güvenlik Duyurusu · :title', ['title' => SafetyNotices::text($this->notice['title'] ?? '')]);
    }

    public function preheader(): string
    {
        return __('Bu ürünü kullanmayı bırakın; değişim ve iade ücretsizdir.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            'rows' => [
                [__('Ürün'), SafetyNotices::text($this->notice['product'] ?? '')],
                [__('Siparişiniz'), $this->order->number.' · '.date_text($this->order->placed_at)],
            ],
            'risk' => SafetyNotices::text($this->notice['risk'] ?? ''),
            'measure' => SafetyNotices::text($this->notice['action'] ?? ''),
            'noticeUrl' => route('recalls').'#rc-'.SafetyNotices::id($this->notice),
            'contactUrl' => route('contact', ['topic' => 'safety']),
        ];
    }
}
