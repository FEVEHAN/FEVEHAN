<?php

namespace Tests\Feature\Components;

class FeedbackTest extends ComponentTestCase
{
    public function test_an_alert_with_its_kind_icon_and_role(): void
    {
        $this->assertRendersAs(
            '<div class="alert alert--danger" role="alert"><svg class="icon alert__icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg><div class="alert__body"><strong class="alert__title">Ödeme Alınamadı</strong><span>Kartınızdan para çekilmedi.</span></div></div>',
            '<x-alert kind="danger" title="Ödeme Alınamadı" role="alert">Kartınızdan para çekilmedi.</x-alert>',
        );

        $this->assertRendersAs(
            '<div class="alert alert--success"><svg class="icon alert__icon" aria-hidden="true"><use href="/assets/icons.svg#success"/></svg><div class="alert__body"><span>Adresiniz kaydedildi.</span></div></div>',
            '<x-alert kind="success">Adresiniz kaydedildi.</x-alert>',
        );
    }

    public function test_an_alert_with_actions(): void
    {
        $this->assertRendersAs(
            '<div class="alert alert--warning"><svg class="icon alert__icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg><div class="alert__body"><div class="alert__main"><strong class="alert__title">Engellenen Bir Giriş Denemesi</strong><span>14 Aralık’ta Amsterdam’dan yanlış şifreyle giriş denendi ve engellendi. Siz değilseniz şifrenizi değiştirin.</span></div>'
            .'<div class="alert__actions"><a class="button button--sm" href="/profil#pf-pw">Şifreyi Değiştir</a></div></div></div>',
            '<x-alert kind="warning" title="Engellenen Bir Giriş Denemesi">14 Aralık’ta Amsterdam’dan yanlış şifreyle giriş denendi ve engellendi. Siz değilseniz şifrenizi değiştirin.<x-slot:actions><x-button size="sm" href="/profil#pf-pw">Şifreyi Değiştir</x-button></x-slot:actions></x-alert>',
        );
    }

    public function test_an_alert_that_can_be_closed(): void
    {
        $this->assertRendersAs(
            '<div class="alert alert--neutral"><svg class="icon alert__icon" aria-hidden="true"><use href="/assets/icons.svg#info"/></svg><div class="alert__body"><span>Kapıda ödeme kişiye özel ürünlerde kullanılamaz.</span></div><button class="icon-button alert__close icon-button--sm" type="button" aria-label="Kapat"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button></div>',
            '<x-alert kind="neutral" close>Kapıda ödeme kişiye özel ürünlerde kullanılamaz.</x-alert>',
        );
    }

    public function test_a_banner(): void
    {
        $this->assertRendersAs(
            '<div class="banner banner--warning"><div class="banner__inner"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#clock"/></svg><p class="banner__text">Kargo firmalarındaki yoğunluk nedeniyle teslimatlar 1 gün gecikebilir.</p></div></div>',
            '<x-banner variant="warning" icon="clock">Kargo firmalarındaki yoğunluk nedeniyle teslimatlar 1 gün gecikebilir.</x-banner>',
        );
    }

    public function test_a_toast_never_closes_by_itself(): void
    {
        $this->assertRendersAs(
            '<div class="toast" id="update-toast" popover="manual" role="status"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#refresh"/></svg><span class="toast__text">Yeni sürüm hazır.</span><button class="button button--inverse button--sm" type="button" data-sw-update>Yenile</button>'
            .'<button class="icon-button" type="button" aria-label="Kapat" command="hide-popover" commandfor="update-toast"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button></div>',
            '<x-toast id="update-toast" icon="refresh">Yeni sürüm hazır.<x-slot:action><x-button variant="inverse" size="sm" data-sw-update>Yenile</x-button></x-slot:action></x-toast>',
        );

        $this->assertStringStartsWith(
            '<div class="toast" id="saved" popover="manual" role="status" x-on:saved.window="$el.showPopover()"><svg class="icon" aria-hidden="true"><use href="'.asset('assets/icons.svg').'#success"></use></svg><span class="toast__text">Kaydedildi.</span><button',
            $this->render('<x-toast id="saved" x-on:saved.window="$el.showPopover()">Kaydedildi.</x-toast>'),
        );
    }

    public function test_badges_and_statuses(): void
    {
        $this->assertRendersAs('<span class="badge badge--accent">Yeni</span>', '<x-badge variant="accent">Yeni</x-badge>');
        $this->assertRendersAs('<span class="badge">Taslak</span>', '<x-badge>Taslak</x-badge>');
        $this->assertRendersAs(
            '<span class="badge badge--info"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#award"/></svg>Gümüş Üye</span>',
            '<x-badge variant="info" icon="award">Gümüş Üye</x-badge>',
        );
        $this->assertRendersAs('<span class="status status--danger">Kesinti</span>', '<x-status tone="danger">Kesinti</x-status>');
        $this->assertRendersAs('<span class="status status--success" data-stock>Stokta</span>', '<x-status tone="success" data-stock>Stokta</x-status>');
    }

