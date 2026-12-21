@props(['title', 'description' => null, 'crumbs' => null, 'center' => false, 'robots' => null])
@php
    /*
     * <x-layouts.auth>: sign-in, register, password and e-mail link pages
     * (pages_account.py › auth_page; decision 0102), inside the store shell
     * (current="account"). The band names the page and what the account is
     * for; the state of this visit (code sent, link expired) is said in the
     * panel, never in the band. From 1024px the form panel sits beside a
     * light panel with what the account gives (aside slot); center: one
     * panel. crumbs: the whole trail, by default Ana Sayfa › the page.
     */
    $crumbs ??= [[__('Ana Sayfa'), route('home')], [$title, null]];
    $hasAside = ! $center && isset($aside) && $aside->isNotEmpty();
@endphp
<x-layouts.store :title="$title" current="account" :robots="$robots">
@isset($head)
<x-slot:head>{{ $head }}</x-slot:head>
@endisset
<x-page-header :title="$title" :description="$description" :crumbs="$crumbs" />
<div class="container">
  <div @class(['auth-layout', 'auth-layout--center' => $center])>
    <div class="auth-layout__main">{{ $slot }}</div>
@if ($hasAside)
    <aside class="auth-layout__aside" aria-label="{{ __(':title: ayrıntılar', ['title' => $title]) }}">{{ $aside }}</aside>
@endif
  </div>
</div>
@isset($after)
<x-slot:after>{{ $after }}</x-slot:after>
@endisset
</x-layouts.store>
