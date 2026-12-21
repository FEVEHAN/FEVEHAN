{{--
    Early access (design-system/src/pages_services.py › early_access;
    decision 0097): who gets in and when (a timeline), where the visitor
    stands (a member: their tier and the way to Gold; a guest: an invitation
    to sign in), a single reminder (route early-access.store; a guest also
    gives an e-mail), the collection beside the rules (split--even, no
    half-empty row). The collection: EarlyAccessPage (Setting early_access).
--}}
@php
    $goldName = $gold->label();
    $opensDate = date_text($opensAt);
    $opensDay = date_text($opensAt, 'day');
    $goldDay = date_text($goldOpensAt, 'day');
    $hoursText = number_text($hours);
    $returnDays = (int) config('loyalty.return_window_days');
    $words = \App\Domain\Content\ServicePages\ServicePage::of('early-access', $record ?? null, [
        'name' => $collection, 'tier' => $goldName, 'hours' => $hoursText, 'date' => $goldDay, 'suffix' => tr_suffix($goldDay),
        'opens' => $opensDate, 'opens_suffix' => tr_suffix($opensDate), 'days' => number_text($returnDays),
    ]);
@endphp
<x-layouts.store :title="$words->title()" :description="$words->description()" current="explore">
<x-page-header tone="accent" :title="$words->title()" :description="$words->lead()" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Erken Erişim'), null]]" />
<div class="container stack stack--xl">
@if ($words->shows('when'))
<section class="stack stack--md" aria-labelledby="ea-when">@include('pages.content.programs.head', ['id' => 'ea-when', 'section' => 'when'])
<x-timeline :items="$milestones" stack />
</section>
@endif
<div class="grid grid--2">
<section class="card stack stack--md" aria-labelledby="ea-you">
@if ($member)
<div class="cluster cluster--between"><h2 class="title-sm" id="ea-you">{{ __('Sizin Durumunuz') }}</h2><x-badge variant="info" icon="award">{{ __(':tier Üye', ['tier' => $member['tier']->label()]) }}</x-badge></div>
@if ($member['tier'] === $gold)
<p class="text-sm">{{ $goldOpensAt->isFuture()
    ? trans_choice(':tier üyesiniz: koleksiyonu :date, :time itibarıyla herkesten :hours saat önce alabilirsiniz.', $hours, ['tier' => $goldName, 'date' => date_text($goldOpensAt), 'time' => time_text($goldOpensAt), 'hours' => $hoursText])
    : __(':tier üyesiniz: koleksiyon sizin için satışta.', ['tier' => $goldName]) }}</p>
@else
@php
    $threshold = intdiv($gold->threshold(), 100);
    $spent = min(intdiv($member['spend'], 100), $threshold);
@endphp
<progress class="progress__bar" max="{{ $threshold }}" value="{{ $spent }}" aria-label="{{ __(':tier üyeliğe ilerleme', ['tier' => $goldName]) }}">{{ percent($threshold > 0 ? (int) round($spent / $threshold * 100) : 0) }}</progress>
<p class="text-sm">{{ __(':tier üyeliğe :amount harcama kaldı.', ['tier' => $goldName, 'amount' => money($member['left'])]) }}@if ($opensAt->isFuture()) {{ __('Koleksiyonu :date:suffix herkesle birlikte alabilirsiniz.', ['date' => $opensDay, 'suffix' => tr_suffix($opensDay)]) }}@endif</p>
@endif
<div class="cluster"><x-button size="sm" :href="route('points')">{{ __('Puanlarım') }}</x-button><x-button variant="tertiary" size="sm" :href="route('loyalty-program')">{{ __('Puan Programı') }}</x-button></div>
@else
<h2 class="title-sm" id="ea-you">{{ __('Sizin Durumunuz') }}</h2>
<p class="text-sm">{{ __('Giriş yaptığınızda üyelik seviyenizi ve :tier üyeliğe ne kadar kaldığını burada görürsünüz.', ['tier' => $goldName]) }}</p>
<div class="cluster"><x-button size="sm" :href="route('login')">{{ __('Giriş Yap') }}</x-button><x-button variant="tertiary" size="sm" :href="route('loyalty-program')">{{ __('Puan Programı') }}</x-button></div>
@endif
</section>
<section class="card card--subtle stack stack--md" aria-labelledby="ea-notify"><h2 class="title-sm" id="ea-notify">{{ $words->heading('notify') }}</h2>
<p class="text-sm text-secondary">{{ $words->intro('notify') }}</p>
@if (session('status'))<x-alert kind="success" role="status">{{ session('status') }}</x-alert>@endif
@error('notify')<x-alert kind="danger" role="alert">{{ $message }}</x-alert>@enderror
<form @unless ($member)class="stack stack--md" @endunless action="{{ route('early-access.store') }}" method="post">@csrf
@unless ($member)<x-field :label="__('E-posta')" name="email" id="ea-email" type="email" autocomplete="email" required :value="old('email')" />@endunless
<x-button variant="primary" icon-start="bell" type="submit" name="notify" :value="$notifyKey">{{ $words->button('notify') }}</x-button></form>
</section>
</div>
<div class="split split--even">
@if ($products->isNotEmpty() && $words->shows('items'))
<section class="stack stack--md" aria-labelledby="ea-items">@include('pages.content.programs.head', ['id' => 'ea-items', 'section' => 'items'])
<x-product-grid :products="$products" heading="h3" :quick-add="false" />
</section>
@endif
@if ($words->shows('rules'))
<section class="stack stack--md" aria-labelledby="ea-rules">@include('pages.content.programs.head', ['id' => 'ea-rules', 'section' => 'rules'])
<x-value-list stacked tiles :items="$words->rows('rules')" />
</section>
@endif
</div>
@include('pages.content.programs.body')
</div>
</x-layouts.store>
