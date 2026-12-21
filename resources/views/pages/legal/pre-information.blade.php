@extends('pages.legal.document')
@php
    /*
     * Pre-information form (pages_legal.py › pre_information): the legal
     * text, then the model withdrawal form the customer may fill in and send
     * (Mesafeli Sözleşmeler Yönetmeliği, annex). Addressed to the company
     * as config('shop.company') names it. At checkout the same form appears
     * filled with the order (pages.legal.partials.pre-information-body).
     */
    $company = config('shop.company');
    $withdrawalLines = preg_split('/<\d+\/>/', __('Kime: :company, :address, :email<0/>Bu formla aşağıdaki ürünlerin satışına ilişkin sözleşmeden caydığımı bildiririm.<1/>Sipariş numarası ve tarihi:<2/>Teslim tarihi:<3/>Ürünler:<4/>Ad soyad:<5/>Adres:<6/>İmza (yalnızca kâğıt üzerinde):<7/>Tarih:', [
        'company' => $company['legal'],
        'address' => $company['address'],
        'email' => $company['email'],
    ]));
    $withdrawalForm = new \Illuminate\Support\HtmlString(implode('<br>', array_map(fn (string $line): string => e($line), $withdrawalLines)));
@endphp
@section('after')
<div class="card stack stack--sm"><h3 class="title-sm">{{ __('Cayma Formu') }}</h3><p class="text-sm">{{ __('Bu formu yalnızca sözleşmeden caymak istediğinizde doldurup gönderin. Hesabınızdan iade talebi oluşturmanız da cayma bildirimi yerine geçer.') }}</p><p class="text-sm">{{ $withdrawalForm }}</p></div>
@endsection
