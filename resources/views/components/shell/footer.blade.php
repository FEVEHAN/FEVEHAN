@props(['newsletter' => true])
@php
    /*
     * Site footer (shell.py › _footer, _app_badges): the shopping
     * guarantees, the newsletter form (off on the newsletter page, which is
     * the form), the brand with its contact and social links and the app
     * badges, four link groups (accordions on phones: enhance.js closes them
     * under 768 px, without JavaScript they stay open), the language and
     * currency, the payment marks, the company's legal line and the ETBİS
     * mark.
     */
    $company = config('shop.company');
    $locale = app()->getLocale() === 'tr' ? 'tr' : 'en';   // the store badges exist in Turkish and English
    $giftCard = $storefront->giftCard();
    $cutoff = time_text((string) config('shop.cutoff_hour', '14:00'));

    $trust = [
        ['truck', __(':amount Üzeri Ücretsiz Kargo', ['amount' => money((int) config('shop.free_shipping'), false)]), __(':time:suffix kadar verilen sipariş aynı gün kargoda.', ['time' => $cutoff, 'suffix' => tr_suffix($cutoff, 'dative')])],
        ['return', trans_choice('{1} :days Gün İçinde Kolay İade|[0,*] :days Gün İçinde Kolay İade', (int) (config('shop.return_days')), ['days' => config('shop.return_days')]), __('Gerekçe gerekmez; iade kargosu bizden.')],
        ['lock', __('Güvenli Ödeme'), __('3D Secure; kart bilgileriniz bizde saklanmaz.')],
        ['message', __('Gerçek Kişilerle Destek'), __('Hafta içi :hours, ortalama yanıt 4 saat.', ['hours' => $storefront->hours()])],
    ];

    $shop = [];

    foreach ($storefront->categories() as $category) {
        $shop[] = [$category->name, route('collection', $category)];
    }

    /* A legal text that is unpublished has no page, so no link. */
    $legal = fn (array $links): array => collect($links)->only(\App\Models\Page::openLegalKeys())->map(fn (string $text, string $name): array => [$text, route($name)])->values()->all();
    $groups = [
        'shop' => [__('Mağaza'), [
            ...$shop,
            [__('Yeni Gelenler'), $storefront->listingUrl('newest')],
            [__('Hediye Rehberi'), route('gift-guide')],
            [__('Kampanyalar'), route('campaigns')],
            [__('İndirimler'), route('outlet')],
            ...($giftCard ? [[__('Hediye Kartı'), $giftCard->url]] : []),
        ]],
        'help' => [__('Yardım'), [
            [__('Yardım Merkezi'), route('help')],
            [__('Sipariş Takibi'), route('order-tracking')],
            [__('Kargo ve İade'), route('shipping-returns')],
            [__('Sıkça Sorulanlar'), route('faq')],
            [__('Hediye Kartı Bakiyesi'), route('gift-card-balance')],
            [__('İletişim'), route('contact')],
        ]],
        'corp' => [__('Kurumsal'), [
            [__('Hakkımızda'), route('about')],
            [__('Malzemelerimiz'), route('ingredients')],
            [__('Sürdürülebilirlik'), route('sustainability')],
            [__('Rehber'), route('journal')],
            [__('Kurumsal Hediye'), route('corporate-gifts')],
            [__('Basın'), route('press')],
            [__('Kariyer'), route('careers')],
            [__('Site Haritası'), route('sitemap')],
        ]],
        'legal' => [__('Yasal'), [
            [__('Sözleşmelerimiz'), route('agreements')],
            [__('Politikalarımız'), route('policies')],
            ...$legal([
            'legal' => __('Mesafeli Satış Sözleşmesi'),
            'pre-information' => __('Ön Bilgilendirme Formu'),
            'membership-agreement' => __('Üyelik Sözleşmesi'),
            'terms' => __('Kullanım Koşulları'),
            'privacy-policy' => __('Gizlilik Politikası'),
            'privacy' => __('KVKK Aydınlatma Metni'),
            'kvkk-request' => __('KVKK Başvuru Formu'),
            'cookie-policy' => __('Çerez Politikası'),
            'information-society' => __('Bilgi Toplumu Hizmetleri'),
            'product-safety' => __('Ürün Güvenliği'),
            'accessibility-statement' => __('Erişilebilirlik Beyanı'),
            ]),
        ]],
    ];

    /* Official store badges (Apple and Google artwork, unchanged, in the page's language). */
    $badges = array_filter([
        'ios' => [config('shop.apps.ios'), '/assets/badges/app-store-'.$locale.'.svg', __('App Store’dan indirin'), $locale === 'tr' ? 151 : 120],
        'android' => [config('shop.apps.android'), '/assets/badges/google-play-'.$locale.'.svg', __('Google Play’den indirin'), 135],
    ], fn (array $badge): bool => filled($badge[0]));
@endphp
<footer class="site-footer">
  <div class="site-footer__trust">
    <div class="container">
      <ul class="trust-list" role="list" aria-label="{{ __('Alışveriş güvenceleri') }}">
@foreach ($trust as [$icon, $title, $meta])
        <li class="trust-item"><x-icon :name="$icon" /><span class="trust-item__text"><span class="trust-item__title">{{ $title }}</span><span class="trust-item__meta">{{ $meta }}</span></span></li>
@endforeach
      </ul>
    </div>
  </div>
  <div class="container">
