@php
    /*
     * The password-protected store before launch (pages_system.py ›
     * coming_soon; decisions 0085, 0135): the one page every visitor sees,
     * so it sells the launch. The promise in the hero, the sign-up right
     * below it (one field, one consent, one button; the newsletter double
     * opt-in), what the list gets, what is coming (the categories), every
     * way to reach a person now, and last the password for invited guests
     * (posted to this address). The page stands in for every address while
     * the store is locked: its response is Cache-Control: no-store.
     *
     * launch: the launch month as written (“Ocak 2027”), from the setting
     * `launch` ({"label": …}); waitlist: the subscribers so far.
     */
    try {
        $launch = (array) \App\Models\Setting::get('launch', []);
        $waitlist = \App\Models\NewsletterSubscriber::query()->active()->count();
    } catch (\Throwable) {
        $launch = [];
        $waitlist = 0;
    }

    $label = $launch['label'] ?? null;
    $label = is_array($label) ? ($label[app()->getLocale()] ?? $label['tr'] ?? null) : $label;
    $categories = $storefront->categories();
    $company = config('shop.company');
@endphp
<x-layouts.system :title="__('Çok Yakında')">
<x-shell.night-hero id="cs-hero" :eyebrow="$label ? __('Açılış · :date', ['date' => $label]) : __ctx('launch', 'Açılış')" :title="__('Evin Kokusu Yolda')" :lead="__('Soya mumları, oda kokuları ve tütsüler; küçük partilerle, elde dökülür. Açılışı ilk siz duyun, ilk siparişinizde %15 indirim kazanın.')" :alt="__('Karanlıkta yanan bir soya mumu')">
  <x-slot:actions><x-button href="#cs-signup">{{ __('Açılış Listesine Katıl') }}</x-button></x-slot:actions>
</x-shell.night-hero>
<section class="section" aria-labelledby="cs-signup">
  <div class="container container--form stack stack--md">
    <h2 class="title-md" id="cs-signup">{{ __('Açılış Listesine Katılın') }}</h2>
    <form class="newsletter" action="{{ route('newsletter.store') }}" method="post" data-submit-once>
      @csrf
      <div class="newsletter__form"><label class="visually-hidden" for="cs-email">{{ __('E-posta Adresiniz') }}</label><input class="input" id="cs-email" name="email" type="email" autocomplete="email" placeholder="{{ __('E-posta Adresiniz') }}" required><x-button variant="primary" type="submit">{{ __('Haber Ver') }}</x-button></div>
      <x-choice :label="__('Açılış ve kampanya e-postaları almak istiyorum.')" name="marketing_consent" :tip="__('Ayda en fazla iki e-posta. İstediğiniz zaman tek adımda ayrılabilirsiniz.')" compact required />
      <p class="text-xs text-secondary">{{ tagged(trans_choice('Açılış listesinde :count kişi var. Kişisel verileriniz <0>aydınlatma metni</0> kapsamında işlenir.', $waitlist, ['count' => number_text($waitlist)]), ['<a href="'.e(route('privacy')).'">']) }}</p>
    </form>
  </div>
</section>
<section class="section" aria-labelledby="cs-perks">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="cs-perks">{{ __('Listeye Özel') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <x-value-list :items="[
        ['percent', __('%15 Açılış İndirimi'), __('Kod açılış günü e-postanıza gelir; ilk siparişinizde geçerli.')],
        ['sparkle', __('Bir Gün Önce Alışveriş'), __('Mağaza herkese açılmadan bir gün önce size açılır.')],
        ['gift', __('Ücretsiz Hediye Paketi'), __('Not kartıyla birlikte; pakete fiyat konmaz.')],
    ]" />
  </div>
</section>
@if ($categories->isNotEmpty())
<section class="section" aria-labelledby="cs-coming">
  <div class="container">
    <div class="section__header">
      <div class="stack stack--xs">
        <h2 class="title-md" id="cs-coming">{{ __('Neler Geliyor?') }}</h2>
      </div>
      <div class="cluster"></div>
    </div>
    <ul class="grid grid--3" role="list">
@foreach ($categories as $category)
      <li><article class="editorial-card"><x-media :shape="$category->shape" :tone="$category->tone" ratio="3x2" :lit="$category->shape === 'jar'" /><span class="editorial-card__meta">{{ trans_choice('{1} :count ürün|[0,*] :count ürün', $storefront->productCount($category), ['count' => number_text($storefront->productCount($category))]) }}</span><h3 class="editorial-card__title">{{ $category->name }}</h3>@if (filled($category->lead))<p class="editorial-card__excerpt">{{ $category->lead }}</p>@endif</article></li>
@endforeach
    </ul>
  </div>
</section>
@endif
<x-shell.contact-section id="cs-contact" :title="__('Açılıştan Önce de Buradayız')" :text="__('Koku seçimi, kurumsal hediye ya da toplu sipariş için şimdiden yazın. Açılışta teslim edilecek siparişleri şimdiden planlayabiliriz.')" :instagram="__('Atölyeden ilk kareler')" />
<section class="section" aria-label="{{ __('Davetli girişi') }}">
  <div class="container container--form">
    <x-accordion-item :title="__('Davetli misiniz? Mağaza şifresiyle girin')">
      <form class="form" action="{{ url()->current() }}" method="post">
        @csrf
        <x-field :label="__('Şifre')" name="password" id="cs-password" type="password" autocomplete="current-password" required />
        <div class="form-actions form-actions--block"><x-button type="submit">{{ __('Giriş') }}</x-button></div>
      </form>
    </x-accordion-item>
    <p class="text-xs text-secondary text-center mt-8">{{ __('© :year :legal · :address', ['year' => now()->year, 'legal' => $company['legal'], 'address' => $company['address']]) }}</p>
  </div>
</section>
</x-layouts.system>
