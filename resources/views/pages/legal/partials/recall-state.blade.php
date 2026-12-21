{{-- Product safety › recalls: the open notices, or that there are none. notices: SafetyNotices::open(). --}}
@use('App\Domain\Content\SafetyNotices')
@forelse ($notices as $notice)
<x-alert kind="danger" :title="SafetyNotices::text($notice['title'] ?? '')">{{ rtrim(SafetyNotices::text($notice['product'] ?? ''), '. ') }}. {{ __('Aldıysanız kullanmayı bırakın.') }}<x-slot:actions><x-button size="sm" :href="route('recalls').'#rc-'.SafetyNotices::id($notice)">{{ __('Duyuruyu Oku') }}</x-button></x-slot:actions></x-alert>
@empty
<x-alert kind="success" :title="__('Geri Çağrılan Ürün Yok')">{{ __('Şu anda süren bir güvenlik duyurusu yok.') }}<x-slot:actions><x-button size="sm" :href="route('recalls')">{{ __('Güvenlik Duyuruları') }}</x-button></x-slot:actions></x-alert>
@endforelse
