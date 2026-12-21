{{--
    An open position (JobPosting): title, employment type, place, start and
    what the work is; "Başvur" names the position ("Başvur: …"). The
    application goes to apply_url, or by e-mail to config('shop.company.careers')
    with the title as subject. The page writes the JobPosting JSON-LD.
--}}@props([
    'job',
    'heading' => 'h3',
    'id' => null,
])
@php
    $title = data_get($job, 'title');
    $id ??= 'job-'.(data_get($job, 'id') ?? \Illuminate\Support\Str::slug($title));
    $start = data_get($job, 'start');
    $start = $start instanceof \DateTimeInterface ? date_text($start, 'month') : $start;
    $careers = config('shop.company.careers');
    $apply = data_get($job, 'apply_url') ?? ($careers ? 'mailto:'.$careers.'?subject='.rawurlencode($title) : null);
@endphp
<article {{ $attributes->class(['job']) }} aria-labelledby="{{ $id }}"><div class="stack stack--sm"><{{ $heading }} class="job__title" id="{{ $id }}">{{ $title }}</{{ $heading }}><ul class="job__meta" role="list"><li><x-icon name="clock" size="sm" />{{ data_get($job, 'employment') }}</li><li><x-icon name="map-pin" size="sm" />{{ data_get($job, 'location') }}</li><li><x-icon name="calendar" size="sm" />{{ __('Başlangıç: :start', ['start' => $start]) }}</li></ul><p>{{ data_get($job, 'description') }}</p></div>@if ($apply)<div><x-button :href="$apply" :aria-label="__('Başvur: :title', ['title' => $title])">{{ __('Başvur') }}</x-button></div>@endif</article>