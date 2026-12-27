{{--
    What became of the payment for one more product (OrderAddOns::result):
    the customer is back from the bank.
    Variables: result (state, payment).
--}}
@php
    $words = [
        'product' => $result['payment']->addedVariant?->product?->name ?? __('Ürün'),
        'amount' => money((int) $result['payment']->amount),
    ];
@endphp
@switch ($result['state'])
@case ('added')
      <x-alert kind="success" role="status">{{ __(':product siparişinize eklendi; aynı kutuda gelecek. Onayını e-postayla gönderdik.', $words) }}</x-alert>
@break
@case ('waiting')
      <x-alert kind="info" :title="__('Ödemeniz Doğrulanıyor')" role="status">{{ __('Bankanızın yanıtını bekliyoruz; onay gelince ürün siparişinize eklenir.') }}</x-alert>
@break
@case ('refused')
      <x-alert kind="danger" :title="__('Bankanız İşlemi Onaylamadı')" role="alert">{{ __('Ürün eklenmedi ve sizden ücret alınmadı. Siparişiniz olduğu gibi duruyor.') }}</x-alert>
@break
@case ('sent_back')
      <x-alert kind="warning" role="status">{{ __(':product siparişinize eklenemedi; paketiniz bu sırada kapandı ya da ürün tükendi. :amount kartınıza iade ediliyor, siparişiniz olduğu gibi duruyor.', $words) }}</x-alert>
@break
@endswitch
