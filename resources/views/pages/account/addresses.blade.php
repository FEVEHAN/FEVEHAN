{{--
    Adreslerim (pages_account.addresses): every saved address on its card,
    the default first; "Yeni Adres Ekle" as the last card; what to know
    about addresses. Each "Sil" opens its own confirmation (after slot).
--}}
<x-layouts.account :title="__('Adreslerim')" current="addresses" :description="__('Teslimat ve fatura adresleriniz; varsayılan adres ödemede seçili gelir.')">
<x-slot:actions><x-button variant="tertiary" size="sm" icon-start="plus" :href="route('address-form')">{{ __('Yeni Adres') }}</x-button></x-slot:actions>
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
              <ul class="address-grid" role="list">
@foreach ($addresses as $address)
                <li><x-address-card :address="$address" /></li>
@endforeach
                <li><a class="address-card address-card--add" href="{{ route('address-form') }}"><x-icon name="plus" />{{ __('Yeni Adres Ekle') }}</a></li>
              </ul>
              <section class="stack stack--md" aria-labelledby="ad-notes">
                <h2 class="title-md" id="ad-notes">{{ __('Bilmeniz Gerekenler') }}</h2>
                <x-value-list pair :items="[
                    ['check', __('Varsayılan Adres'), __('Ödeme adımında seçili gelir; başka adres seçmek tek tıklık.')],
                    ['truck', __('Verilmiş Siparişler'), __('Kargoya verilmemiş siparişin adresini değiştirmek için bize yazın; adres burada değişse de siparişte değişmez.')],
                    ['gift', __('Hediye Adresleri'), __('Sevdiklerinizin adresini kaydedin; hediye siparişinde alıcı adıyla seçin.')],
                    ['lock', __('Gizlilik'), __('Adresleriniz yalnız kargo firmasıyla, yalnız teslimat için paylaşılır.')],
                ]" />
              </section>
<x-slot:after>
@foreach ($addresses as $address)
<x-confirm-dialog :id="'delete-address-'.$address->getKey()" :title="__('Adresi silmek istiyor musunuz?')" :text="__('“:title” adresi hesabınızdan kaldırılır.', ['title' => $address->title])" :action="route('addresses.destroy', $address)" method="delete" :confirm="__('Adresi Sil')" name="delete" :value="$address->getKey()" />
@endforeach
</x-slot:after>
</x-layouts.account>
