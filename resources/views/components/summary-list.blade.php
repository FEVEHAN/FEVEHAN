{{--
    What was entered, each with its "Değiştir" link (checkout summary).
    rows: ['key' => 'Teslimat', 'value' => …, 'href' => …, 'hidden' => 'Teslimat Adresi'];
    hidden is the unseen end of the link's name ("Değiştir Teslimat Adresi"),
    the key when not given. A row without href has no link.
--}}@props([
    'rows' => [],
])
<dl {{ $attributes->class(['summary-list']) }}>@foreach ($rows as $row)<div class="summary-list__row"><dt class="summary-list__key">{{ data_get($row, 'key') }}</dt><dd class="summary-list__value">{{ data_get($row, 'value') }}</dd>@if (data_get($row, 'href'))<dd class="summary-list__action"><a class="text-link" href="{{ data_get($row, 'href') }}">{{ data_get($row, 'action', __('Değiştir')) }}<span class="visually-hidden"> {{ data_get($row, 'hidden') ?? data_get($row, 'key') }}</span></a></dd>@endif</div>@endforeach</dl>