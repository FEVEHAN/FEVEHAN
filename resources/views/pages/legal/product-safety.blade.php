@extends('pages.legal.document')
@php
    /*
     * Product safety (pages_legal.py › product_safety; decisions 0070,
     * 0093): what to do in an emergency comes first, with both numbers one
     * tap away; then the text (safe use, labels, safety data sheets, recalls,
     * reporting a problem, the manufacturer). The data sheet links
     * (?gbf=<sheet>) are served by LegalController.
     */
@endphp
@section('before')
<x-alert kind="danger" :title="__('Acil Durumda 114’ü Arayın')">{{ __('Oda kokusu yutulursa, göze kaçarsa ya da solunduktan sonra rahatsızlık olursa Ulusal Zehir Danışma Merkezini arayın; günün her saati yanıt verir. Yangında 112’yi arayın.') }}<x-slot:actions><x-button size="sm" href="tel:114" icon-start="phone">{{ __('114’ü Ara') }}</x-button><x-button size="sm" href="tel:112" icon-start="phone">{{ __('112’yi Ara') }}</x-button></x-slot:actions></x-alert>
@endsection
