@php
    /*
     * The gift's recipient changes or returns it (gift receipt › “Değiştir”,
     * “Bakiyeye Çevir”; GiftReturnController): no account and no price. The
     * lines of the receipt, the size or scent wanted instead (exchange), the
     * recipient's name and e-mail; the parcel goes to a carrier branch with
     * the code, the balance comes as a gift card by e-mail. After sending,
     * the same address shows the return number and the code (done).
     *
     * receipt: GiftReceipt; done: ?ReturnRequest; lines: item, units, options;
     * mode: exchange|credit.
     */
    use App\Models\ReturnRequest;

    $sender = trim((string) $receipt?->sender_name);
    $carrier = config('shop.carriers.'.$receipt?->order?->carrier, config('shop.carriers.'.\App\Domain\Returns\ReturnRequestService::DEFAULT_CARRIER)) ?? __('Kargo');
    $reasons = collect(ReturnRequest::REASONS)->map(fn (string $label): string => __($label))->all();
    $exchange = $mode === 'exchange';
    $title = $done !== null ? __('Talebiniz Alındı') : ($exchange ? __('Hediyenizi Değiştirin') : __('Hediyenizi Bakiyeye Çevirin'));
    $description = $done !== null
        ? __('İade kodunuzu e-postanıza da gönderdik.')
        : ($sender !== ''
            ? __(':name:suffix haber verilmez; fiyat size de gösterilmez.', ['name' => $sender, 'suffix' => tr_suffix($sender, 'dative')])
            : __('Göndericiye haber verilmez; fiyat size de gösterilmez.'));
    $steps = [
        [__('Kodunuz gelir.'), __('E-postanıza; bu sayfada da durur.')],
        [__('Şubeye bırakırsınız.'), __(':carrier şubesinde kodu okutun.', ['carrier' => $carrier])],
        [__('Kontrol ederiz.'), __('Bize ulaşınca en geç 2 iş günü.')],
        $exchange || $done?->resolution === \App\Enums\ReturnResolution::Exchange
            ? [__('Yenisi yola çıkar.'), __('Seçtiğiniz ürünü aynı adrese, kargo bizden.')]
            : [__('Bakiyeniz gelir.'), __('Hediye kartı olarak e-postanıza; dilediğiniz ürünü onunla alırsınız.')],
    ];
@endphp
<x-layouts.store :title="$title" :description="__('Hediye fişiyle değişim ya da iade: hesap gerekmez, fiyat gösterilmez.')">
<x-page-header :title="$title" :description="$description" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Hediye Fişi'), null]]" tone="accent" center />
<div class="container container--narrow stack stack--xl">
@if ($done !== null)
  <x-alert kind="success" role="status" :title="__('İade Numarası: :number', ['number' => $done->number])">{{ __('Ürünü :date:suffix kadar herhangi bir :carrier şubesine bu kodla ücretsiz teslim edin.', ['date' => date_text($done->return_code_expires_at), 'suffix' => tr_suffix(date_text($done->return_code_expires_at), 'dative'), 'carrier' => $carrier]) }}</x-alert>
  <div class="card return-code">
    <x-qr :value="str_replace([' ', '-'], '', (string) $done->return_code)" :label="__('İade kodunun karekodu, :code', ['code' => $done->return_code])" />
    <div class="stack stack--sm">
      <x-copy-field :value="(string) $done->return_code" :label="__('İade Kodu')" />
      <p class="text-sm text-secondary">{{ __('Şubede kodu okutun; etiket ve koli bandı gerekmez.') }}</p>
    </div>
  </div>
@else
  <x-error-summary :title="__('Talebiniz gönderilemedi')" :errors="$errors->get('items')" />
  <form class="stack stack--xl" id="gift-return-form" action="{{ route('gift-return.store') }}" method="post" data-submit-once>
    @csrf
    <input type="hidden" name="mode" value="{{ $mode }}">
    <fieldset class="fieldset">
      <legend class="fieldset__legend fieldset__legend--title">{{ $exchange ? __('1. Neyi Değiştirmek İstersiniz?') : __('1. Ürünleri Seçin') }}</legend>
      <ul class="line-items" role="list">
