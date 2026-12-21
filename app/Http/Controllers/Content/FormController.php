<?php

namespace App\Http\Controllers\Content;

use App\Domain\Analytics\Ga4;
use App\Domain\Cart\CartException;
use App\Domain\Cart\CartService;
use App\Domain\Content\Forms\RecordFormSubmission;
use App\Enums\FormType;
use App\Events\KvkkRequestSubmitted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Forms\BoxBuilderRequest;
use App\Http\Requests\Forms\CareersRequest;
use App\Http\Requests\Forms\EarlyAccessRequest;
use App\Http\Requests\Forms\EventsRequest;
use App\Http\Requests\Forms\KvkkApplicationRequest;
use App\Http\Requests\Forms\SpaceScentingRequest;
use App\Http\Requests\Forms\WholesaleRequest;
use App\Models\FormSubmission;
use App\Models\KvkkRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The forms of the content and services pages (routes/storefront/content.php,
 * routes/storefront/services/routes.php): wholesale, events, space
 * scenting, early access, careers and the KVKK application are kept and
 * announced by event (the e-mails listen); build your own set fills the
 * cart. Every success is 303 (PRG).
 */
class FormController extends Controller
{
    public function wholesale(WholesaleRequest $request, RecordFormSubmission $record): RedirectResponse
    {
        $record(FormType::Wholesale, $request, [...$request->contact(), 'company' => $request->validated('company')], $request->details());
        Ga4::flash('generate_lead', ['lead_source' => 'wholesale']);

        return redirect()->to(route('wholesale').'#ws-form', 303)
            ->with('status', __('Başvurunuzu aldık. Mağazanızı inceleyip 3 iş günü içinde e-postayla yanıt vereceğiz.'));
    }

    public function events(EventsRequest $request, RecordFormSubmission $record): RedirectResponse
    {
        $record(FormType::Events, $request, $request->contact(), $request->details());
        Ga4::flash('generate_lead', ['lead_source' => 'events']);

        return redirect()->to(route('events').'#ev-form', 303)
            ->with('status', __('Etkinlik ekibimiz iki iş günü içinde size dönüş yapacak.'));
    }

    public function spaceScenting(SpaceScentingRequest $request, RecordFormSubmission $record): RedirectResponse
    {
        $record(FormType::SpaceScenting, $request, [...$request->contact(), 'company' => $request->validated('company')], $request->details());

        return redirect()->route('space-scenting', [], 303)
            ->with('status', __('Keşif görüşmesi için iki iş günü içinde sizi arayacağız.'));
    }

    /**
     * “Bana Haber Ver”: one e-mail when the sale opens. The same address and
     * collection are kept once; asking again says the same.
     */
    public function earlyAccess(EarlyAccessRequest $request, RecordFormSubmission $record): RedirectResponse
    {
        $email = $request->recipient();
        $notify = (string) $request->validated('notify');

        $known = FormSubmission::query()
            ->ofType(FormType::EarlyAccess)
            ->where('email', $email)
            ->where('data->notify', $notify)
            ->exists();

        if (! $known) {
            $record(FormType::EarlyAccess, $request, [
                'name' => $request->user()?->full_name,
                'email' => $email,
            ], ['notify' => $notify]);
        }

        return redirect()->to(route('early-access').'#ea-notify', 303)
            ->with('status', __('Satış başladığında :email adresine tek bir e-posta göndereceğiz.', ['email' => $email]));
    }

    public function careers(CareersRequest $request, RecordFormSubmission $record): RedirectResponse
    {
        /** @var UploadedFile $cv */
        $cv = $request->file('cv');
        $path = $this->storePrivately($cv, 'form-submissions/careers', 'cv', __('Özgeçmiş yüklenemedi. Yeniden deneyin.'));

        $record(FormType::Careers, $request, $request->contact(), $request->details(), [$path]);

        return redirect()->route('careers', [], 303)
            ->with('status', __('Başvurunuzu aldık. Her başvuruya 2 hafta içinde yanıt veririz.'));
    }

    /** A KVKK art. 11 application: numbered (KVKK-2026-000027), answered within 30 days. */
    public function kvkk(KvkkApplicationRequest $request): RedirectResponse
    {
        $attachments = collect($request->file('attachments', []))
            ->map(fn (UploadedFile $file): string => $this->storePrivately($file, 'form-submissions/kvkk', 'form', __('Ek belge yüklenemedi.')))
            ->values()
            ->all();

        $application = KvkkRequest::query()->create([
            ...$request->application(),
            'user_id' => $request->user()?->getKey(),
            'attachments' => $attachments === [] ? null : $attachments,
            'locale' => app()->getLocale(),
            'ip_address' => $request->ip(),
        ]);

        KvkkRequestSubmitted::dispatch($application);

        return redirect()->route('kvkk-request', [], 303)
            ->with('status', __('Başvurunuzu aldık. Başvuru numaranız :number; en geç 30 gün içinde ücretsiz yanıt vereceğiz.', ['number' => $application->number]))
            ->with('kvkk_number', $application->number);
    }

    /**
     * Build your own set: the picked products go into the cart in one box
     * (one box id on every line; the cart counts the set discount and the
     * wooden box from it), the note card on the cart's gift block. In the
     * background (data-add-to-cart) the answer is JSON for the drawer.
     */
    public function boxBuilder(BoxBuilderRequest $request, CartService $cart): JsonResponse|RedirectResponse
    {
        $products = $request->boxSet()->products();
        $box = ['id' => (string) Str::uuid(), 'type' => (string) $request->validated('box_type')];

        // The cart is opened first: a refused set takes its lines back, never the cart.
        $cart->cart(true);

        try {
            DB::transaction(function () use ($request, $cart, $products, $box): void {
                foreach ($request->slugs() as $slug) {
                    $variant = $products->get($slug)?->defaultVariant();

                    if ($variant === null) {
                        throw CartException::unavailable();
                    }

                    $cart->add((int) $variant->getKey(), 1, ['box' => $box]);
                }
            });
        } catch (CartException $exception) {
            $cart->forget();

            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }

        $message = $request->validated('gift_message');

        if (filled($message)) {
            $cart->setGift(true, (string) $message, (bool) ($cart->cart()?->gift_receipt ?? false));
        }

        $status = __('Ürünler sepetinize eklendi.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $status, 'count' => $cart->count()]);
        }

        return redirect()->route('cart', [], 303)->with('status', $status);
    }

    /**
     * An upload kept on the private disk (never public); a failed write is
     * an error on $field (the KVKK form shows `form` in its summary).
     *
     * @throws ValidationException
     */
    private function storePrivately(UploadedFile $file, string $folder, string $field, string $message): string
    {
        $path = $file->store($folder, 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $path;
    }
}
