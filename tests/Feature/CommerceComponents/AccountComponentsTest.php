<?php

namespace Tests\Feature\CommerceComponents;

use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Enums\ReferralStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * The account components (pages_account.py, pages_member.py, sg_commerce.py)
 * rendered as a page would, checked against the design system's markup:
 * classes, data hooks, ARIA and the Turkish copy with config numbers.
 * The records are unsaved stand-ins with the data contract's attribute
 * names (docs/20-architecture/15-laravel-build.md § 9).
 */
class AccountComponentsTest extends TestCase
{
    private const NBSP = "\u{00A0}";

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $template, array $data = []): string
    {
        return (string) $this->blade($template, $data);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(array $attributes): Model
    {
        $model = new class extends Model
        {
            protected $guarded = [];
        };

        return $model->forceFill($attributes);
    }

    private function address(int $id, string $title, bool $default): Model
    {
        $address = new class extends Model
        {
            protected $guarded = [];

            /** @return list<string> */
            public function lines(): array
            {
                return [$this->line, $this->place.' Mah., '.$this->district.' / '.$this->city.' '.$this->postal_code];
            }

            public function getFullNameAttribute(): string
            {
                return $this->first_name.' '.$this->last_name;
            }
        };

        return $address->forceFill([
            'id' => $id,
            'title' => $title,
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'phone' => '+905320000000',
            'line' => 'Moda Cad. No.: 12 D.: 4',
            'place' => 'Caferağa',
            'district' => 'Kadıköy',
            'city' => 'İstanbul',
            'postal_code' => '34710',
            'is_default' => $default,
        ]);
    }

    private function loyaltyAccount(LoyaltyTier $tier, int $spend, int $points = 1240, int $pending = 196): Model
    {
        return $this->record([
            'tier' => $tier,
            'tier_valid_until' => CarbonImmutable::parse('2027-12-31'),
            'spend_12m' => $spend,
            'balance_available' => $points,
            'balance_pending' => $pending,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(OrderStatus $status, array $attributes = []): Model
    {
        $order = new class extends Model
        {
            protected $guarded = [];

            public function getRouteKeyName(): string
            {
                return 'number';
            }

            public function getRouteKey(): mixed
            {
                return strtolower((string) $this->number);
            }
        };

        $order->forceFill(array_merge([
            'id' => 7,
            'number' => 'ORD-2026-000318',
            'status' => $status,
            'placed_at' => CarbonImmutable::parse('2026-12-14 09:12'),
            'grand_total' => 301500,
            'payment_method' => 'card',
            'transfer_due_at' => null,
            'delivered_at' => null,
        ], $attributes));

        $order->setRelation('items', new Collection([
            new Fluent(['quantity' => 2, 'product' => new Fluent(['shape' => 'jar', 'tone' => 'wax', 'images' => new Collection])]),
            new Fluent(['quantity' => 1, 'product' => new Fluent(['shape' => 'bottle', 'tone' => 'sage', 'images' => new Collection])]),
        ]));

        return $order;
    }

    private function product(): Fluent
    {
        return new Fluent([
            'name' => 'Yeşil İncir',
            'slug' => 'yesil-incir',
            'url' => '/yesil-incir/',
            'shape' => 'bottle',
            'tone' => 'sage',
            'images' => new Collection,
        ]);
    }

    public function test_stat_tile_is_a_link_with_href_and_a_box_without(): void
    {
        $link = $this->render('<x-stat-tile :label="$label" value="2" :href="$href" />', ['label' => 'Aktif Sipariş', 'href' => '/hesabim/siparisler/']);
        $box = $this->render('<x-stat-tile label="Davet" value="3" />');

        $this->assertSame('<a class="stat-tile" href="/hesabim/siparisler/"><span class="stat-tile__label">Aktif Sipariş</span><span class="stat-tile__value">2</span></a>', trim($link));
        $this->assertSame('<div class="stat-tile"><span class="stat-tile__label">Davet</span><span class="stat-tile__value">3</span></div>', trim($box));
    }

    public function test_order_track_draws_a_picture_or_named_steps(): void
    {
        $bar = trim($this->render('<x-order-track :stage="2" />'));
        $labelled = $this->render('<x-order-track :stage="2" labelled />');

        $this->assertSame('<div class="order-track" role="img" aria-label="Dört adımdan 2 adım tamamlandı"><span class="order-track__step" data-state="complete"></span>'
            .'<span class="order-track__step" data-state="complete"></span><span class="order-track__step" data-state="current"></span><span class="order-track__step"></span></div>', $bar);
        $this->assertStringContainsString('<ol class="order-track order-track--labelled" role="list">', $labelled);
        $this->assertStringContainsString('<li class="order-track__step" data-state="complete"><span class="visually-hidden">Tamamlandı: </span>Sipariş Alındı</li>', $labelled);
        $this->assertStringContainsString('<li class="order-track__step" data-state="current" aria-current="step">Kargoda</li>', $labelled);
        $this->assertStringContainsString('<li class="order-track__step">Teslim Edildi</li>', $labelled);
    }

    public function test_order_status_names_the_section_by_its_state(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-order-status icon="truck" :title="__('Kargoda')" :text="tagged('Tahmini teslim <0>17 Aralık, Perşembe</0>; kurye çıkınca SMS gelir.', ['<strong>'])">
                <x-order-track :stage="2" labelled />
                <x-slot:foot><p class="text-sm text-secondary">Yurtiçi Kargo · 123456789012</p></x-slot:foot>
            </x-order-status>
            BLADE);

        $this->assertStringContainsString('<section class="order-status" aria-labelledby="os-title"><div class="order-status__head"><span class="icon-well">', $html);
        $this->assertStringContainsString('<h2 class="order-status__title" id="os-title">Kargoda</h2><p class="order-status__text">Tahmini teslim <strong>17 Aralık, Perşembe</strong>; kurye çıkınca SMS gelir.</p>', $html);
        $this->assertStringContainsString('order-track--labelled', $html);
        $this->assertStringContainsString('<div class="order-status__foot"><p class="text-sm text-secondary">Yurtiçi Kargo · 123456789012</p></div></section>', $html);
        $this->assertStringContainsString('<span class="icon-well icon-well--success">', $this->render('<x-order-status icon="success" tone="success" title="Teslim Edildi" text="Teslim edildi." />'));
    }

    public function test_settings_section_puts_the_head_beside_the_fields(): void
    {
        $html = trim($this->render('<x-settings-section id="pf-who" title="Kişisel Bilgiler" text="Faturada ve kargoda bu ad yazar."><div class="form-row"></div></x-settings-section>'));
        $wide = $this->render('<x-settings-section title="Koku Profilim" wide heading="h3">Gövde</x-settings-section>');

        $this->assertSame('<section class="settings-section" aria-labelledby="pf-who"><div class="settings-section__head"><h2 class="title-sm" id="pf-who">Kişisel Bilgiler</h2>'
            .'<p class="settings-section__text">Faturada ve kargoda bu ad yazar.</p></div><div class="settings-section__body"><div class="form-row"></div></div></section>', $html);
        $this->assertStringContainsString('<section class="settings-section settings-section--wide" aria-labelledby="koku-profilim"><div class="settings-section__head"><h3 class="title-sm" id="koku-profilim">', $wide);
    }

    public function test_affinity_lists_each_family_with_its_bar_and_percentage(): void
    {
        $html = trim($this->render('<x-affinity :families="$families" />', ['families' => [['name' => 'Odunsu', 'value' => 82], ['Baharatlı', 64]]]));

        $this->assertSame('<ul class="affinity-list" role="list"><li class="affinity"><span>Odunsu</span><progress class="progress__bar" max="100" value="82" aria-label="Odunsu">%82</progress>'
            .'<span class="affinity__value">%82</span></li><li class="affinity"><span>Baharatlı</span><progress class="progress__bar" max="100" value="64" aria-label="Baharatlı">%64</progress>'
            .'<span class="affinity__value">%64</span></li></ul>', $html);
    }

    public function test_date_list_draws_the_date_tile_and_the_row_end(): void
    {
        $html = $this->render('<x-date-list :items="$items" />', ['items' => [
            ['date' => '2026-12-31', 'title' => 'Yılbaşı', 'meta' => 'Her yıl 31 Aralık', 'soon' => true, 'end' => new HtmlString('<button>Hatırlat</button>')],
            ['date' => CarbonImmutable::parse('2027-05-09'), 'title' => 'Anneler Günü', 'meta' => 'Mayıs’ın ikinci pazarı'],
        ]]);

        $this->assertStringContainsString('<ul class="date-list" role="list"><li class="date-item"><time class="date-tile date-tile--soon" datetime="2026-12-31"><span class="date-tile__month" data-i18n-context="ay">Ara</span>'
            .'<span class="date-tile__day">31</span></time><div class="date-item__body"><span class="date-item__title">Yılbaşı</span><span class="date-item__meta">Her yıl 31 Aralık</span></div>'
            .'<div class="date-item__end"><button>Hatırlat</button></div></li>', $html);
        $this->assertStringContainsString('<time class="date-tile" datetime="2027-05-09"><span class="date-tile__month">May</span><span class="date-tile__day">9</span></time>', $html);
    }

    public function test_confirm_dialog_posts_from_its_footer_form(): void
    {
        $html = $this->render('<x-confirm-dialog id="delete-address-2" title="Adresi silmek istiyor musunuz?" text="“İş” adresi hesabınızdan kaldırılır." action="/hesabim/adresler/2/" confirm="Adresi Sil" name="delete" value="2" method="delete" />');

        $this->assertStringStartsWith('<dialog class="dialog" id="delete-address-2" aria-labelledby="delete-address-2-title" closedby="any"><div class="overlay__header"><h2 class="overlay__title" id="delete-address-2-title">Adresi silmek istiyor musunuz?</h2>', trim($html));
        $this->assertMatchesRegularExpression('/<button class="icon-button"(?=[^>]*command="close" commandfor="delete-address-2")(?=[^>]*aria-label="Kapat")[^>]*>/', $html);
        $this->assertMatchesRegularExpression('/<button class="button"[^>]*command="close" commandfor="delete-address-2"[^>]*>Vazgeç<\/button>/', $html);
        $this->assertStringContainsString('<div class="overlay__body"><p>“İş” adresi hesabınızdan kaldırılır.</p></div><form class="overlay__footer overlay__footer--split" action="/hesabim/adresler/2/" method="post">', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('<input type="hidden" name="_method" value="DELETE">', $html);
        $this->assertMatchesRegularExpression('/<button class="button button--danger"[^>]*name="delete"[^>]*value="2"[^>]*>Adresi Sil<\/button><\/form><\/dialog>$/', trim($html));
        $this->assertStringNotContainsString('_method', $this->render('<x-confirm-dialog id="remove-card-1" title="Kartı kaldırmak istiyor musunuz?" text="Silinir." action="/kartlar/" confirm="Kartı Kaldır" name="remove_card" value="1" />'));
    }

    public function test_address_card_shows_the_default_without_a_form(): void
    {
        $default = $this->render('<x-address-card :address="$address" />', ['address' => $this->address(1, 'Ev', true)]);
        $other = $this->render('<x-address-card :address="$address" />', ['address' => $this->address(2, 'İş', false)]);

        $this->assertStringContainsString('<div class="address-card"><div class="address-card__header"><span>Ev</span><span class="badge badge--outline">Varsayılan</span></div>', $default);
        $this->assertStringContainsString('<p class="address-card__lines">Elif Demir<br>Moda Cad. No.: 12 D.: 4<br>Caferağa Mah., Kadıköy / İstanbul 34710<br>0532'.self::NBSP.'000'.self::NBSP.'00'.self::NBSP.'00</p>', $default);
        $this->assertStringContainsString('<div class="address-card__actions">', $default);
        $this->assertStringNotContainsString('make_default', $default);
        $this->assertStringContainsString('Düzenle<span class="visually-hidden">: Ev Adresi</span>', $default);
        $this->assertStringContainsString('commandfor="delete-address-1"', $default);

        $this->assertStringContainsString('<form class="address-card__actions" action="'.route('addresses.default', 2).'" method="post">', $other);
        $this->assertMatchesRegularExpression('/name="make_default" value="2"[^>]*>Varsayılan Yap<span class="visually-hidden">: İş Adresi<\/span><\/button>/', $other);
        $this->assertStringContainsString('Sil<span class="visually-hidden">: İş Adresi</span>', $other);
        $this->assertStringNotContainsString('address-card__actions', $this->render('<x-address-card :address="$address" :actions="false" />', ['address' => $this->address(2, 'İş', false)]));
    }

    public function test_saved_card_says_the_programme_last_digits_and_expiry(): void
    {
        $card = $this->record(['id' => 1, 'brand' => 'visa', 'program' => 'Bonus', 'last4' => '4242', 'exp_month' => 8, 'exp_year' => 2028, 'is_default' => true]);
        $html = $this->render('<x-saved-card :card="$card" />', ['card' => $card]);

        $this->assertStringContainsString('<li class="saved-card"><svg class="icon"', $html);
        $this->assertStringContainsString('<div><p class="saved-card__number">Bonus •••• 4242</p><p class="text-sm text-secondary">Son kullanma 08/28 · Varsayılan</p></div>', $html);
        $this->assertMatchesRegularExpression('/command="show-modal" commandfor="remove-card-1"[^>]*>Kaldır<span class="visually-hidden">: Bonus •••• 4242<\/span><\/button><\/li>/', $html);
    }

    public function test_pay_card_marks_the_default_and_the_card_about_to_expire(): void
    {
        $default = $this->render('<x-pay-card :card="$card" />', ['card' => $this->record([
            'id' => 1, 'brand' => 'visa', 'bank' => 'Garanti BBVA', 'program' => 'Bonus', 'last4' => '4242', 'exp_month' => 8, 'exp_year' => 2028, 'holder' => 'Elif Demir', 'is_default' => true,
        ])]);
        $expiring = $this->render('<x-pay-card :card="$card" />', ['card' => $this->record([
            'id' => 2, 'brand' => 'mastercard', 'bank' => 'İş Bankası', 'program' => 'Maximum', 'last4' => '1881', 'exp_month' => 2, 'exp_year' => 2027, 'holder' => 'Elif Demir', 'is_default' => false,
        ])]);

        $this->assertStringContainsString('<li class="pay-card"><div class="pay-card__face" role="img" aria-label="Visa, son dört hane 4242, son kullanma 08/28"><span class="pay-card__brand"><span>Garanti BBVA · Bonus</span><span>Visa</span></span>'
            .'<span class="pay-card__number">•••• •••• •••• 4242</span><span class="pay-card__meta"><span>ELİF DEMİR</span><span>08/28</span></span></div>'
            .'<p class="text-sm text-secondary">Ödemede ve aboneliğinizde seçili gelir.</p><div class="pay-card__foot"><span class="badge badge--success">', $default);
        $this->assertStringContainsString('<div class="cluster cluster--xs">', $default);
        $this->assertStringNotContainsString('make_default', $default);

        $this->assertStringContainsString('<div class="pay-card__face pay-card__face--light" role="img" aria-label="Mastercard, son dört hane 1881, son kullanma 02/27">', $expiring);
        $this->assertStringContainsString('<p class="text-sm text-secondary">Süresi 2 ay içinde doluyor. Yeni kartınızı bir sonraki ödemede kaydedin.</p>', $expiring);
        $this->assertStringContainsString('<span class="badge badge--warning">', $expiring);
        $this->assertStringContainsString('Son Kullanma 02/27</span>', $expiring);
        $this->assertStringContainsString('<form class="cluster cluster--xs" action="', $expiring);
        $this->assertMatchesRegularExpression('/name="make_default" value="2"[^>]*>Varsayılan Yap<span class="visually-hidden">: Mastercard 1881<\/span><\/button>/', $expiring);
        $this->assertMatchesRegularExpression('/commandfor="remove-card-2"[^>]*>Kaldır<span class="visually-hidden">: Mastercard 1881<\/span><\/button><\/form><\/div><\/li>/', $expiring);
    }

    public function test_account_nav_groups_the_links_and_marks_the_current_page(): void
    {
        $html = $this->render('<x-account-nav current="orders" :counts="[\'orders\' => 3, \'points\' => 1240, \'returns\' => 0]" />');

        $this->assertStringStartsWith('<nav class="account-nav" aria-label="Hesap menüsü"><div class="account-nav__group"><p class="account-nav__label" id="an-0-orders">Alışveriş</p>'
            .'<ul class="account-nav__list" role="list" aria-labelledby="an-0-orders">', trim($html));
        $this->assertSame(4, substr_count($html, 'class="account-nav__group"'));
        $this->assertStringContainsString('<a class="account-nav__link" href="'.route('orders').'" aria-current="page"><svg class="icon"', $html);
        $this->assertStringContainsString('<span class="account-nav__text">Siparişlerim</span><span class="account-nav__count">3</span></a>', $html);
        $this->assertStringContainsString('<span class="account-nav__text">Puanlarım</span><span class="account-nav__count">1.240</span></a>', $html);
        $this->assertStringContainsString('<span class="account-nav__text">İadelerim</span></a>', $html);
        $this->assertStringContainsString('<a class="account-nav__link" href="'.route('payment-methods').'"><svg', $html);
        $this->assertStringContainsString('<p class="account-nav__label" id="an-3-orders">Ayarlar</p>', $html);
        $this->assertStringContainsString('<form action="'.route('logout').'" method="post"><input type="hidden" name="_token"', $html);
        $this->assertStringContainsString('<button class="account-nav__link account-nav__link--danger" type="submit"><svg class="icon"', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));

        $inline = $this->render('<x-account-nav current="payment-methods" inline />');
        $this->assertStringContainsString('aria-label="Hesap menüsü (sayfa içi)"', $inline);
        $this->assertStringContainsString('id="an-in-0-cards"', $inline);
        $this->assertStringContainsString('href="'.route('payment-methods').'" aria-current="page"', $inline);
    }

    public function test_member_card_shows_balance_worth_and_the_next_tier(): void
    {
        $html = $this->render('<x-member-card :account="$account" />', ['account' => $this->loyaltyAccount(LoyaltyTier::Silver, 524000)]);

        $this->assertSame('<section class="member-card" aria-labelledby="pt-member"><div class="member-card__tier"><p class="member-card__label" id="pt-member">Gümüş Üye · Puan Bakiyesi</p>'
            .'<p class="member-card__value">1.240 puan</p><p class="member-card__note">Ödemede 124,00'.self::NBSP.'TL indirim · 196 puan bekliyor.</p></div>'
            .'<div class="member-card__next"><p>Altın üyeliğe 2.260,00'.self::NBSP.'TL kaldı</p><progress class="progress__bar" max="7500" value="5240" aria-label="Altın üyeliğe ilerleme">%70</progress>'
            .'<p>Son 12 ayda 5.240,00'.self::NBSP.'TL harcadınız. Seviyeniz 31 Aralık 2027’ye kadar geçerli.</p></div></section>', trim($html));
    }

    public function test_member_card_overview_has_expiring_points_and_links(): void
    {
        $html = $this->render('<x-member-card :account="$account" overview :expiring="200" expires-at="2026-12-31" :coupons="3" />', ['account' => $this->loyaltyAccount(LoyaltyTier::Silver, 524000)]);

        $this->assertStringContainsString('<p class="member-card__label" id="ov-member">Gümüş Üye</p>', $html);
        $this->assertStringContainsString('<p class="member-card__note">Ödemede 124,00'.self::NBSP.'TL · 200 puanın süresi 31 Aralık’ta doluyor.</p>', $html);
        $this->assertStringContainsString('<p>Son 12 ayda 5.240,00'.self::NBSP.'TL. Altın’da her 10'.self::NBSP.'TL’ye 2 puan, erken erişim ve öncelikli destek.</p>', $html);
        $this->assertStringContainsString('<p class="member-card__links"><a href="'.route('points').'">Puanlarım</a><a href="'.route('coupons').'">3 Kupon</a>'
            .'<a href="'.route('referral').'">Arkadaşını Davet Et: 250 Puan</a><a href="'.route('loyalty-program').'">Puan Programı</a></p></section>', $html);
    }

    public function test_member_card_for_the_top_tier_has_no_progress(): void
    {
        $html = $this->render('<x-member-card :account="$account" />', ['account' => $this->loyaltyAccount(LoyaltyTier::Gold, 812000, 300, 0)]);

        $this->assertStringContainsString('Altın Üye · Puan Bakiyesi', $html);
        $this->assertStringContainsString('<p class="member-card__note">Ödemede 30,00'.self::NBSP.'TL indirim.</p>', $html);
        $this->assertStringNotContainsString('<progress', $html);
        $this->assertStringContainsString('<div class="member-card__next"><p>Son 12 ayda 8.120,00'.self::NBSP.'TL harcadınız. Seviyeniz 31 Aralık 2027’ye kadar geçerli.</p></div>', $html);
    }

    public function test_loyalty_summary_writes_the_points_worth_and_what_is_left(): void
    {
        $html = $this->render('<x-loyalty-summary :account="$account" />', ['account' => $this->loyaltyAccount(LoyaltyTier::Silver, 524000)]);

        $this->assertStringContainsString('<section class="points card"><div class="points__balance"><h3 class="title-sm">Puan Bakiyesi</h3><p class="points__value">1.240 puan</p>'
            .'<p class="text-sm text-secondary">Ödemede 124,00'.self::NBSP.'TL indirim olarak kullanılabilir; 100 puan 10'.self::NBSP.'TL’dir.</p></div><div class="points__tier"><span class="badge badge--info">', $html);
        $this->assertStringContainsString('Gümüş Üye</span><progress class="progress__bar" max="7500" value="5240" aria-label="Altın üyeliğe ilerleme">%70</progress>'
            .'<p class="text-sm">Altın üyeliğe 2.260,00'.self::NBSP.'TL harcama kaldı.</p></div></section>', $html);
    }

    public function test_tier_ladder_reads_the_tiers_from_config_and_marks_the_customer(): void
    {
        $html = $this->render('<x-tier-ladder current="silver" />');

        $this->assertStringStartsWith('<ol class="tier-ladder" role="list"><li class="tier-ladder__step"><span class="tier-ladder__mark" aria-hidden="true"><svg class="icon icon--sm"', trim($html));
        $this->assertStringContainsString('<span class="tier-ladder__name">Üye</span><span class="tier-ladder__meta">Üye olunca</span></span><span class="tier-ladder__rate"><span class="tier-ladder__value">1</span>'
            .'<span class="tier-ladder__unit">puan / 10'.self::NBSP.'TL</span></span></li>', $html);
        $this->assertStringContainsString('<li class="tier-ladder__step" aria-current="true">', $html);
        $this->assertStringContainsString('<span class="tier-ladder__name">Gümüş <span class="badge badge--inverse">Seviyeniz</span></span>'
            .'<span class="tier-ladder__meta">Son 12 ayda 3.000,00'.self::NBSP.'TL · her siparişte ücretsiz kargo</span>', $html);
        $this->assertStringContainsString('<span class="tier-ladder__value">1,5</span>', $html);
        $this->assertStringContainsString('<span class="tier-ladder__meta">Son 12 ayda 7.500,00'.self::NBSP.'TL · yeni kokulara 48 saat erken erişim</span>', $html);
        $this->assertSame(1, substr_count($html, 'aria-current'));
        $this->assertStringNotContainsString('aria-current', $this->render('<x-tier-ladder />'));
    }

    public function test_review_reward_reads_every_number_from_config(): void
    {
        $html = $this->render('<x-review-reward heading-id="sg-rw" />');

        $this->assertStringContainsString('<section class="reward-panel" aria-labelledby="sg-rw"><div class="reward-panel__head"><p class="reward-panel__eyebrow"><svg class="icon icon--sm"', $html);
        $this->assertStringContainsString('Değerlendirme Ödülü</p><h2 class="reward-panel__title" id="sg-rw">Deneyiminizi Yazın, 50 Puana Kadar Kazanın</h2>', $html);
        $this->assertStringContainsString('<ul class="reward-panel__tokens" role="list"><li class="reward-token"><span class="reward-token__value">25 puan</span><span class="reward-token__label">Her Yazılı Değerlendirmeye</span></li>'
            .'<li class="reward-token"><span class="reward-token__value">50 puan</span><span class="reward-token__label">Fotoğraf Eklerseniz</span></li>'
            .'<li class="reward-token"><span class="reward-token__value">%10 kupon</span><span class="reward-token__label">Siparişin İlk Değerlendirmesine</span></li></ul>', $html);
        $this->assertStringContainsString('<ol class="care-list care-list--row" role="list"><li class="care-list__item"><div><p class="text-semibold">Yazarsınız.</p>', $html);
        $this->assertStringContainsString('<p class="text-sm text-secondary">Puan yayınla birlikte hesabınızda; kupon 30 gün geçerli, 500,00'.self::NBSP.'TL ve üzeri sepette.</p>', $html);
        $this->assertStringContainsString('<p class="reward-panel__note">Ayda en çok 5 değerlendirme ödüllendirilir; her sipariş için bir kupon. Ödül, yorumun olumlu olmasına bağlı değildir.</p></section>', $html);
    }

    public function test_rate_item_offers_five_stars_without_a_default(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-rate-item :product="$product" meta="100 ml · ORD-2026-000287 · 4 Aralık’ta teslim edildi" tag="div" wire:model.live="rating">
                <x-slot:end><button type="submit">Yorumu Yaz</button></x-slot:end>
            </x-rate-item>
            BLADE, ['product' => $this->product()]);

        $this->assertStringContainsString('<div class="rate-item"><span class="rate-item__media"><span class="media media--4x5" aria-hidden="true"><span class="mockup mockup--bottle mockup--sage"><i></i></span></span></span>', $html);
        $this->assertStringContainsString('<span class="rate-item__body"><span class="rate-item__title">Yeşil İncir</span><span class="rate-item__meta">100 ml · ORD-2026-000287 · 4 Aralık’ta teslim edildi</span>'
            .'<span class="rate-item__reward"><svg class="icon icon--sm"', $html);
        $this->assertStringContainsString('+25 puan · fotoğrafla 50</span></span><fieldset class="rate-item__stars"><legend class="visually-hidden">Yeşil İncir İçin Puanınız</legend><div class="star-input">', $html);
        $this->assertStringContainsString('<input class="star-input__input" type="radio" name="rating" id="rv-yesil-incir-1" value="1" wire:model.live="rating"><label class="star-input__label" for="rv-yesil-incir-1">', $html);
        $this->assertStringContainsString('<span class="visually-hidden">5 yıldız</span></label></div></fieldset><div class="rate-item__end"><button type="submit">Yorumu Yaz</button></div></div>', $html);
        $this->assertStringNotContainsString('checked', $html);
        $this->assertStringNotContainsString('wire:model.live="rating" class', $html);

        $chosen = $this->render('<x-rate-item :product="$product" meta="20 çubuk" name="sg-puan" prefix="sg-rt" :value="4" link :reward="false" />', ['product' => $this->product()]);
        $this->assertStringContainsString('<li class="rate-item">', $chosen);
        $this->assertStringContainsString('<span class="rate-item__title"><a href="/yesil-incir/">Yeşil İncir</a></span>', $chosen);
        $this->assertStringContainsString('id="sg-rt-4" value="4" checked>', $chosen);
        $this->assertSame(1, substr_count($chosen, 'checked'));
        $this->assertStringNotContainsString('rate-item__reward', $chosen);
        $this->assertStringNotContainsString('rate-item__end', $chosen);
    }

    public function test_referral_builds_the_share_links_and_the_invites(): void
    {
        $link = 'https://fevehan.com/davet/elif250/';
        $html = $this->render('<x-referral :link="$link" :invites="$invites"><div class="stat-tiles"></div></x-referral>', ['link' => $link, 'invites' => [
            ['name' => 'Zeynep K.', 'status' => ReferralStatus::Pending, 'delivered_at' => '2026-12-12', 'points_at' => '2026-12-26'],
            ['name' => 'Mert A.', 'status' => 'opened', 'opened_at' => '2026-12-10'],
            ['name' => 'Deniz Y.', 'status' => ReferralStatus::Rewarded, 'delivered_at' => '2026-11-10'],
        ]]);

        $this->assertStringContainsString('<section class="card stack stack--lg" aria-labelledby="rf-title"><div class="stack stack--xs"><h2 class="title-md" id="rf-title">Arkadaşınıza 150,00'.self::NBSP.'TL, Size 250 Puan</h2>', $html);
        $this->assertStringContainsString('<li class="referral-step"><span class="referral-step__number" aria-hidden="true">2</span><span><strong>Arkadaşınız 150,00'.self::NBSP.'TL indirim alır.</strong>'
            .'<span class="referral-step__meta">İlk siparişinde, 750,00'.self::NBSP.'TL ve üzeri sepette.</span></span></li>', $html);
        $this->assertStringContainsString('<strong>Siz 250 puan kazanırsınız.</strong><span class="referral-step__meta">Sipariş teslim edilip 14 günlük iade süresi bitince.</span>', $html);
        $this->assertStringContainsString('<div class="copy-field copy-field--long copy-field--url"><span class="copy-field__value">fevehan.com/davet/elif250/</span>', $html);
        $this->assertStringContainsString('href="https://wa.me/?text=%C4%B0lk%20sipari%C5%9Finde%20150%C2%A0TL%20indirim%3A%20https%3A%2F%2Ffevehan.com%2Fdavet%2Felif250%2F"', $html);
        $this->assertStringContainsString('href="mailto:?subject=150%C2%A0TL%20indirim&amp;body=https%3A%2F%2Ffevehan.com%2Fdavet%2Felif250%2F"', $html);
        $this->assertStringContainsString('data-share-url="https://fevehan.com/davet/elif250/"', $html);
        $this->assertStringContainsString('</section><div class="stat-tiles"></div><section class="stack stack--md" aria-labelledby="rf-invites"><h2 class="title-md" id="rf-invites">Davetleriniz</h2><ul class="invite-list" role="list">', $html);
        $this->assertStringContainsString('<li class="invite"><span class="avatar" aria-hidden="true">Z</span><span class="invite__body"><span class="invite__name">Zeynep K.</span>'
            .'<span class="invite__meta">İlk siparişi 12 Aralık’ta teslim edildi; puanınız 26 Aralık’ta hesabınızda.</span></span><span class="badge badge--info">Puan Bekliyor</span></li>', $html);
        $this->assertStringContainsString('<span class="invite__meta">Davetinizi 10 Aralık’ta açtı, henüz sipariş vermedi.</span></span><span class="badge badge--outline">Davet Açıldı</span>', $html);
        $this->assertStringContainsString('<span class="invite__meta">İlk siparişi 10 Kasım’da teslim edildi.</span></span><span class="badge badge--success">250 Puan Kazandınız</span>', $html);
    }

    public function test_order_card_on_its_way_shows_the_track_and_its_next_step(): void
    {
        $shipped = $this->render('<x-order-card :order="$order" heading="h3" />', ['order' => $this->order(OrderStatus::Shipped, ['eta' => '17–18 Aralık'])]);
        $href = route('order-detail', 'ord-2026-000318');

        $this->assertStringContainsString('<article class="order-card"><div class="order-card__header"><div><h3 class="order-card__number title-sm"><a href="'.$href.'">ORD-2026-000318</a></h3>'
            .'<p class="order-card__meta">14 Aralık 2026 · 3 ürün · 3.015,00'.self::NBSP.'TL</p></div><span class="badge badge--info">Kargoda</span></div>', $shipped);
        $this->assertStringContainsString('<div class="order-card__progress"><div class="order-track" role="img" aria-label="Dört adımdan 2 adım tamamlandı">', $shipped);
        $this->assertStringContainsString('</div><p class="order-card__status">Tahmini teslim 17–18 Aralık</p></div>', $shipped);
        $this->assertStringContainsString('<ul class="thumb-row" role="list"><li><span class="media media--1x1" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span></li>', $shipped);
        $this->assertStringContainsString('<div class="order-card__footer"><a class="text-link text-sm" href="'.$href.'">Sipariş Detayı</a><a class="button button--sm" href="'.$href.'"><svg class="icon"', $shipped);
        $this->assertStringContainsString('Kargoyu Takip Et</a></div></article>', $shipped);

        $processing = $this->render('<x-order-card :order="$order" />', ['order' => $this->order(OrderStatus::Processing)]);
        $this->assertStringContainsString('<h2 class="order-card__number title-sm">', $processing);
        $this->assertStringContainsString('<a class="button button--sm" href="'.route('order-cancel', 'ord-2026-000318').'">Siparişi İptal Et</a>', $processing);
        $this->assertStringNotContainsString('order-card__status', $processing);

        $awaiting = $this->render('<x-order-card :order="$order" />', ['order' => $this->order(OrderStatus::PendingPayment, [
            'payment_method' => 'bank_transfer', 'transfer_due_at' => CarbonImmutable::parse('2026-12-17 23:59'),
        ])]);
        $this->assertStringContainsString('<span class="badge badge--warning">Ödeme Bekleniyor</span>', $awaiting);
        $this->assertStringContainsString('<p class="order-card__status">Ödeme bekleniyor</p>', $awaiting);
        $this->assertStringContainsString('<p class="order-card__note"><svg class="icon icon--sm"', $awaiting);
        $this->assertStringContainsString('<span>Son ödeme bugün 23:59.</span></p>', $awaiting);
        $this->assertStringContainsString('<a class="button button--primary button--sm" href="'.route('order-pay', 'ord-2026-000318').'">Ödemeyi Tamamla</a>', $awaiting);
    }

    public function test_order_card_after_delivery_says_whether_a_return_is_open(): void
    {
        $open = $this->render('<x-order-card :order="$order" />', ['order' => $this->order(OrderStatus::Delivered, ['delivered_at' => CarbonImmutable::parse('2026-12-04 15:00')])]);

        $this->assertStringContainsString('<span class="badge badge--success">Teslim Edildi</span>', $open);
        $this->assertStringNotContainsString('order-card__progress', $open);
        $this->assertStringContainsString('<span>İade için son gün 18 Aralık.</span></p>', $open);
        $this->assertStringContainsString('href="'.route('return-request', 'ord-2026-000318').'"><svg class="icon"', $open);
        $this->assertStringContainsString('İade Başlat</a></div></article>', $open);

        $closed = $this->render('<x-order-card :order="$order" />', ['order' => $this->order(OrderStatus::Delivered, [
            'number' => 'ORD-2026-000203', 'delivered_at' => CarbonImmutable::parse('2026-11-08 12:00'),
        ])]);
        $contact = e(route('contact', ['topic' => 'order', 'order_number' => 'ord-2026-000203']));

        $this->assertStringContainsString('<span>İade süresi 22 Kasım’da doldu (teslimden sonra 14 gün). Üründe bir sorun varsa <a href="'.$contact.'">bize yazın</a>.</span></p>', $closed);
        $this->assertStringContainsString('<form action="'.route('order-reorder', 'ord-2026-000203').'" method="post"><input type="hidden" name="_token"', $closed);
        $this->assertMatchesRegularExpression('/<button class="button button--sm" type="submit"[^>]*><svg class="icon"[^>]*><use href="[^"]*#refresh"><\/use><\/svg>Tekrar Satın Al<\/button><\/form><\/div><\/article>/', $closed);
    }

    public function test_account_components_follow_the_page_language(): void
    {
        app()->setLocale('en');

        $html = $this->render('<x-order-track :stage="1" />');

        $this->assertStringContainsString('aria-label="', $html);
        $this->assertStringContainsString('href="'.route('orders').'"', $this->render('<x-account-nav current="orders" />'));
        $this->assertStringStartsWith('/en/', parse_url(route('orders'), PHP_URL_PATH));
    }
}
