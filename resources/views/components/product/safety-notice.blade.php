{{--
    The open safety notices about a product, above everything else on its
    page. notices: SafetyNotices::about($product).
--}}
@use('App\Domain\Content\SafetyNotices')
@props(['notices' => []])
@foreach ($notices as $notice)
<x-alert kind="danger" :title="__('Güvenlik Duyurusu · :title', ['title' => SafetyNotices::text($notice['title'] ?? '')])">{{ rtrim(SafetyNotices::text($notice['product'] ?? ''), '. ') }}. {{ __('Aldıysanız kullanmayı bırakın.') }}<x-slot:actions><x-button size="sm" :href="route('recalls').'#rc-'.SafetyNotices::id($notice)">{{ __('Duyuruyu Oku') }}</x-button></x-slot:actions></x-alert>
@endforeach
