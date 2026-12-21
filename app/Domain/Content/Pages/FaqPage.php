<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Faq;
use App\View\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The FAQ (pages_content.py › faq): the groups with their questions, the
 * FAQPage JSON-LD of every question, and the channels under “Yanıt
 * Bulamadınız mı?”.
 */
class FaqPage implements ContentPage
{
    public function __construct(private Faq $faq, private Storefront $storefront) {}

    /**
     * @return array{groups: Collection<int, array<string, mixed>>, faqLd: array<string, mixed>, channels: list<array<string, string>>, hours: string}
     */
    public function data(Request $request): array
    {
        return [
            'groups' => $this->faq->groups(),
            'faqLd' => Faq::jsonLd($this->faq->items()),
            'channels' => [
                $this->storefront->channel('whatsapp', __('Genellikle 1 saat içinde yanıt')),
                $this->storefront->channel('phone'),
                $this->storefront->channel('mail'),
            ],
            'hours' => $this->storefront->hours(),
        ];
    }
}