@if ($newsletter)
    <section class="site-footer__newsletter" aria-labelledby="ft-news">
      <div class="site-footer__newsletter-text">
        <h2 class="title-sm" id="ft-news">{{ __('Bültene Katılın') }}</h2>
        <p class="text-secondary">{{ __('Yeni kokular, sınırlı seriler ve size özel kampanyalar. Ayda en fazla iki e-posta, istediğiniz an ayrılın.') }}</p>
      </div>
      <form class="newsletter" action="{{ route('newsletter.store') }}" method="post" data-submit-once>
        @csrf<input type="hidden" name="form" value="footer">
        @php($footerErrors = isset($errors) ? $errors->getBag('footer') : null)
        <div class="newsletter__form"><label class="visually-hidden" for="nl-email">{{ __('E-posta Adresiniz') }}</label><input class="input" id="nl-email" name="email" type="email" autocomplete="email" placeholder="{{ __('E-posta Adresiniz') }}" required @if ($footerErrors?->has('email')) value="{{ old('email') }}" aria-invalid="true" aria-describedby="nl-error" @endif><button class="button button--primary" type="submit">{{ __('Abone Ol') }}</button></div>
        <label class="choice choice--compact text-xs"><input class="choice__input" type="checkbox" name="marketing_consent" value="1" required><span class="choice__text">{{ __('Ticari elektronik ileti almak istiyorum.') }}</span></label>
        @if ($footerErrors?->any())<span class="field__message field__message--error" id="nl-error" role="alert"><x-icon name="alert" />{{ $footerErrors->first() }}</span>@endif
        <p class="text-xs text-secondary">{{ tagged(__('<0>İleti izni metni</0> · Kişisel verileriniz <1>aydınlatma metni</1> kapsamında işlenir.'), ['<a href="'.e(route('marketing-consent')).'">', '<a href="'.e(route('privacy')).'">']) }}</p>
      </form>
    </section>
@endif
    <div class="site-footer__main">
      <div class="site-footer__brand">
        <a class="brand" href="{{ route('home') }}"><x-brand-mark /></a>
        <p class="site-footer__about">{{ __('Oda kokusu, mum ve tütsü. İstanbul’daki atölyemizde küçük partilerle, elde dökülür ve paketlenir.') }}</p>
        <ul class="site-footer__contact" role="list">
          <li><x-icon name="phone" size="sm" /><span><a href="{{ $storefront->phoneHref() }}">{{ $storefront->phone() }}</a><span class="site-footer__hint">{{ __('Hafta içi :hours', ['hours' => $storefront->hours()]) }}</span></span></li>
          <li><x-icon name="mail" size="sm" /><a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></li>
          <li><x-icon name="map-pin" size="sm" /><span>{{ $company['address'] }}</span></li>
        </ul>
        <ul class="site-footer__social" role="list" aria-label="{{ __('Sosyal medya') }}">
@foreach (config('shop.social') as $network => $href)
          <li><a class="site-footer__social-link" href="{{ $href }}" rel="noopener" translate="no">{{ $network }}</a></li>
@endforeach
        </ul>
@if ($badges)
        <section class="app-download" aria-labelledby="ft-app">
          <h2 class="site-footer__title" id="ft-app">{{ __('Mobil Uygulama') }}</h2>
          <p class="text-secondary">{{ __('Siparişinizi takip edin, yeni kokulardan ilk siz haberdar olun.') }}</p>
          <ul class="app-badges" role="list">
@foreach ($badges as [$href, $src, $alt, $width])
            <li><a class="app-badge" href="{{ $href }}" rel="noopener"><img src="{{ $src }}" alt="{{ $alt }}" width="{{ $width }}" height="40" loading="lazy" decoding="async"></a></li>
@endforeach
          </ul>
        </section>
@endif
      </div>
      <div class="site-footer__columns">
@foreach ($groups as $key => [$title, $links])
        <details class="site-footer__group" open data-footer-group>
          <summary class="site-footer__summary">
            <h2 class="site-footer__title" id="ft-{{ $key }}">{{ $title }}</h2>
          </summary>
          <ul class="site-footer__list" role="list" aria-labelledby="ft-{{ $key }}">
@foreach ($links as [$label, $href])
            <li><a href="{{ $href }}">{{ $label }}</a></li>
@endforeach
@if ($key === 'help')
            <li data-install><button class="site-footer__button" type="button" data-install>{{ __('Uygulamayı Yükle') }}</button></li>
@elseif ($key === 'legal')
            <li><button class="site-footer__button" type="button" command="show-modal" commandfor="cookie-settings" aria-haspopup="dialog">{{ __('Çerez Ayarları') }}</button></li>
@endif
          </ul>
        </details>
@endforeach
      </div>
    </div>
    <div class="site-footer__bottom">
      <div class="site-footer__meta">
        @if ($storefront->hasLocaleChoice())<x-locale-button class="locale-button--compact" />@endif
        <div class="site-footer__payments">
          <span class="site-footer__secure"><x-icon name="lock" size="sm" />{{ __('Güvenli Ödeme') }}</span>
          <x-card-brands :label="__('Ödeme yöntemleri')" transfer />
        </div>
      </div>
      <div class="site-footer__company">
        <p class="site-footer__legal">{{ __('© :year :legal · MERSİS :mersis · :tax · KEP :kep', ['year' => now()->year, 'legal' => $company['legal'], 'mersis' => $company['mersis'], 'tax' => \App\Domain\Settings\ShopSettings::companyText('tax'), 'kep' => $company['kep']]) }}</p>
        <div class="etbis" role="img" aria-label="{{ __('ETBİS kayıt karekodu yeri') }}">ETBİS<br>QR</div>
      </div>
    </div>
  </div>
</footer>
