{{--
    Koku Profilim (pages_member.scent_profile, decision 0102): who the
    customer is as a nose (from orders, reviews and the scent finder), the
    nearness to each family, three products for the profile; then the same
    choices to correct it, and the profile's deletion. Used only for the
    suggestions on this site.
--}}
@php
    $liked = (array) ($profile['families'] ?? []);
    $avoided = (array) ($profile['avoid'] ?? []);
    $strength = (string) ($profile['strength'] ?? 'medium');
    $chosenRooms = (array) ($profile['rooms'] ?? []);
    $useProfile = (bool) ($profile['use_profile'] ?? true);
    $old = old() !== [] && ! old('delete_profile');
    if ($old) {
        $liked = (array) old('families', []);
        $avoided = (array) old('avoid', []);
        $strength = (string) old('strength', $strength);
        $chosenRooms = (array) old('rooms', []);
        $useProfile = (bool) old('use_profile');
    }
    $strengths = [
        ['light', __('Hafif'), 1, __('Yanına gelince hissedilir.')],
        ['medium', __('Orta'), 3, __('Odayı doldurur, boğmaz.')],
        ['strong', __('Yoğun'), 5, __('Geniş ve açık alanlar için.')],
    ];
    $checked = new \Illuminate\Support\HtmlString(' checked');
@endphp
<x-layouts.account :title="__('Koku Profilim')" current="scent-profile" :description="__('Sevdiğiniz kokular, uzak durduklarınız ve odalarınız; önerileri size göre seçmek için.')">
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
              <section class="member-card" aria-labelledby="sp-id">
                <div class="member-card__tier">
                  <p class="member-card__label" id="sp-id">{{ __('Koku Kimliğiniz') }}</p>
                  <p class="member-card__value">{{ $identity['value'] }}</p>
                  <p class="member-card__note">{{ $identity['note'] }}</p>
                </div>
                <div class="member-card__next">
                  <p>{{ __('Neye dayanıyor?') }}</p>
                  <p>{{ $identity['basis'] }}</p>
                </div>
              </section>
@if ($affinity !== [])
              <section class="stack stack--md" aria-labelledby="sp-aff">
                <h2 class="title-md" id="sp-aff">{{ __('Kokulara Yakınlığınız') }}</h2>
                <x-affinity :families="$affinity" />
              </section>
@endif
@if ($picks->isNotEmpty())
              <section class="stack stack--md" aria-labelledby="sp-picks">
                <h2 class="title-md" id="sp-picks">{{ __('Profilinize Göre') }}</h2>
                <x-product-grid :products="$picks" heading="h3" />
              </section>
@endif
              <section class="stack stack--md" aria-labelledby="sp-edit">
                <h2 class="title-md" id="sp-edit">{{ __('Profilinizi Düzeltin') }}</h2>
                <form class="form" action="{{ route('scent-profile.update') }}" method="post">
                  @csrf
                  <x-settings-section wide heading="h3" id="sp-fam" :title="__('Sevdiğiniz Kokular')" :text="__('Seçtikleriniz önerilerde öne çıkar; birden fazla seçebilirsiniz.')">
                    <fieldset class="fieldset">
                      <legend class="visually-hidden">{{ __('Sevdiğiniz Kokular') }}</legend>
                      <div class="quiz__options">@foreach ($families as $family)@php $key = $family->key instanceof \BackedEnum ? $family->key->value : (string) $family->key; @endphp<label class="quiz-option"><input class="quiz-option__input" type="checkbox" name="families[]" value="{{ $key }}"{{ in_array($key, $liked, true) ? $checked : '' }}><span class="quiz-option__body"><span class="quiz-option__swatch swatch--{{ $key }}" aria-hidden="true"></span><span class="quiz-option__mark" aria-hidden="true"></span><span class="quiz-option__title">{{ $family->name }}</span><span class="quiz-option__text">{{ $family->notes }}</span></span></label>@endforeach</div>
                    </fieldset>
