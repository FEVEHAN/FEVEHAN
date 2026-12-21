{{--
    Numbered steps (design-system/src/pages_promo.py › _steps): items are
    [title, sentence] pairs; row: side by side from 768px (care-list--row).
--}}
<ol @class(['care-list', 'care-list--row' => $row ?? false]) role="list">@foreach ($items as [$title, $text])<li class="care-list__item"><div><p class="text-semibold">{{ $title }}</p><p class="text-sm text-secondary">{{ $text }}</p></div></li>@endforeach</ol>
