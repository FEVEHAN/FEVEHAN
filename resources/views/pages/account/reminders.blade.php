{{--
    Hatırlatıcılar (pages_member.reminders, decision 0102): the next days
    first (the nearest dark, with the last order day for a gift); the
    important days of the year to switch on; the customer's own days (each
    row its own form: the switch saves at once with JavaScript, "Sil"
    deletes); a new day or the one being changed (?edit=id); refills
    (estimated run-out day). Reminder e-mails carry gift ideas, so they need
    the e-mail consent (emailConsent) and their switch in İletişim
    Tercihlerim (switchedOff: one of the two is off); the alert says so.
--}}
@php
    $hidden = ['<span class="visually-hidden">'];
    $upcomingItems = [];
    $occasionItems = [];
    $refillText = tagged(__('Son siparişinize göre tahmin edilir; <0>Tekrar Al</0> sayfasında da görünür.'), ['<a href="'.e(route('buy-again')).'">']);
@endphp
@foreach ($upcoming as $day)
@php ob_start(); @endphp
<x-button size="sm" :href="route('gift-guide')">{{ tagged(__('Hediye Seç<0>: :name</0>', ['name' => $day['title']]), $hidden) }}</x-button>
@php $upcomingItems[] = $day + ['end' => new \Illuminate\Support\HtmlString(trim(ob_get_clean()))]; @endphp
@endforeach
@foreach ($occasions as $occasion)
@php ob_start(); @endphp
<x-switch :label="tagged(__('Hatırlat<0>: :name</0>', ['name' => $occasion['name']]), $hidden)" :name="'occasions['.$occasion['key'].']'" :id="'oc-'.$occasion['key']" :checked="$occasion['on']" />
@php $occasionItems[] = ['date' => $occasion['date'], 'title' => $occasion['name'], 'meta' => $occasion['meta'], 'end' => new \Illuminate\Support\HtmlString(trim(ob_get_clean()))]; @endphp
@endforeach
<x-layouts.account :title="__('Hatırlatıcılar')" current="reminders" :description="__('Önemli günler ve sizin günleriniz; hediyeyi zamanında seçmeniz için.')">
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if (! $emailConsent)
              <x-alert kind="warning" :title="__('E-posta İzniniz Kapalı')">{{ __('Hatırlatmalar yalnız e-posta izniniz açıkken gider; günleriniz burada kayıtlı kalır.') }}<x-slot:actions><x-button size="sm" :href="route('communication').'#cm-promo'">{{ __('İzni Aç') }}</x-button></x-slot:actions></x-alert>
@elseif ($switchedOff)
              <x-alert kind="info" :title="__('Bazı Hatırlatmalar Kapalı')">{{ __('Önemli gün ya da bitmeden önce hatırlatmasını İletişim Tercihlerim’den kapattınız; açana kadar yazmayız.') }}<x-slot:actions><x-button size="sm" :href="route('communication').'#cm-remind'">{{ __('Tercihleri Aç') }}</x-button></x-slot:actions></x-alert>
@endif
              <section class="card stack stack--md" aria-labelledby="rm-up">
                <h2 class="title-md" id="rm-up">{{ __('Yaklaşanlar') }}</h2>
@if ($upcomingItems === [])
                <p class="text-secondary">{{ __('Yaklaşan bir gününüz yok. Aşağıdan önemli günleri açın ya da kendi gününüzü ekleyin.') }}</p>
@else
                <x-date-list :items="$upcomingItems" />
@endif
              </section>
              <form action="{{ route('reminders.update') }}" method="post">
                @csrf
                <x-settings-section id="rm-occ" :title="__('Önemli Günler')" :text="__('Açtıklarınız için 1 hafta önce hediye önerileriyle e-posta göndeririz. Bayram tarihleri Diyanet takvimine göre her yıl güncellenir.')">
                  <x-date-list :items="$occasionItems" />
                  <div><x-button type="submit" name="save_occasions" value="1">{{ __('Önemli Günleri Kaydet') }}</x-button></div>
                </x-settings-section>
              </form>
              <x-settings-section id="rm-mine" :title="__('Sizin Günleriniz')" :text="__('Doğum günleri, yıl dönümleri, yeni ev; adları ve tarihleri kimseyle paylaşmayız.')">
@if ($personal === [])
                <p class="text-sm text-secondary">{{ __('Henüz kendi gününüzü eklemediniz; aşağıdan ekleyebilirsiniz.') }}</p>
@else
                <x-date-list>