@foreach ($lines as $index => $line)
@php
    $item = $line['item'];
    $id = (int) $item->getKey();
    $checked = old('items') !== null ? in_array($id, array_map('intval', (array) old('items')), true) : $loop->first;
@endphp
        <li class="line-item">
          <div class="line-item__media"><x-media :image="$item->product?->images->first()" :shape="$item->product?->shape" :tone="$item->product?->tone" place="thumb-80" alt="" /></div>
          <div class="line-item__body stack stack--sm">
            <x-choice :label="(string) $item->name" name="items[]" :value="$id" :checked="$checked" :hint="(string) $item->variant_name" />
@if ($line['units'] > 1)
            <x-field :label="__('Adet')" :name="'quantities['.$id.']'" :id="'gq-'.$index"><x-select :name="'quantities['.$id.']'" :id="'gq-'.$index" :options="collect(range(1, $line['units']))->mapWithKeys(fn (int $count): array => [$count => (string) $count])->all()" :value="old('quantities.'.$id, $line['units'])" /></x-field>
@endif
@if ($exchange)
@if ($line['options'] !== [])
            <x-field :label="__('Yerine')" :name="'exchange['.$id.']'" :id="'gx-'.$index" :hint="__('Aynı değerdeki, stokta olan koku ve boylar.')"><x-select :name="'exchange['.$id.']'" :id="'gx-'.$index" :options="$line['options']" :value="old('exchange.'.$id)" :placeholder="__('Seçin')" /></x-field>
@else
            <p class="text-xs text-secondary">{{ __('Şu an aynı değerde başka bir seçenek yok; bu ürün için bakiye gönderilir.') }}</p>
@endif
@endif
            <x-field :label="__('Neden')" :name="'reasons['.$id.']'" :id="'gr-'.$index" optional><x-select :name="'reasons['.$id.']'" :id="'gr-'.$index" :options="$reasons" :value="old('reasons.'.$id)" :placeholder="__('Seçin')" /></x-field>
          </div>
        </li>
@endforeach
      </ul>
    </fieldset>
    <fieldset class="fieldset">
      <legend class="fieldset__legend fieldset__legend--title">{{ __('2. Size Nasıl Ulaşalım?') }}</legend>
      <div class="form-row">
        <x-field :label="__('Ad Soyad')" name="name" id="gr-name" autocomplete="name" :value="old('name', $receipt->recipient_name)" required />
        <x-field :label="__('E-posta')" name="email" id="gr-email" type="email" autocomplete="email" :value="old('email')" :hint="__('İade kodu ve hediye kartı buraya gelir.')" required />
      </div>
    </fieldset>
    <x-alert kind="info" :title="__(':carrier Şubesine Teslim', ['carrier' => $carrier])">{{ trans_choice('{1} Kod e-postanıza gelir; ürünü :days gün içinde herhangi bir şubeye ücretsiz bırakırsınız. Etiket ve koli bandı gerekmez.|[0,*] Kod e-postanıza gelir; ürünü :days gün içinde herhangi bir şubeye ücretsiz bırakırsınız. Etiket ve koli bandı gerekmez.', (int) config('shop.return_code_days'), ['days' => (int) config('shop.return_code_days')]) }}</x-alert>
    <p class="text-xs text-secondary">{{ tagged(__('Adınız ve e-postanız yalnızca bu talebi yürütmek için işlenir. <0>Aydınlatma metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
    <div class="form-actions"><x-button variant="primary" type="submit" icon-end="arrow-right">{{ $exchange ? __('Değişim Talebi Oluştur') : __('Bakiye Talebi Oluştur') }}</x-button></div>
  </form>
@endif
  <section class="card card--subtle stack stack--sm" aria-labelledby="gr-how">
    <h2 class="title-sm" id="gr-how">{{ __('Sonra Ne Olur?') }}</h2>
    <ol class="care-list" role="list">
@foreach ($steps as [$stepTitle, $stepText])
      <li class="care-list__item"><div><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>
@endforeach
    </ol>
  </section>
</div>
</x-layouts.store>