    public function test_chips_as_links(): void
    {
        $this->assertRendersAs('<a class="chip" href="/blog/bakim" aria-current="page">Bakım</a>', '<x-chip href="/blog/bakim" current>Bakım</x-chip>');
        $this->assertRendersAs('<a class="chip" role="link" aria-disabled="true">Odunsu</a>', '<x-chip href="/odunsu" disabled>Odunsu</x-chip>');
        $this->assertRendersAs(
            '<a class="chip chip--removable" href="/mum" aria-label="0–100 TL filtresini kaldır">0–100 TL<svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></a>',
            '<x-chip href="/mum" removable label="0–100 TL filtresini kaldır">0–100 TL</x-chip>',
        );
    }

    public function test_chips_as_buttons(): void
    {
        $this->assertRendersAs(
            '<button class="chip chip--action" type="button" command="show-modal" commandfor="gift-note-ideas" aria-haspopup="dialog"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#sparkle"/></svg>Tüm Mesajlar</button>',
            '<x-chip action icon="sparkle" command="show-modal" commandfor="gift-note-ideas" aria-haspopup="dialog">Tüm Mesajlar</x-chip>',
        );

        $this->assertRendersAs(
            '<button class="chip" type="submit" aria-pressed="false" name="family" value="woody">Odunsu</button>',
            '<x-chip type="submit" :pressed="false" name="family" value="woody">Odunsu</x-chip>',
        );

        $this->assertRendersAs('<button class="chip" type="button" disabled>Tükendi</button>', '<x-chip disabled>Tükendi</x-chip>');
    }

    public function test_a_progress_bar_writes_its_share(): void
    {
        $this->assertRendersAs(
            '<div class="progress"><span class="progress__label">Ücretsiz kargo için 260,00 TL daha ekleyin.</span><progress class="progress__bar" max="1500" value="1240" aria-label="Ücretsiz kargo ilerlemesi">%83</progress></div>',
            '<x-progress :value="1240" :max="1500" label="Ücretsiz kargo ilerlemesi" text="Ücretsiz kargo için 260,00 TL daha ekleyin." />',
        );

        $this->assertRendersAs(
            '<div class="progress progress--complete"><progress class="progress__bar" max="1500" value="1600" aria-label="Ücretsiz kargo ilerlemesi">%100</progress></div>',
            '<x-progress :value="1600" :max="1500" label="Ücretsiz kargo ilerlemesi" complete />',
        );
    }

    public function test_spinners_and_skeletons(): void
    {
        $this->assertRendersAs('<span class="spinner" role="status" aria-label="Yükleniyor"></span>', '<x-spinner />');
        $this->assertRendersAs('<span class="spinner spinner--sm" aria-hidden="true"></span>', '<x-spinner size="sm" :label="false" />');
        $this->assertRendersAs('<span class="spinner" role="status" aria-label="Ödeme onaylanıyor"></span>', '<x-spinner label="Ödeme onaylanıyor" />');

        $this->assertRendersAs('<div class="skeleton skeleton--media"></div>', '<x-skeleton type="media" />');
        $this->assertRendersAs('<div class="skeleton skeleton--title skeleton--w-60"></div>', '<x-skeleton type="title" width="60" />');
        $this->assertRendersAs('<div class="skeleton skeleton--line"></div>', '<x-skeleton />');
    }

    public function test_an_empty_state_with_its_next_steps(): void
    {
        $this->assertRendersAs(
            '<div class="empty-state"><div class="empty-state__icon"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#filter"/></svg></div><h2 class="title-md">Filtreyi Biraz Gevşetelim</h2>'
            .'<p class="empty-state__text">Seçtiğiniz fiyat aralığında oda kokusu yok.</p>'
            .'<div class="empty-state__actions cluster cluster--fill"><a class="button button--primary" href="/oda-kokusu">14 Ürünün Tümünü Gör</a><a class="button" href="/koku-bulucu"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#compass"/></svg>Koku Bulucuyu Dene</a></div></div>',
            '<x-empty-state icon="filter" title="Filtreyi Biraz Gevşetelim">Seçtiğiniz fiyat aralığında oda kokusu yok.<x-slot:actions><x-button variant="primary" href="/oda-kokusu">14 Ürünün Tümünü Gör</x-button><x-button href="/koku-bulucu" icon-start="compass">Koku Bulucuyu Dene</x-button></x-slot:actions></x-empty-state>',
        );
    }