@foreach ($personal as $row)
@php $label = ['name' => $row['title']]; $formId = 'rm-f'.$row['id']; @endphp
                  <li class="date-item">
                    <time class="date-tile" datetime="{{ $row['tile']['iso'] }}"><span class="date-tile__month"@if ($row['tile']['december']) data-i18n-context="ay"@endif>{{ $row['tile']['short'] }}</span><span class="date-tile__day">{{ $row['tile']['day'] }}</span></time>
                    <form class="date-item__body" id="{{ $formId }}" action="{{ route('reminders.update') }}" method="post" data-submit-on-change>@csrf<input type="hidden" name="reminder" value="{{ $row['id'] }}"><span class="date-item__title">{{ $row['title'] }}</span><span class="date-item__meta">{{ $row['meta'] }}</span></form>
                    <div class="date-item__end"><x-switch :label="tagged(__('Açık<0>: :name</0>', $label), $hidden)" :name="'active['.$row['id'].']'" :id="'rm-'.$row['id']" :checked="$row['on']" :form="$formId" /><x-button variant="tertiary" size="sm" :href="route('reminders', ['edit' => $row['id']]).'#rm-new'">{{ tagged(__('Düzenle<0>: :name</0>', $label), $hidden) }}</x-button><x-button variant="tertiary" size="sm" type="submit" :form="$formId" name="delete_reminder" :value="$row['id']">{{ tagged(__('Sil<0>: :name</0>', $label), $hidden) }}</x-button></div>
                  </li>
@endforeach
                </x-date-list>
@endif
              </x-settings-section>
              <x-settings-section id="rm-new" :title="$editing ? __('Hatırlatıcıyı Düzenle') : __('Yeni Hatırlatıcı')" :text="$editing ? __('“:title” için tarihi ve ne zaman yazacağımızı değiştirin.', ['title' => $editing->title]) : __('Kişisel bir gün ekleyin; her yıl kendiliğinden tekrarlar.')">
                <form class="form" action="{{ route('reminders.update') }}" method="post">
                  @csrf
@if ($editing)
                  <input type="hidden" name="edit" value="{{ $editing->getKey() }}">
@endif
                  <div class="form-row">
                    <x-field :label="__('Ne İçin?')" id="rm-title" name="title" :value="old('title', $editing?->title)" :placeholder="__('Örnek: Annemin doğum günü')" required maxlength="60" />
                    <x-field :label="__('Tarih')" id="rm-date" name="date" required><x-date-input id="rm-date" name="date" :value="old('date', $editing?->remind_on?->toDateString())" required /></x-field>
                  </div>
                  <div class="form-row">
                    <x-field :label="__('Ne Zaman Hatırlatalım?')" id="rm-before" name="remind_days_before" required><x-select id="rm-before" name="remind_days_before" :options="$daysBefore" :value="old('remind_days_before', $editing?->days_before ?? 7)" :placeholder="__('Seçin')" required /></x-field>
                    <x-field :label="__('Kimin İçin?')" id="rm-for" name="recipient" :hint="__('Hediye önerilerini buna göre seçeriz.')" optional><x-select id="rm-for" name="recipient" :options="$recipients" :value="old('recipient', $editing?->recipient)" :placeholder="__('Seçin')" /></x-field>
                  </div>
                  <x-choice :label="__('Her yıl tekrarla.')" name="yearly" :checked="$editing ? $editing->repeats_yearly : true" sent-with="title" />
                  @if ($editing)<div class="cluster">@else<div>@endif
@if ($editing)
                    <x-button variant="primary" type="submit">{{ __('Hatırlatıcıyı Kaydet') }}</x-button><x-button variant="tertiary" :href="route('reminders')">{{ __('Vazgeç') }}</x-button>
@else
                    <x-button variant="primary" type="submit" icon-start="plus">{{ __('Hatırlatıcı Ekle') }}</x-button>
@endif
                  </div>
                </form>
              </x-settings-section>
              <x-settings-section id="rm-refill" :title="__('Bitmeden Önce')" :text="$refillText">
@if ($refills === [])
                <p class="text-sm text-secondary">{{ __('Tekrar aldığınız bir ürün bitmeye yaklaşınca burada görünür.') }}</p>
@else
                <x-date-list>
@foreach ($refills as $row)
@php $formId = 'rf-f'.$row['id']; @endphp
                  <li class="date-item">
                    <time class="date-tile" datetime="{{ $row['tile']['iso'] }}"><span class="date-tile__month"@if ($row['tile']['december']) data-i18n-context="ay"@endif>{{ $row['tile']['short'] }}</span><span class="date-tile__day">{{ $row['tile']['day'] }}</span></time>
                    <form class="date-item__body" id="{{ $formId }}" action="{{ route('reminders.update') }}" method="post" data-submit-on-change>@csrf<input type="hidden" name="refill_reminder" value="{{ $row['id'] }}"><span class="date-item__title">{{ $row['title'] }}</span><span class="date-item__meta">{{ $row['meta'] }}</span></form>
                    <div class="date-item__end"><x-switch :label="tagged(__('Hatırlat<0>: :name</0>', ['name' => $row['title']]), $hidden)" :name="'refill['.$row['slug'].']'" :id="'rf-'.$row['id']" :checked="$row['on']" :form="$formId" /></div>
                  </li>
@endforeach
                </x-date-list>
@endif
              </x-settings-section>
              <p class="text-sm text-secondary">{{ tagged(__('Hatırlatma e-postalarında hediye önerileri de bulunur; bu yüzden yalnız e-posta izniniz açıkken göndeririz. <0>İletişim Tercihlerim</0>'), ['<a href="'.e(route('communication')).'">']) }}</p>
</x-layouts.account>
