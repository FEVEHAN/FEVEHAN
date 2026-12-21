{{-- ui.status: a changing state as a dot and a word, inline (“Stokta”, “Son 3 ürün”, “Tükendi”). tone: success, warning, danger, info. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'tone',
])
<span {{ Attributes::root($attributes, ['status', "status--{$tone}"]) }}>{{ $slot }}</span>