    public function test_an_empty_state_on_a_system_page(): void
    {
        $this->assertRendersAs(
            '<div class="empty-state empty-state--compact"><div class="empty-state__icon empty-state__icon--danger"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg></div><h1 class="title-lg" id="error-title">Bir Sorun Oluştu</h1>'
            .'<p class="empty-state__text">Sayfayı yenileyin.</p><p class="empty-state__meta" role="status">Hata kodu: 500</p><div class="empty-state__body">Kutular</div><div class="empty-state__more">Başka yollar</div></div>',
            '<x-empty-state icon="alert" tone="danger" heading="h1" title-id="error-title" title="Bir Sorun Oluştu" compact>Sayfayı yenileyin.<x-slot:meta role="status">Hata kodu: 500</x-slot:meta><x-slot:body>Kutular</x-slot:body><x-slot:after><div class="empty-state__more">Başka yollar</div></x-slot:after></x-empty-state>',
        );
    }

    public function test_a_dialog_with_a_form_body_and_footer(): void
    {
        $this->assertRendersAs(
            '<dialog class="dialog" id="stock-alert" aria-labelledby="stock-alert-title" closedby="any" data-stock-alert-dialog><div class="overlay__header"><h2 class="overlay__title" id="stock-alert-title">Gelince Haber Verelim</h2>'
            .'<button class="icon-button" type="button" aria-label="Kapat" command="close" commandfor="stock-alert"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button></div>'
            .'<form class="overlay__body stack stack--md" id="stock-alert-form" action="/stok-bildirimi" method="post" data-submit-once><p>Stoka girdiğinde haber verelim.</p></form>'
            .'<div class="overlay__footer"><button class="button button--primary button--block" type="submit" form="stock-alert-form"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#bell"/></svg>Haber Ver</button></div></dialog>',
            '<x-dialog id="stock-alert" title="Gelince Haber Verelim" data-stock-alert-dialog><x-slot:body class="stack stack--md" id="stock-alert-form" action="/stok-bildirimi" method="post" data-submit-once><p>Stoka girdiğinde haber verelim.</p></x-slot:body><x-slot:footer><x-button variant="primary" type="submit" form="stock-alert-form" icon-start="bell" block>Haber Ver</x-button></x-slot:footer></x-dialog>',
        );
    }

    public function test_dialog_variants(): void
    {
        $html = $this->render('<x-dialog id="quick-view" title="Amber ve Sedir" heading="p" title-id="qv-name" product split wire:ignore.self>Gövde<x-slot:bar>Şerit</x-slot:bar><x-slot:footer action="/sepet" method="post">Düğmeler</x-slot:footer></x-dialog>');

        $this->assertStringStartsWith('<dialog class="dialog dialog--product" id="quick-view" aria-labelledby="qv-name" closedby="any" wire:ignore.self><div class="overlay__header"><p class="overlay__title" id="qv-name">Amber ve Sedir</p>', $html);
        $this->assertStringEndsWith('</div><div class="overlay__bar">Şerit</div><div class="overlay__body">Gövde</div><form class="overlay__footer overlay__footer--split" action="/sepet" method="post">Düğmeler</form></dialog>', $html);

        $this->assertStringStartsWith('<dialog class="dialog dialog--wide" id="contract"', $this->render('<x-dialog id="contract" title="Sözleşme" wide>Metin</x-dialog>'));
    }

    public function test_a_lazy_drawer_draws_its_body_on_first_open(): void
    {
        $this->assertRendersAs(
            '<dialog class="drawer" id="cart-drawer" aria-labelledby="cart-drawer-title" closedby="any"><div class="overlay__header"><h2 class="overlay__title" id="cart-drawer-title">Sepetiniz</h2>'
            .'<button class="icon-button" type="button" aria-label="Kapat" command="close" commandfor="cart-drawer"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button></div>'
            .'<div class="overlay__body stack stack--lg" data-lazy="open"><noscript><p>Sepet</p></noscript></div></dialog>',
            '<x-drawer id="cart-drawer" title="Sepetiniz" lazy><x-slot:body class="stack stack--lg"><p>Sepet</p></x-slot:body></x-drawer>',
        );
    }

