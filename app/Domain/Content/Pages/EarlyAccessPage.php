<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\LoadsProductsBySlug;
use App\Enums\LoyaltyTier;
use App\Models\LoyaltyAccount;
use App\Models\Product;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Early access (design-system/src/pages_services.py › early_access;
 * decision 0097): who gets in and when (the openings as a timeline), where
 * the visitor stands (their tier and the way to Gold), a single reminder,
 * the collection, the rules. The collection is the panel's "early_access"
 * setting; Gold opens config('loyalty.early_access_hours') before everyone.
 * A signed-in visitor sees their own tier (a personal page); a guest sees
 * an invitation to sign in.
 */
class EarlyAccessPage implements ContentPage
{
    use LoadsProductsBySlug;

    /**
     * The collection when the "early_access" setting is missing: its name
     * (one per language), when it opens to everyone, its products (Turkish slugs),
     * when pre-orders ship, the key the reminder is filed under.
     */
    public const DEFAULTS = [
        'name' => ['tr' => 'Kış Koleksiyonu', 'en' => 'Winter Collection', 'de' => 'Winterkollektion', 'nl' => 'Wintercollectie', 'fr' => 'Collection d’hiver'],
        'opens_at' => '2027-01-02 10:00',
        'products' => ['kis-bahcesi', 'ilk-kar'],
        'ships_at' => '2027-01-12',
        'notify' => 'winter-2027',
    ];

    /**
     * @return array{collection: string, opensAt: CarbonImmutable, goldOpensAt: CarbonImmutable, shipsAt: ?CarbonImmutable, hours: int, notifyKey: string, products: Collection<int, Product>, milestones: list<array{0: string, 1: string, 2: ?string}>, gold: LoyaltyTier, member: ?array{tier: LoyaltyTier, spend: int, left: int}, pageKind?: string}
     */
    public function data(Request $request): array
    {
        $settings = $this->settings();
        $hours = (int) config('loyalty.early_access_hours');
        $opensAt = CarbonImmutable::parse($settings['opens_at']);
        $goldOpensAt = $opensAt->subHours($hours);
        $shipsAt = filled($settings['ships_at']) ? CarbonImmutable::parse($settings['ships_at']) : null;
        $gold = LoyaltyTier::Gold;
        $member = $this->member($request);

        return [
            'collection' => $this->name($settings['name']),
            'opensAt' => $opensAt,
            'goldOpensAt' => $goldOpensAt,
            'shipsAt' => $shipsAt,
            'hours' => $hours,
            'notifyKey' => (string) $settings['notify'],
            'products' => $this->productsBySlug(array_values((array) $settings['products'])),
            'milestones' => $this->milestones($gold, $goldOpensAt, $opensAt, $shipsAt),
            'gold' => $gold,
            'member' => $member,
            ...($member !== null ? ['pageKind' => 'private'] : []),
        ];
    }

    /**
     * The setting over the defaults: an empty value keeps the default,
     * except ships_at, which a collection without pre-orders leaves empty.
     *
     * @return array{name: mixed, opens_at: string, products: list<string>, ships_at: ?string, notify: string}
     */
    private function settings(): array
    {
        $stored = (array) Setting::get('early_access', []);

        return array_replace(self::DEFAULTS, array_filter(
            $stored,
            fn (mixed $value, string|int $key): bool => $key === 'ships_at' || filled($value),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /** The collection's name in the page's language ({tr, en} or one string). */
    private function name(mixed $name): string
    {
        if (is_array($name)) {
            return (string) ($name[app()->getLocale()] ?? $name['tr'] ?? reset($name));
        }

        return __((string) $name);
    }

    /**
     * The openings, oldest first: those passed are complete, the next one is
     * current.
     *
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    private function milestones(LoyaltyTier $gold, CarbonImmutable $goldOpensAt, CarbonImmutable $opensAt, ?CarbonImmutable $shipsAt): array
    {
        $milestones = [
            [__(':tier Üyeler', ['tier' => $gold->label()]), $goldOpensAt, true],
            [__('Herkes'), $opensAt, true],
        ];

        if ($shipsAt !== null) {
            $milestones[] = [__('Ön Siparişler Kargoda'), $shipsAt, false];
        }

        $current = false;

        return array_map(function (array $milestone) use (&$current): array {
            [$title, $at, $withTime] = $milestone;
            $state = null;

            if ($at->isPast()) {
                $state = 'complete';
            } elseif (! $current) {
                $state = 'current';
                $current = true;
            }

            return [$title, date_text($at).($withTime ? ', '.time_text($at) : ''), $state];
        }, $milestones);
    }

    /**
     * The signed-in visitor's tier, last-12-months spend and what is left to
     * Gold (kuruş); null for a guest.
     *
     * @return array{tier: LoyaltyTier, spend: int, left: int}|null
     */
    private function member(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        /** @var LoyaltyAccount|null $account */
        $account = $user->loyaltyAccount;
        $spend = (int) ($account?->spend_12m ?? 0);

        return [
            'tier' => $account?->tier ?? LoyaltyTier::Member,
            'spend' => $spend,
            'left' => max(0, LoyaltyTier::Gold->threshold() - $spend),
        ];
    }
}
