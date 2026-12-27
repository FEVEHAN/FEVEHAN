<?php

namespace App\Http\Controllers\Account;

use App\Domain\Notifications\MessagePreferences;
use App\Domain\Notifications\Notifier;
use App\Domain\Subscriptions\BuyAgain;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\Room;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ReminderRequest;
use App\Http\Requests\Account\TasteProfileRequest;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\Reminder;
use App\Models\ScentFamily;
use App\Models\User;
use App\Support\Format;
use App\View\Storefront;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The customer's taste and dates (pages_member.scent_profile, reminders):
 * who they are as a nose and the same choices to correct it; the days
 * coming up, the important days to switch on, their own days and the
 * refills. Used only for suggestions and reminder e-mails on this site.
 */
class TasteController extends Controller
{
    /** Product kinds a suggestion never is (refills, sets, gift cards, accessories). */
    private const NOT_SUGGESTED = [ProductType::Refill, ProductType::GiftSet, ProductType::GiftCard, ProductType::Accessory, ProductType::JarRefill, ProductType::EventTicket];

    /** Upcoming days shown at the top of the reminders page. */
    private const UPCOMING = 5;

    /** The room tiles' icons (data.py › ROOM_CHOICES). */
    public const ROOM_ICONS = ['living' => 'home', 'bedroom' => 'clock', 'bath' => 'drop', 'kitchen' => 'flame', 'office' => 'book', 'hall' => 'key'];

    /**
     * Each family's character, for the identity line (Turkish keys).
     *
     * @var array<string, string>
     */
    private const MOODS = [
        'woody' => 'Sıcak, derin, akşam kokuları',
        'spicy' => 'Sıcak, baharatlı, akşam kokuları',
        'floral' => 'Yumuşak, çiçekli, gün boyu kokular',
        'fresh' => 'Ferah, yeşil, sabah kokuları',
        'sweet' => 'Yumuşak, tatlı, sarıp sarmalayan kokular',
        'citrus' => 'Parlak, ferah, sabah kokuları',
        'smoky' => 'Derin, isli, akşam kokuları',
        'herbal' => 'Temiz, bitkisel, gün boyu kokular',
    ];

    public function profile(Request $request): View
    {
        $user = $request->user();
        $profile = (array) ($user->scent_profile ?? []);
        $families = ScentFamily::query()->orderBy('sort')->orderBy('id')->get();
        $byKey = $families->keyBy(fn (ScentFamily $family): string => $this->familyKey($family));
        $ranked = $this->rankedFamilies($profile);

        return view('pages.account.scent-profile', [
            'profile' => $profile,
            'families' => $families,
            'identity' => $this->identity($user, $profile, $ranked, $byKey),
            'affinity' => collect((array) ($profile['affinity'] ?? []))
                ->sortDesc()
                ->filter(fn (mixed $value, string $key): bool => $byKey->has($key))
                ->map(fn (mixed $value, string $key): array => ['name' => (string) $byKey->get($key)->name, 'value' => (int) $value])
                ->values()
                ->all(),
            'picks' => $this->picks($profile, $ranked),
            'avoid' => TasteProfileRequest::AVOID,
            'rooms' => Room::cases(),
            'roomIcons' => self::ROOM_ICONS,
        ]);
    }

    public function updateProfile(TasteProfileRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->isDeletion()) {
            $user->forceFill(['scent_profile' => null])->save();

            return redirect()->route('scent-profile')->setStatusCode(303)
                ->with('status', __('Koku profiliniz silindi. Öneriler artık yalnız baktığınız ürüne göre seçilir.'));
        }

        $user->forceFill(['scent_profile' => $request->profile((array) ($user->scent_profile ?? []))])->save();

