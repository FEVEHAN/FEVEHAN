{{--
    What we use beside what we never use. yes / no: ['title' => …, 'items' =>
    [[title, description], …]] (or ['title' => …, 'description' => …] rows).
    id: prefix of the two column headings (ct-yes, ct-no).
--}}@props([
    'yes',
    'no',
    'id' => 'ct',
])
<div {{ $attributes->class(['contrast']) }}>@foreach (['yes' => [$yes, 'check'], 'no' => [$no, 'close']] as $kind => [$column, $mark])<section class="contrast__col contrast__col--{{ $kind }}" aria-labelledby="{{ $id }}-{{ $kind }}"><h3 class="contrast__title" id="{{ $id }}-{{ $kind }}">{{ data_get($column, 'title') }}</h3><ul class="contrast__list" role="list">@foreach (data_get($column, 'items', []) as $item)<li><x-icon :name="$mark" /><span><strong>{{ data_get($item, 'title') ?? data_get($item, 0) }}</strong><span>{{ data_get($item, 'description') ?? data_get($item, 1) }}</span></span></li>@endforeach</ul></section>@endforeach</div>