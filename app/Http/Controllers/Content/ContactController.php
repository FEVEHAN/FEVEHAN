<?php

namespace App\Http\Controllers\Content;

use App\Domain\Assistant\Assistant;
use App\Domain\Assistant\Conversations;
use App\Domain\Assistant\LiveSupport;
use App\Domain\Content\CompanyAddress;
use App\Domain\Content\ContactTopics;
use App\Domain\Content\SupportHours;
use App\Domain\Product\AskQuestion;
use App\Domain\Product\ProductLookup;
use App\Enums\ConversationState;
use App\Events\ContactSubmitted;
use App\Http\Controllers\Content\Concerns\MarksPrivatePages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\AssistantRequest;
use App\Http\Requests\Content\ContactRequest as ContactFormRequest;
use App\Models\ContactRequest;
use App\Models\Page;
use App\Models\Product;
use App\Support\Localization\Locales;
use App\View\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contact (/iletisim/) and the shopping assistant (/asistan/).
 *
 * Contact: the self-service tiles, the form (ContactRequest, numbered
 * TLP-2026-000184; ContactSubmitted sends the e-mails) and every other
 * way to reach us; “Şu an açığız” follows the team's hours.
 *
 * Assistant: the conversation (App\Domain\Assistant\Conversations), a
 * question or a suggestion posted to the page (PRG), and the actions on
 * the conversation: e-mail it, delete it.
 */
class ContactController extends Controller
{
    use MarksPrivatePages;

    public function show(Request $request): Response
    {
        return $this->markPrivate($request, response()->view('pages.content.contact', [
            'record' => Page::findByKey('contact'),
            'topics' => ContactTopics::options(),
            'topic' => ContactTopics::fromQuery($request->old('topic', $request->query('topic'))),
            'open' => SupportHours::team()->isOpen(),
            'contactLd' => $this->contactLd(),
            'returnDays' => (int) config('shop.return_days'),
        ]));
    }

    public function store(ContactFormRequest $request, ProductLookup $products, AskQuestion $askQuestion): RedirectResponse
    {
        $contact = ContactRequest::query()->create([
            ...$request->safe()->only(['topic', 'name', 'email', 'order_number', 'message']),
            'user_id' => $request->user()?->id,
            'locale' => app()->getLocale(),
            'ip_address' => $request->ip(),
        ]);

        ContactSubmitted::dispatch($contact);

        /* “Soru Sor” on a product page: the question also waits for its answer under the product (panel › Ürün Soruları). */
        $product = $contact->topic === 'product' && filled($request->validated('product'))
            ? $products->bySlug((string) $request->validated('product'))
            : null;

        if ($product !== null) {
            $askQuestion($product, (string) $contact->message, $contact->name, $contact->email, $request->user());
        }

        return redirect()->to(route('contact').'#ct-form', 303)
            ->with('status', __('Mesajınızı aldık. 1 iş günü içinde :email adresine yanıt vereceğiz.', ['email' => $contact->email]))
            ->with('contact_number', $contact->number);
    }

    public function assistant(Request $request, Conversations $conversations, LiveSupport $support, Storefront $storefront): View
    {
        $conversation = $conversations->current($request);
        $messages = $conversation?->messages ?? [Assistant::welcome()->toMessage()];
        $productIds = collect($messages)->pluck('products')->flatten()->filter()->unique()->values();
        $products = $productIds->isEmpty()
            ? collect()
            : Product::query()->visible()->withCardData()->whereIn('id', $productIds)->get()->keyBy('id');

        return view('pages.content.assistant', [
            'record' => Page::findByKey('assistant'),
            'messages' => $messages,
            'products' => $products,
            'conversation' => $conversation,
            'handedOver' => $conversation?->contact_request_id !== null && $conversation->wasHandedOver(),
            'waiting' => $conversation?->state->isLive() ?? false,
            'ahead' => $conversation?->state === ConversationState::Queued ? $support->ahead($conversation) : null,
            'agent' => $conversation?->state === ConversationState::Agent ? $conversation->agent : null,
            'typing' => $conversation !== null ? LiveSupport::typingLabel($conversation) : null,
            'socket' => LiveSupport::socket(),
            'suggestions' => Assistant::suggestions(),
            'live' => SupportHours::live(),
            'liveOpen' => SupportHours::live()->isOpen(),
            'storefront' => $storefront,
        ]);
    }

    public function ask(AssistantRequest $request, Conversations $conversations): RedirectResponse
    {
        $back = redirect()->to(route('assistant').'#chat-text', 303);

        return match ($request->input('action')) {
            'email' => $conversations->email($request)
                ? redirect()->to(route('assistant').'#as-data', 303)->with('status', __('Konuşmayı :email adresine gönderdik.', ['email' => $request->user()?->email]))
                : redirect()->to(route('assistant').'#as-data', 303)->withErrors(['form' => $request->user() === null
                    ? __('Konuşmayı e-postanıza gönderebilmemiz için giriş yapın.')
                    : __('Gönderilecek bir konuşma yok; önce bir soru sorun.')]),
            'delete' => $conversations->delete($request)
                ? redirect()->to(route('assistant').'#as-data', 303)->with('status', __('Konuşmayı sildik.'))
                : redirect()->to(route('assistant').'#as-data', 303)->withErrors(['form' => __('Silinecek bir konuşma yok.')]),
            default => tap($back, fn () => $conversations->ask($request, $request->question())),
        };
    }

    /**
     * schema.org ContactPage of the shop, with its customer service.
     *
     * @return array<string, mixed>
     */
    private function contactLd(): array
    {
        $company = (array) config('shop.company');

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ContactPage',
            'name' => __('İletişim'),
            'url' => route('contact'),
            'mainEntity' => [
                '@type' => 'Organization',
                '@id' => shop_url('/').'#organization',
                'name' => config('shop.brand'),
                'legalName' => $company['legal'] ?? config('shop.brand'),
                'url' => shop_url('/'),
                'address' => CompanyAddress::schema(),
                'email' => $company['email'] ?? null,
                'contactPoint' => [Arr::whereNotNull([
                    '@type' => 'ContactPoint',
                    'contactType' => 'customer service',
                    'telephone' => $this->telephone((string) ($company['phone_e164'] ?? '')),
                    'email' => $company['email'] ?? null,
                    'areaServed' => 'TR',
                    'availableLanguage' => Locales::all(),
                    'hoursAvailable' => SupportHours::team()->schema(),
                ])],
            ],
        ];
    }

    /** +908500000000 → +90-850-000-0000 (schema.org's usual form). */
    private function telephone(string $e164): string
    {
        return preg_match('/^\+(90)(\d{3})(\d{3})(\d{4})$/', $e164, $parts) === 1
            ? "+{$parts[1]}-{$parts[2]}-{$parts[3]}-{$parts[4]}"
            : $e164;
    }
}
