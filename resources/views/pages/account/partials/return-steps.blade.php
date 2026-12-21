{{-- “Sonra Ne Olur?” beside the return form (pages_account._steps_card): the four steps after the request. carrier: the carrier's name. --}}
@php
    $steps = [
        [__('Kodunuz gelir.'), __('E-posta ve SMS ile; karekod bu sayfada da durur.')],
        [__('Şubeye bırakırsınız.'), __(':carrier şubesinde kodu okutun.', ['carrier' => $carrier])],
        [__('Kontrol ederiz.'), __('Bize ulaşınca en geç 2 iş günü.')],
        [__('Paranız döner.'), __('Seçtiğiniz yönteme, size e-postayla haber vererek.')],
    ];
@endphp
                  <section class="card card--subtle stack stack--sm" aria-labelledby="rr-how">
                    <h2 class="title-sm" id="rr-how">{{ __('Sonra Ne Olur?') }}</h2>
                    <ol class="care-list" role="list">
@foreach ($steps as [$stepTitle, $stepText])
                      <li class="care-list__item">
                        <div>
                          <p class="text-semibold">{{ $stepTitle }}</p>
                          <p class="text-sm text-secondary">{{ $stepText }}</p>
                        </div>
                      </li>
@endforeach
                    </ol>
                  </section>