@error('families')<p class="field__message field__message--error"><x-icon name="alert" />{{ $message }}</p>@enderror
                  </x-settings-section>
                  <x-settings-section wide heading="h3" id="sp-avoid" :title="__('Uzak Durduklarınız')" :text="__('Seçtiğiniz notaları içeren ürünler size önerilmez; ürün sayfasında da uyarırız.')">
                    <fieldset class="fieldset">
                      <legend class="visually-hidden">{{ __('Sevmediğiniz Notalar') }}</legend>
                      <div class="chip-list">@foreach ($avoid as $value => [$label])<label class="chip"><input type="checkbox" name="avoid[]" value="{{ $value }}"{{ in_array($value, $avoided, true) ? $checked : '' }}>{{ __($label) }}</label>@endforeach</div>
                    </fieldset>
                  </x-settings-section>
                  <x-settings-section wide heading="h3" id="sp-strength" :title="__('Yoğunluk')" :text="__('Odanın büyüklüğüne ve kokuya duyarlılığınıza göre.')">
                    <fieldset class="fieldset">
                      <legend class="visually-hidden">{{ __('Yoğunluk') }}</legend>
                      <div class="quiz__options quiz__options--3">@foreach ($strengths as [$value, $label, $level, $text])<label class="quiz-option"><input class="quiz-option__input" type="radio" name="strength" value="{{ $value }}"{{ $strength === $value ? $checked : '' }}><span class="quiz-option__body"><span class="quiz-option__title">{{ $label }}</span><span class="meter" data-level="{{ $level }}" aria-hidden="true"><span class="meter__track"><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span></span></span><span class="quiz-option__text">{{ $text }}</span></span></label>@endforeach</div>
                    </fieldset>
@error('strength')<p class="field__message field__message--error"><x-icon name="alert" />{{ $message }}</p>@enderror
                  </x-settings-section>
                  <x-settings-section wide heading="h3" id="sp-rooms" :title="__('Odalarınız')" :text="__('Oda başına doğru ürün: salona difüzör, banyoya sprey, yatak odasına hafif bir mum.')">
                    <fieldset class="fieldset">
                      <legend class="visually-hidden">{{ __('Kullandığınız Odalar') }}</legend>
                      <div class="quiz__options quiz__options--3">@foreach ($rooms as $room)<label class="quiz-option"><input class="quiz-option__input" type="checkbox" name="rooms[]" value="{{ $room->value }}"{{ in_array($room->value, $chosenRooms, true) ? $checked : '' }}><span class="quiz-option__body"><x-icon :name="$roomIcons[$room->value]" /><span class="quiz-option__mark" aria-hidden="true"></span><span class="quiz-option__title">{{ $room->label() }}</span></span></label>@endforeach</div>
                    </fieldset>
                  </x-settings-section>
                  <x-settings-section wide heading="h3" id="sp-use" :title="__('Kullanım')" :text="__('Kapatırsanız öneriler yalnız baktığınız ürüne göre seçilir.')">
                    <x-switch :label="__('Önerilerde koku profilim kullanılsın.')" name="use_profile" :checked="$useProfile" />
                  </x-settings-section>
                  <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Profili Kaydet') }}</x-button><x-button variant="tertiary" :href="route('scent-finder')">{{ __('Koku Bulucuyu Yeniden Yap') }}</x-button></div>
                </form>
              </section>
              <form class="card card--subtle cluster cluster--between" action="{{ route('scent-profile.update') }}" method="post">
                @csrf
                <p class="text-sm text-secondary">{{ tagged(__('Koku profiliniz yalnız bu sitedeki önerilerde kullanılır; reklam ortaklarıyla paylaşılmaz. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
                <x-button variant="tertiary" type="submit" name="delete_profile" value="1">{{ __('Koku Profilimi Sil') }}</x-button>
              </form>
</x-layouts.account>