        return redirect()->route('scent-profile')->setStatusCode(303)->with('status', __('Koku profiliniz kaydedildi.'));
    }

    /** Tekrar Al (pages_member.buy_again): data from the account-orders area's BuyAgain. */
    public function buyAgain(Request $request, BuyAgain $buyAgain): View
    {
        return view('pages.account.buy-again', $buyAgain->page($request->user()));
    }

    public function reminders(Request $request, Notifier $notifier): View
    {
        $user = $request->user();
        $today = CarbonImmutable::today();
        $preferences = MessagePreferences::ofMember($user);
        $reminders = $user->reminders()->with(['occasion', 'product'])->orderBy('created_at')->orderBy('id')->get();
        $occasions = Occasion::query()->orderBy('sort')->orderBy('id')->get();
        $byOccasion = $reminders->where('kind', 'occasion')->keyBy('occasion_id');
        $personal = $reminders->where('kind', 'personal')->values();
        $editing = $request->filled('edit') ? $personal->firstWhere('id', (int) $request->query('edit')) : null;

        return view('pages.account.reminders', [
            'emailConsent' => $notifier->hasMarketingConsent((string) $user->email, $user),
            'switchedOff' => ! $preferences['occasions'] || ! $preferences['refill'],
            'upcoming' => $this->upcoming($reminders, $today),
            'occasions' => $occasions->map(fn (Occasion $occasion): array => [
                'key' => $occasion->key,
                'name' => (string) $occasion->name,
                'meta' => (string) $occasion->description,
                'date' => $occasion->next_date,
                'on' => (bool) $byOccasion->get($occasion->getKey())?->is_active,
            ])->all(),
            'personal' => $personal->map(fn (Reminder $reminder): array => [
                'id' => $reminder->getKey(),
                'title' => (string) $reminder->title,
                'meta' => ($reminder->repeats_yearly ? __('Her yıl') : __('Bir kez')).' · '.$this->before($reminder->days_before),
                'tile' => $this->tile($reminder->nextDate()),
                'on' => $reminder->is_active,
            ])->all(),
            'refills' => $reminders->where('kind', 'refill')->filter(fn (Reminder $reminder): bool => $reminder->product !== null)->values()->map(fn (Reminder $reminder): array => [
                'id' => $reminder->getKey(),
                'slug' => (string) $reminder->product->slug,
                'title' => (string) $reminder->product->name,
                'meta' => trans_choice('{1} Tahmini bitiş · :days gün önce e-posta|[0,*] Tahmini bitiş · :days gün önce e-posta', (int) ($reminder->days_before), ['days' => $reminder->days_before]),
                'tile' => $this->tile($reminder->remind_on),
                'on' => $reminder->is_active,
            ])->all(),
            'editing' => $editing,
            'recipients' => [
                'mother' => __('Anne'),
                'father' => __('Baba'),
                'partner' => __('Eş ya da Sevgili'),
                'friend' => __('Arkadaş'),
                'colleague' => __('İş Arkadaşı'),
                'other' => __('Diğer'),
            ],
            'daysBefore' => [3 => __('3 Gün Önce'), 7 => __('1 Hafta Önce'), 14 => __('2 Hafta Önce')],
        ]);
    }

    public function updateReminders(ReminderRequest $request): RedirectResponse
    {
        $user = $request->user();

        $status = match ($request->action()) {
            'delete' => $this->deleteReminder($user, (int) $request->input('delete_reminder')),
            'toggle' => $this->toggleReminder($user, (int) $request->input('reminder'), array_key_exists((string) $request->input('reminder'), (array) $request->input('active', []))),
            'refill' => $this->toggleRefill($user, (int) $request->input('refill_reminder'), array_filter((array) $request->input('refill', [])) !== []),
            'save' => $this->saveReminder($user, $request),
            default => $this->saveOccasions($user, (array) $request->input('occasions', [])),
        };

        return redirect()->route('reminders')->setStatusCode(303)->with('status', $status);
    }

    /**
     * Families nearest first: the shop's affinity when there is one, then
     * the ones the customer chose.
     *
     * @param  array<string, mixed>  $profile
     * @return list<string>
     */
    private function rankedFamilies(array $profile): array
    {
        $affinity = collect((array) ($profile['affinity'] ?? []))->sortDesc()->keys()->all();

        return array_values(array_unique([...$affinity, ...(array) ($profile['families'] ?? [])]));
    }

    /**
     * "Odunsu ve Baharatlı" with its character, strength and rooms, and
     * what it rests on (items ordered, reviews, the scent finder's day).
     *
     * @param  array<string, mixed>  $profile
     * @param  list<string>  $ranked
     * @param  Collection<string, ScentFamily>  $byKey
     * @return array{value: string, note: string, basis: string}
     */
    private function identity(User $user, array $profile, array $ranked, Collection $byKey): array
    {
        $names = collect($ranked)->filter(fn (string $key): bool => $byKey->has($key))
            ->map(fn (string $key): string => (string) $byKey->get($key)->name)->values();

        if ($names->isEmpty()) {
            return [
                'value' => __('Henüz Belli Değil'),
                'note' => __('Aşağıdan sevdiğiniz aileleri seçin ya da Koku Bulucuyu yapın; önerileri buna göre seçeriz.'),
                'basis' => $this->basis($user, $profile),
            ];
        }

        $first = $ranked[0];
        $mood = __(self::MOODS[$first] ?? 'Size özel kokular');
        $note = $names->count() > 2
            ? __(':mood; yanında bir tutam :family.', ['mood' => $mood, 'family' => self::lower($names[2])])
            : $mood.'.';
        $rooms = collect((array) ($profile['rooms'] ?? []))
            ->map(fn (string $room): ?string => Room::tryFrom($room)?->label())
            ->filter()
            ->map(fn (string $label): string => self::lower($label))
            ->values();
        $strength = match ($profile['strength'] ?? null) {
            'light' => __('Hafif yoğunluk'),
            'strong' => __('Yüksek yoğunluk'),
            'medium' => __('Orta yoğunluk'),
            default => null,
        };

        if ($strength !== null) {
            $note .= ' '.($rooms->isNotEmpty() ? __(':strength, :rooms.', ['strength' => $strength, 'rooms' => self::listText($rooms->all())]) : $strength.'.');
        }

        return [
            'value' => $names->count() > 1 ? __(':first ve :second', ['first' => $names[0], 'second' => $names[1]]) : $names[0],
            'note' => $note,
            'basis' => $this->basis($user, $profile),
        ];
    }

    /** @param  array<string, mixed>  $profile */
    private function basis(User $user, array $profile): string
    {
        $items = (int) $user->orders()
            ->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::PendingPayment])
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->sum('order_items.quantity');
        $reviews = $user->reviews()->count();
        $answered = filled($profile['finder_answered_at'] ?? null) ? CarbonImmutable::parse($profile['finder_answered_at']) : null;
        $parts = array_values(array_filter([
            $items > 0 ? trans_choice(':count ürün siparişiniz', (int) $items, ['count' => number_text($items)]) : null,
            $reviews > 0 ? trans_choice(':count değerlendirmeniz', $reviews, ['count' => number_text($reviews)]) : null,
            $answered !== null ? __(':date:suffixki Koku Bulucu yanıtlarınız', ['date' => date_text($answered, 'day'), 'suffix' => tr_suffix(date_text($answered, 'day'))]) : null,
        ]));

        if ($parts === []) {
            return __('Seçimleriniz. Sipariş verdikçe ve değerlendirme yazdıkça kendiliğinden güncellenir.');
        }

        return __(':parts. Yeni siparişlerle kendiliğinden güncellenir.', ['parts' => self::listText($parts)]);
    }

    /**
     * Three products for the profile: the nearest families first, nothing
     * with an avoided note, only what can be bought now.
     *
     * @param  array<string, mixed>  $profile
     * @param  list<string>  $ranked
     * @return Collection<int, Product>
     */
    private function picks(array $profile, array $ranked): Collection
    {
        $liked = array_values(array_unique([...(array) ($profile['families'] ?? []), ...array_slice($ranked, 0, 2)]));

        if ($liked === []) {
            return collect();
        }

        $avoided = collect((array) ($profile['avoid'] ?? []))
            ->flatMap(fn (string $key): array => TasteProfileRequest::AVOID[$key][1] ?? [])
            ->all();
        $order = array_flip($ranked);

        return Product::query()
            ->visible()
            ->withCardData()
            ->with('scentFamily')
            ->whereNotIn('type', array_map(fn (ProductType $type): string => $type->value, self::NOT_SUGGESTED))
            ->whereHas('scentFamily', fn ($query) => $query->whereIn('key', $liked))
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $product): bool => $product->is_purchasable && ! $this->hasNote($product, $avoided))
            ->sortBy(fn (Product $product): int => $order[$this->familyKey($product->scentFamily)] ?? PHP_INT_MAX)
            ->take(3)
            ->values();
    }

    /** @param  list<string>  $words */
    private function hasNote(Product $product, array $words): bool
    {
        if ($words === []) {
            return false;
        }

        $notes = array_map(fn (string $note): string => tr_lower(trim($note)), explode(',', (string) $product->translate('notes_summary', 'tr')));

        foreach ($notes as $note) {
            foreach ($words as $word) {
                if ($note === $word || str_starts_with($note, $word.' ')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The next days: important days switched on and the customer's own,
     * nearest first; the first one dark, with the season's last order day
     * when it falls before it.
     *
     * @param  Collection<int, Reminder>  $reminders
     * @return list<array{date: CarbonInterface, title: string, meta: string, soon: bool}>
     */
    private function upcoming(Collection $reminders, CarbonImmutable $today): array
    {
        $season = app(Storefront::class)->season();

        $days = $reminders
            ->filter(fn (Reminder $reminder): bool => $reminder->is_active && in_array($reminder->kind, ['personal', 'occasion'], true))
            ->filter(fn (Reminder $reminder): bool => $reminder->kind === 'personal' || $reminder->occasion !== null)
            ->map(function (Reminder $reminder) use ($today): array {
                $date = $reminder->kind === 'occasion' && $reminder->occasion->next_date !== null && ! $reminder->occasion->next_date->isBefore($today)
                    ? CarbonImmutable::parse($reminder->occasion->next_date)
                    : CarbonImmutable::parse($reminder->nextDate());

                return [
                    'date' => $date,
                    'title' => $reminder->kind === 'occasion' ? (string) $reminder->occasion->name : (string) $reminder->title,
                    'kind' => $reminder->kind === 'occasion' ? __('Önemli gün') : __('Kişisel'),
                ];
            })
            ->reject(fn (array $day): bool => $day['date']->isBefore($today))
            ->sortBy(fn (array $day): int => $day['date']->getTimestamp())
            ->take(self::UPCOMING)
            ->values();

        return $days->map(function (array $day, int $index) use ($today, $season): array {
            $left = (int) $today->diffInDays($day['date']);
            $parts = [$day['kind'], $left === 0 ? __('Bugün') : trans_choice(':count gün kaldı', $left, ['count' => $left])];
            $lastOrder = $season['last_order'] ?? null;

            if ($index === 0 && $lastOrder !== null && ! $lastOrder->isBefore($today) && $lastOrder->isBefore($day['date'])) {
                $parts[] = __('hediye için son sipariş :date', ['date' => date_text($lastOrder, 'day')]);
            }

            return [
                'date' => $day['date'],
                'title' => $day['title'],
                'meta' => implode(' · ', $parts),
                'soon' => $index === 0,
            ];
        })->all();
    }

    private function deleteReminder(User $user, int $id): string
    {
        $reminder = $user->reminders()->where('kind', 'personal')->whereKey($id)->firstOrFail();
        $reminder->delete();

        return __('“:title” hatırlatıcısı silindi.', ['title' => $reminder->title]);
    }

    private function toggleReminder(User $user, int $id, bool $on): string
    {
        $reminder = $user->reminders()->where('kind', 'personal')->whereKey($id)->firstOrFail();
        $reminder->forceFill(['is_active' => $on])->save();

        return $on
            ? __('“:title” için hatırlatma açıldı.', ['title' => $reminder->title])
            : __('“:title” için hatırlatma kapatıldı.', ['title' => $reminder->title]);
    }

    private function toggleRefill(User $user, int $id, bool $on): string
    {
        $reminder = $user->reminders()->with('product')->where('kind', 'refill')->whereKey($id)->firstOrFail();
        $reminder->forceFill(['is_active' => $on])->save();
        $name = (string) $reminder->product?->name;

        return $on
            ? __(':product bitmeden önce hatırlatacağız.', ['product' => $name])
            : __(':product için bitiş hatırlatması kapatıldı.', ['product' => $name]);
    }

    private function saveReminder(User $user, ReminderRequest $request): string
    {
        $attributes = [
            'kind' => 'personal',
            'title' => trim((string) $request->input('title')),
            'recipient' => $request->input('recipient') ?: null,
            'remind_on' => $request->input('date'),
            'repeats_yearly' => $request->boolean('yearly'),
            'days_before' => $request->integer('remind_days_before'),
        ];

        if ($request->filled('edit')) {
            $reminder = $user->reminders()->where('kind', 'personal')->whereKey($request->integer('edit'))->firstOrFail();
            $reminder->update($attributes);

            return __('“:title” hatırlatıcısı kaydedildi.', ['title' => $reminder->title]);
        }

        $reminder = $user->reminders()->create($attributes + ['is_active' => true]);

        return __('“:title” eklendi; :date gününden :before size yazarız.', [
            'title' => $reminder->title,
            'date' => date_text($reminder->nextDate()),
            'before' => in_sentence($this->before($reminder->days_before)),
        ]);
    }

    /**
     * "Önemli Günleri Kaydet": a reminder row per important day, on or off
     * as switched; one week before, every year.
     *
     * @param  array<string, mixed>  $switches
     */
    private function saveOccasions(User $user, array $switches): string
    {
        $existing = $user->reminders()->where('kind', 'occasion')->get()->keyBy('occasion_id');

        foreach (Occasion::query()->get() as $occasion) {
            $on = filled($switches[$occasion->key] ?? null);
            $reminder = $existing->get($occasion->getKey());

            if ($reminder !== null) {
                $reminder->forceFill(['is_active' => $on, 'remind_on' => $occasion->next_date ?? $reminder->remind_on])->save();
            } elseif ($on) {
                $user->reminders()->create([
                    'kind' => 'occasion',
                    'occasion_id' => $occasion->getKey(),
                    'remind_on' => $occasion->next_date ?? now()->toDateString(),
                    'repeats_yearly' => true,
                    'days_before' => 7,
                    'is_active' => true,
                ]);
            }
        }

        return __('Önemli günleriniz kaydedildi.');
    }

    /** "1 hafta önce", "2 hafta önce", "3 gün önce". */
    private function before(int $days): string
    {
        return $days > 0 && $days % 7 === 0
            ? trans_choice(':count hafta önce', intdiv($days, 7), ['count' => intdiv($days, 7)])
            : trans_choice(':count gün önce', $days, ['count' => $days]);
    }

    /**
     * A date tile's parts (the row's own markup in x-date-list's slot).
     *
     * @return array{iso: string, short: string, day: int, december: bool}
     */
    private function tile(CarbonInterface $date): array
    {
        $months = Format::months();

        return [
            'iso' => $date->toDateString(),
            'short' => mb_substr($months[$date->month], 0, 3),
            'day' => $date->day,
            'december' => $date->month === 12,
        ];
    }

    private function familyKey(?ScentFamily $family): string
    {
        $key = $family?->key;

        return $key instanceof \BackedEnum ? (string) $key->value : (string) $key;
    }

    /** As a word inside a sentence in the page's language. */
    private static function lower(string $text): string
    {
        return in_sentence($text);
    }

    /**
     * "a, b ve c" / "a, b and c".
     *
     * @param  list<string>  $items
     */
    private static function listText(array $items): string
    {
        if (count($items) < 2) {
            return (string) ($items[0] ?? '');
        }

        $last = array_pop($items);

        return implode(', ', $items).' '.__('ve').' '.$last;
    }
}