    public function test_a_drawer_from_the_start_with_split_buttons(): void
    {
        $html = $this->render('<x-drawer id="filters" title="Filtreler" side="start" split>Süzgeçler<x-slot:footer><x-button>Temizle</x-button><x-button variant="primary">Göster</x-button></x-slot:footer></x-drawer>');

        $this->assertStringStartsWith('<dialog class="drawer drawer--start" id="filters" aria-labelledby="filters-title" closedby="any">', $html);
        $this->assertStringEndsWith('<div class="overlay__body">Süzgeçler</div><div class="overlay__footer overlay__footer--split"><button class="button" type="button">Temizle</button><button class="button button--primary" type="button">Göster</button></div></dialog>', $html);
    }

    public function test_a_sheet(): void
    {
        $this->assertRendersAs(
            '<dialog class="sheet" id="sg-sheet" aria-labelledby="sg-sheet-title" closedby="any"><div class="overlay__header"><h2 class="overlay__title" id="sg-sheet-title">Paylaş</h2>'
            .'<button class="icon-button" type="button" aria-label="Kapat" command="close" commandfor="sg-sheet"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button></div>'
            .'<div class="overlay__body"><p>Telefonda alttan açılır, tablet ve masaüstünde ortada diyalog olur.</p></div></dialog>',
            '<x-sheet id="sg-sheet" title="Paylaş"><p>Telefonda alttan açılır, tablet ve masaüstünde ortada diyalog olur.</p></x-sheet>',
        );
    }

    public function test_a_dropdown_with_a_text_or_an_icon_trigger(): void
    {
        $this->assertRendersAs(
            '<details class="dropdown" data-dismissible><summary class="button dropdown__trigger">Sırala: Önerilen<svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#chevron-down"/></svg></summary>'
            .'<div class="dropdown__menu"><a class="menu-item" href="/mum">Çok Satanlar</a><hr class="menu-separator"><button class="menu-item menu-item--danger" type="button">Filtreleri Temizle</button></div></details>',
            '<x-dropdown label="Sırala: Önerilen"><a class="menu-item" href="/mum">Çok Satanlar</a><hr class="menu-separator"><button class="menu-item menu-item--danger" type="button">Filtreleri Temizle</button></x-dropdown>',
        );

        $this->assertRendersAs(
            '<details class="dropdown dropdown--end" data-dismissible><summary class="icon-button dropdown__trigger" aria-label="Diğer işlemler"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#ellipsis"/></svg></summary>'
            .'<div class="dropdown__menu"><a class="menu-item" href="/siparis/1">Sipariş Ayrıntısı</a></div></details>',
            '<x-dropdown label="Diğer işlemler" icon="ellipsis" align="end"><a class="menu-item" href="/siparis/1">Sipariş Ayrıntısı</a></x-dropdown>',
        );
    }

    public function test_a_toggletip_on_its_own(): void
    {
        $this->assertRendersAs(
            '<details class="toggletip" data-dismissible data-toggletip><summary class="toggletip__trigger"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#help"/></svg><span class="visually-hidden" id="points-tip-name">Puan nasıl hesaplanır?</span></summary>'
            .'<div class="toggletip__content" role="note" id="points-tip">Her 100 TL için 10 puan.</div></details>',
            '<x-toggletip id="points-tip" label="Puan nasıl hesaplanır?">Her 100 TL için 10 puan.</x-toggletip>',
        );
    }

    public function test_cards(): void
    {
        $this->assertRendersAs(
            '<li class="card card--link stack stack--sm"><h3 class="title-sm"><a class="card__link" href="/blog/rehber">Rehber</a></h3><p class="text-sm text-secondary">Doğru ürünü seçmek.</p></li>',
            '<x-card as="li" href="/blog/rehber" title="Rehber" class="stack stack--sm"><p class="text-sm text-secondary">Doğru ürünü seçmek.</p></x-card>',
        );

        $this->assertRendersAs('<section class="card card--subtle" aria-labelledby="x"><h2 class="title-sm">Özet</h2>İçerik</section>', '<x-card as="section" subtle title="Özet" heading="h2" aria-labelledby="x">İçerik</x-card>');
        $this->assertRendersAs('<div class="card">İçerik</div>', '<x-card>İçerik</x-card>');
    }

    public function test_dividers_and_hidden_text(): void
    {
        $this->assertRendersAs('<p class="divider divider--text"><span>ya da hızlı öde</span></p>', '<x-divider text="ya da hızlı öde" />');
        $this->assertRendersAs('<hr class="divider">', '<x-divider />');
        $this->assertRendersAs('<span class="visually-hidden">: Amber ve Sedir</span>', '<x-visually-hidden>: Amber ve Sedir</x-visually-hidden>');
        $this->assertRendersAs('<h2 class="visually-hidden" id="f">Filtreler</h2>', '<x-visually-hidden as="h2" id="f">Filtreler</x-visually-hidden>');
    }
}
