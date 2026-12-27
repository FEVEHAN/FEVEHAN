{{--
    Refill programme (design-system/src/pages_services.py › refill_program;
    decision 0097): no picture in the band. The figures, the two halves of
    the programme side by side (the refill and returning empties), how an
    empty comes back, the products with a refill, questions, the
    subscription. Points: config('loyalty.container'); subscription
    discount: config('shop.subscription.discount'); the refill's price and
    saving: RefillProgramPage.
--}}
@php
    $points = number_text(config('loyalty.container'));
    $subscription = percent(config('shop.subscription.discount'));
    $words = \App\Domain\Content\ServicePages\ServicePage::of('refill-program', $record ?? null, ['points' => $points, 'saving' => $saving > 0 ? percent($saving) : null, 'percent' => $subscription, 'packaging' => \App\Domain\Content\Pages\SustainabilityPage::rates()['packaging']]);
    $twoWays = $refill && $words->shows('plan_refill') && $words->shows('plan_empty');
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore" :back="route('services')">
<x-page-header :title="$words->title()" :description="$refill ? $words->lead() : trans_choice('{1} Boş kaplarınızı bize gönderin; bize ulaşan her boş kap için :points puan kazanın.|[0,*] Boş kaplarınızı bize gönderin; bize ulaşan her boş kap için :points puan kazanın.', (int) config('loyalty.container'), ['points' => $points])" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hizmetlerimiz'), route('services')], [__('Dolum Programı'), null]]">
<x-slot:actions><x-button icon-start="refresh" :href="route('returns')">{{ $words->button('hero') }}</x-button></x-slot:actions>
</x-page-header>
<div class="section"><div class="container stack stack--xl">
@if ($words->shows('tiles'))
@include('pages.content.programs.tiles', ['items' => $words->rows('tiles')])
@endif
@if ($twoWays && $words->shows('ways'))
<section class="stack stack--md" aria-labelledby="rf-ways">@include('pages.content.programs.head', ['id' => 'rf-ways', 'section' => 'ways'])
<x-plan-grid>
@if ($refill && $words->shows('plan_refill'))
<x-plan-card :title="$words->heading('plan_refill')" :eyebrow="$words->intro('plan_refill')" :price="money($refill->price)" :unit="$refill->size_label" featured id="rf-plan-refill" :items="$words->lines('plan_refill')"><x-slot:action><x-button variant="primary" block :href="$refill->category?->url ?? $refill->url">{{ $words->button('plan_refill') }}</x-button></x-slot:action></x-plan-card>
@endif
@if ($words->shows('plan_empty'))
<x-plan-card :title="$words->heading('plan_empty')" :eyebrow="$words->intro('plan_empty')" :price="trans_choice(':count puan', (int) config('loyalty.container'), ['count' => $points])" :unit="__('kap başına')" id="rf-plan-empty" :items="$words->lines('plan_empty')"><x-slot:action><x-button block :href="route('returns')">{{ $words->button('plan_empty') }}</x-button></x-slot:action></x-plan-card>
@endif
</x-plan-grid>
</section>
@endif
@if (! $twoWays && $words->shows('steps'))
<section class="grid grid--2" aria-labelledby="rf-how"><div class="stack stack--md">@include('pages.content.programs.head', ['id' => 'rf-how', 'section' => 'steps'])
@include('pages.content.programs.steps', ['items' => $words->rows('steps')])
</div>
<ul class="stack" role="list">@if ($words->shows('plan_empty'))
<x-plan-card :title="$words->heading('plan_empty')" :eyebrow="$words->intro('plan_empty')" :price="trans_choice(':count puan', (int) config('loyalty.container'), ['count' => $points])" :unit="__('kap başına')" id="rf-plan-empty" :items="$words->lines('plan_empty')"><x-slot:action><x-button block :href="route('returns')">{{ $words->button('plan_empty') }}</x-button></x-slot:action></x-plan-card>
@endif</ul>
</section>
@endif
</div></div>
@if ($twoWays && $words->shows('steps'))
<section class="section section--band" aria-labelledby="rf-how"><div class="container stack stack--lg">@include('pages.content.programs.head', ['id' => 'rf-how', 'section' => 'steps'])
@include('pages.content.programs.steps', ['items' => $words->rows('steps'), 'row' => true])
</div></section>
@endif
<div class="section"><div class="container stack stack--xl">
@if ($products->isNotEmpty() && $words->shows('products'))
<section class="stack stack--md" aria-labelledby="rf-products">@include('pages.content.programs.head', ['id' => 'rf-products', 'section' => 'products'])
<x-product-grid :products="$products" heading="h3" class="product-grid--3" />
</section>
@endif
@include('pages.content.programs.body')
@if ($words->shows('faq'))
@include('pages.content.programs.faq', ['id' => 'rf-faq', 'faqTitle' => $words->heading('faq'), 'items' => $words->rows('faq')])
@endif
</div></div>
@if ($refill && $words->shows('band'))
<section class="section" aria-labelledby="rf-sub"><div class="container"><x-feature-band id="rf-sub" :title="$words->heading('band')" :lead="$words->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="$refill?->url ?? route('services')">{{ $words->button('band') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
