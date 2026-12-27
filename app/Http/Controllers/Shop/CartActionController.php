<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Cart\CartException;
use App\Domain\Cart\CartService;
use App\Domain\Content\BoxSet;
use App\Domain\Product\GiftCardOptions;
use App\Http\Requests\Account\AddressRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Localization\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Add to cart (route cart.add) from every product form: the product card's
 * quick add, the buy box, the bundle, the wishlist's “add all”, buy again,
 * the box builder, the gift card and the personal label.
 *
 * With JavaScript the form posts in the background (enhance.js,
 * form[data-add-to-cart]: X-Requested-With, Accept: application/json): the
 * answer is JSON (the count and the message); enhance.js then opens the
 * cart drawer and sends cart:refresh, the drawer (Livewire) redraws itself.
 * A refusal is 422 with the field's message. Without JavaScript the form
 * posts normally: 303 to the cart page (POST → redirect → GET).
 */
class CartActionController
{
    public function add(Request $request, CartService $cart): JsonResponse|RedirectResponse
    {
        $giftCard = (array) config('shop.gift_card');
        $phoneCountry = strtoupper(trim((string) $request->input('recipient_phone_country', 'TR')));
        $request->merge([
            'recipient_phone_country' => $phoneCountry,
            'recipient_phone' => filled($request->input('recipient_phone')) ? AddressRequest::nationalNumber((string) $request->input('recipient_phone'), $phoneCountry) : null,
        ]);

        $data = $request->validate([
            'product' => ['nullable', 'string', 'max:255', 'required_without_all:products,bundle,items'],
            'size' => ['nullable', 'string', 'max:40'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.CartService::LINE_LIMIT],
            'products' => ['nullable', 'array', 'max:50'],
            'products.*' => ['string', 'max:255'],
            'bundle' => ['nullable', 'array', 'max:10'],
            'bundle.*' => ['string', 'max:255'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*' => ['string', 'max:255'],
            'gift_wrap' => ['nullable', 'boolean'],
            'personalize' => ['nullable', 'boolean'],
            'personalization_text' => ['nullable', 'required_if_accepted:personalize', 'string', 'max:24'],
            'label_text' => ['nullable', 'string', 'max:28'],
            'label_style' => ['nullable', Rule::in(['classic', 'modern', 'hand'])],
            'label_confirm' => ['exclude_without:label_text', 'accepted'],
            'purchase' => ['nullable', Rule::in(['once', 'subscribe'])],
            'subscription_interval' => ['nullable', 'required_if:purchase,subscribe', 'integer', Rule::in((array) config('shop.subscription.intervals'))],
            'amount' => ['nullable', 'string', 'max:10'],
            'custom_amount' => ['nullable', 'required_if:amount,custom', 'integer', 'between:'.intdiv((int) $giftCard['min'], 100).','.intdiv((int) $giftCard['max'], 100)],
            'delivery' => ['nullable', Rule::in(['email', 'self'])],
            'recipient_name' => ['exclude_if:delivery,self', 'nullable', 'required_if:delivery,email', 'string', 'max:80'],
            'recipient_email' => ['exclude_if:delivery,self', 'nullable', 'required_if:delivery,email', 'email', 'max:255'],
            'recipient_phone_country' => ['exclude_if:delivery,self', 'nullable', Rule::in(array_keys((array) config('shop.phone_countries', []) + (array) config('shop.phone_countries_more', [])))],
            'recipient_phone' => array_values(array_filter([
                'exclude_if:delivery,self',
                'nullable',
                'required_if:delivery,email',
                'string',
                'max:20',
                $phoneCountry === 'TR' ? 'regex:/^5\d{9}$/' : null,
                (new Phone)->countryField('recipient_phone_country'),
            ])),
            'message' => ['exclude_if:delivery,self', 'nullable', 'string', 'max:200'],
            'send_date' => ['exclude_if:delivery,self', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.GiftCardOptions::make()->lastSendDate()->toDateString()],
            'box_type' => ['nullable', Rule::in(['kraft', 'wooden'])],
            'gift_message' => ['nullable', 'string', 'max:'.(int) config('shop.gift_wrap.note_chars', 200)],
        ], $this->messages($giftCard));

        try {
            $added = filled($data['product'] ?? null)
                ? $this->addOne($cart, $data)
                : $this->addMany($cart, $data);
        } catch (CartException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }

        $message = $added > 1 ? __('Ürünler sepetinize eklendi.') : __('Ürün sepetinize eklendi.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message, 'count' => $cart->count()]);
        }

        return redirect()->route('cart', [], 303)->with('status', $message);
    }

    /**
     * What the buy box, the gift card form and the box builder say when a
     * field is wrong, in the page's language (the framework's own lines
     * would name the fields by their codes).
     *
     * @param  array<string, mixed>  $giftCard  config('shop.gift_card')
     * @return array<string, string>
     */
    private function messages(array $giftCard): array
    {
        $note = __('Not en fazla :max karakter olabilir.', ['max' => number_text((int) config('shop.gift_wrap.note_chars', 200))]);

        return [
            'product.*' => __('Bu ürün şu anda satışta değil.'),
            'quantity.*' => __('Adet 1 ile :max arasında olmalı.', ['max' => number_text(CartService::LINE_LIMIT)]),
            'custom_amount.*' => __('Tutar :min ile :max arasında olmalı.', [
                'min' => money((int) $giftCard['min'], false),
                'max' => money((int) $giftCard['max'], false),
            ]),
            'recipient_name.*' => __('Alıcının adını yazın.'),
            'recipient_email.required_if' => __('Alıcının e-posta adresini yazın.'),
            'recipient_email.*' => __('Alıcının e-posta adresini kontrol edin.'),
            'recipient_phone.required_if' => __('Alıcının cep telefonu numarasını yazın.'),
            'recipient_phone.*' => __('Geçerli bir cep telefonu numarası girin.'),
            'recipient_phone.'.Phone::class => __('Geçerli bir cep telefonu numarası girin.'),
            'recipient_phone_country.*' => __('Listeden bir ülke kodu seçin.'),
            'send_date.*' => __('Gönderim tarihi bugün ile bir yıl sonrası arasında olmalı.'),
            'message.*' => $note,
            'gift_message.*' => $note,
            'subscription_interval.*' => __('Teslimat sıklığını seçin.'),
            'personalization_text.required_if_accepted' => __('Etikete yazılacak metni yazın.'),
            'personalization_text.*' => __('Etiket yazısı en fazla :max karakter olabilir.', ['max' => number_text(24)]),
            'label_text.*' => __('Etiket yazısı en fazla :max karakter olabilir.', ['max' => number_text(28)]),
            'label_confirm.*' => __('Etiket yazısını kontrol edip onaylayın.'),
            'in' => __('Listeden bir seçenek seçin.'),
        ];
    }

    /**
     * One product with its choices (size, quantity, label, subscription, gift card).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CartException
     */
    private function addOne(CartService $cart, array $data): int
    {
        $product = $this->product((string) $data['product']) ?? throw CartException::unavailable();
        $variant = $this->variant($product, $data['size'] ?? null) ?? throw CartException::unavailable();
        $options = [];

        if (! empty($data['gift_wrap'])) {
            $options['gift_wrap'] = true;
        }

        if (! empty($data['personalize']) && filled($data['personalization_text'] ?? null)) {
            $options['personalization'] = ['text' => $data['personalization_text']];
        }

        if (filled($data['label_text'] ?? null)) {
            $options['personalization'] = ['text' => $data['label_text'], 'style' => $data['label_style'] ?? 'classic'];
        }

        if (($data['purchase'] ?? null) === 'subscribe') {
            $options['subscription'] = (int) $data['subscription_interval'];
        }

        if (filled($data['amount'] ?? null)) {
            $options['gift_card'] = $this->giftCard($data);
        }

        $cart->add((int) $variant->getKey(), (int) ($data['quantity'] ?? 1), $options);

        return 1;
    }

    /**
     * Several products at once: a bundle, buy again, the wishlist's “add all”
     * (the default size of each), or the box builder (items[] with box_type).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CartException
     */
    private function addMany(CartService $cart, array $data): int
    {
        $slugs = array_values(array_unique(array_merge(
            (array) ($data['products'] ?? []),
            (array) ($data['bundle'] ?? []),
            (array) ($data['items'] ?? []),
        )));
        /* A box (and with it the set discount) only for a whole set the box builder offers. */
        $boxSet = app(BoxSet::class);
        $isSet = count($slugs) === $boxSet->size() && count($boxSet->clean($slugs)) === $boxSet->size();
        $box = filled($data['box_type'] ?? null) && $isSet ? ['id' => (string) Str::uuid(), 'type' => $data['box_type']] : null;
        $added = 0;
        $refusal = null;

        foreach ($slugs as $slug) {
            $product = $this->product((string) $slug);
            $variant = $product !== null ? $this->variant($product, null) : null;

            if ($variant === null) {
                continue;
            }

            try {
                $cart->add((int) $variant->getKey(), 1, $box !== null ? ['box' => $box] : []);
                $added++;
            } catch (CartException $exception) {
                $refusal ??= $exception;
            }
        }

        if ($added === 0) {
            throw $refusal ?? CartException::unavailable();
        }

        if ($box !== null && filled($data['gift_message'] ?? null)) {
            $current = $cart->cart();
            $cart->setGift(true, (string) $data['gift_message'], (bool) ($current?->gift_receipt ?? false));
        }

        return $added;
    }

    /**
     * The gift card's amount (kuruş) and recipient, kept on the line.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws CartException
     */
    private function giftCard(array $data): array
    {
        $amount = $data['amount'] === 'custom' ? (int) $data['custom_amount'] : (int) $data['amount'];
        $kurus = $amount * 100;
        $limits = (array) config('shop.gift_card');

        if ($kurus < (int) $limits['min'] || $kurus > (int) $limits['max']) {
            throw new CartException(__('Tutar :min ile :max arasında olmalı.', [
                'min' => money((int) $limits['min'], false),
                'max' => money((int) $limits['max'], false),
            ]), 'custom_amount');
        }

        return array_filter([
            'amount' => $kurus,
            'delivery' => $data['delivery'] ?? 'email',
            'recipient_name' => $data['recipient_name'] ?? null,
            'recipient_email' => $data['recipient_email'] ?? null,
            'recipient_phone' => filled($data['recipient_phone'] ?? null)
                ? (new PhoneNumber((string) $data['recipient_phone'], (string) $data['recipient_phone_country']))->formatE164()
                : null,
            'message' => $data['message'] ?? null,
            'send_date' => $data['send_date'] ?? null,
        ], fn (mixed $value): bool => filled($value));
    }

    /** The product a form names: by its slug in either language, or by id. */
    private function product(string $value): ?Product
    {
        if (ctype_digit($value)) {
            return Product::query()->find((int) $value);
        }

        return Product::query()
            ->where(function ($query) use ($value): void {
                foreach (Locales::known() as $locale) {
                    $query->orWhere('slug->'.$locale, $value);
                }
            })
            ->first();
    }

    /** The size asked for (its size_code, or its SKU when it has none: the buy box's values), else the default variant, else the first. */
    private function variant(Product $product, ?string $size): ?ProductVariant
    {
        $variants = ProductVariant::query()->where('product_id', $product->getKey());

        if ($size !== null) {
            return (clone $variants)->where(fn ($query) => $query->where('size_code', $size)->orWhere('sku', $size))->first();
        }

        return $variants->orderByDesc('is_default')->orderBy('sort')->orderBy('id')->first();
    }
}
