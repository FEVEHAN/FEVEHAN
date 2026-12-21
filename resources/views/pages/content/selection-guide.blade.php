{{--
    Choosing guide (design-system/src/pages_services.py › selection_guide;
    decision 0097): a guide that ends in a product. Four numbered questions
    (where, which format, which family, how strong), the size table, then the
    finder and the discovery set close. Words and suggested products:
    İçerik › Sayfalar (ServicePageTexts, "selection-guide").
--}}
<x-layouts.store :title="$content->title()" :description="$content->description()" current="explore">
<x-page-header :title="$content->title()" :description="$content->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [$content->title(), null]]">
<x-slot:actions><x-button variant="primary" icon-start="compass" :href="route('scent-finder')">{{ $content->button('hero') }}</x-button></x-slot:actions>
</x-page-header>
<div class="container stack stack--xl">
@if ($content->shows('rooms'))
<section class="stack stack--md" aria-labelledby="sg-room"><div class="stack stack--xs"><h2 class="title-md" id="sg-room">{{ $content->heading('rooms') }}</h2><p class="text-secondary">{{ $content->intro('rooms') }}</p></div>
<ul class="grid grid--3" role="list">
@foreach ($rooms as $room)
<li class="card stack stack--md"><div class="cluster cluster--between"><h3 class="title-sm cluster cluster--xs"><span class="icon-well"><x-icon :name="$room['icon']" /></span>{{ $room['room'] }}</h3><span class="text-sm text-secondary">{{ $room['size'] }}</span></div>
<x-kv :items="[[__('Ürün'), $room['format']], [__('Koku'), $room['families']]]" />
@if ($room['product'])<a class="link-arrow" href="{{ $room['product']->url }}">{{ __('Öneri: :name', ['name' => $room['product']->name]) }}<x-icon name="arrow-right" size="sm" /></a>@endif
</li>
@endforeach
</ul>
</section>
@endif
@if ($content->shows('formats'))
<section class="stack stack--md" aria-labelledby="sg-format"><div class="stack stack--xs"><h2 class="title-md" id="sg-format">{{ $content->heading('formats') }}</h2><p class="text-secondary">{{ $content->intro('formats') }}</p></div>
<x-plan-grid>
@foreach ($formats as $format)
<x-plan-card :title="$format['title']" :eyebrow="$format['eyebrow']" :price="$format['value']" :unit="$format['unit']" :id="'sg-'.(['candle', 'diffuser', 'spray'][$loop->index] ?? 'format-'.$loop->iteration)" :items="$format['items']" />
@endforeach
</x-plan-grid>
</section>
@endif
@if ($content->shows('families'))
<section class="stack stack--md" aria-labelledby="sg-family"><div class="stack stack--xs"><h2 class="title-md" id="sg-family">{{ $content->heading('families') }}</h2><p class="text-secondary">{{ $content->intro('families') }}</p></div>
<ul class="grid grid--pair grid--4" role="list">
@foreach ($families as $family)
<li><x-family-tile :family="$family" :href="$familyUrls[$family->getKey()] ?? null" /></li>
@endforeach
</ul>
</section>
@endif
@if ($content->shows('strengths'))
<section class="stack stack--md" aria-labelledby="sg-strength"><div class="stack stack--xs"><h2 class="title-md" id="sg-strength">{{ $content->heading('strengths') }}</h2><p class="text-secondary">{{ $content->intro('strengths') }}</p></div>
<ul class="grid grid--3" role="list">
@foreach ($strengths as $strength)
<li class="card stack stack--sm"><x-meter :label="__('Yoğunluk')" :level="$strength['level']" /><p class="text-sm text-secondary">{{ $strength['text'] }}</p>
@if ($strength['product'])<a class="link-arrow" href="{{ $strength['product']->url }}">{{ $strength['product']->name }}<x-icon name="arrow-right" size="sm" /></a>@endif
</li>
@endforeach
</ul>
</section>
@endif
@if ($content->body())
<div class="prose">{{ $content->body() }}</div>
@endif
@if ($content->shows('sizes'))
<section class="stack stack--md" aria-labelledby="sg-size"><div class="stack stack--xs"><h2 class="title-md" id="sg-size">{{ $content->heading('sizes') }}</h2></div>
<x-table :caption="__('Oda Büyüklüğüne Göre Ürün')" id="t-odabyklnegrern" :columns="[__('Oda'), __('Büyüklük'), __('Kokulu Mum'), __('Çubuklu Difüzör')]" :rows="$content->rows('sizes')" />
</section>
@endif
</div>
@if ($content->shows('band') && \App\Domain\Content\Pages\DiscoveryProgramPage::onSale())
<section class="section" aria-labelledby="sg-try"><div class="container"><x-feature-band id="sg-try" :title="$content->heading('band')" :lead="$content->intro('band')"><x-slot:actions><x-button variant="inverse" icon-end="arrow-right" :href="route('discovery-program')">{{ $content->button('band') }}</x-button><x-button variant="inverse" icon-start="compass" :href="route('scent-finder')">{{ __('Koku Bulucu') }}</x-button></x-slot:actions></x-feature-band></div></section>
@endif
</x-layouts.store>
