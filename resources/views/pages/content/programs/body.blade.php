{{--
    The extra text of a service page, written in the panel (İçerik › Hizmet
    Sayfaları › Ek Metin); nothing when it is empty.
--}}
@if ($words->body())
<div class="prose">{{ $words->body() }}</div>
@endif
