{{--
    Memnuniyet sorusu (pages_account.satisfaction): opened from the
    satisfaction-survey e-mail with a signed link and no sign-in; the number
    chosen there is selected, one open question, nothing published.
--}}
<x-layouts.store :title="__('Bizi Önerir misiniz?')" :current="null">
<x-page-header :title="__('Bizi Önerir misiniz?')" :description="__('Tek soru; yanıtınızı yalnızca ekibimiz görür.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Memnuniyet'), null]]" />
<div class="container container--narrow section">
@if (session('status'))
  <x-alert kind="success" role="status" :title="__('Teşekkürler')">{{ session('status') }}<x-slot:actions><x-button size="sm" :href="route('home')">{{ __('Ana Sayfaya Dön') }}</x-button></x-slot:actions></x-alert>
@else
  <form class="card stack stack--lg" action="{{ $action }}" method="post" data-submit-once>
    @csrf
    <x-score-scale :value="old('score', $score)" :error="$errors->first('score')" />
    <x-field :label="__('Bu Puanın Nedeni')" id="nps-why" name="comment" optional :counter="mb_strlen((string) old('comment', $comment)).' / 1000'"><x-textarea id="nps-why" name="comment" :rows="4" :maxlength="1000" :value="old('comment', $comment)" /></x-field>
    <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Gönder') }}</x-button></div>
  </form>
@endif
</div>
</x-layouts.store>
