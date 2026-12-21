@props([
    'questions',
    'id' => 'qa-title',
    'product' => null,
])
@php
    /*
     * Questions (35-component-api.md › Questions; pages_shop.py › qa_block):
     * answered questions only, each with its answer, who answered and when
     * ("Mağaza · 2 hafta önce"). There is no question form on the page:
     * "Soru Sor" goes to the contact form with the product topic.
     * questions: models or arrays with question, answer, answered_by
     * (default "Mağaza") and answered_at.
     * product: the product asked about; "Soru Sor" carries its slug
     * (?topic=product&product=…) so the question reaches its page
     * (App\Domain\Product\AskQuestion).
     */
    $askUrl = route('contact', array_filter(['topic' => 'product', 'product' => $product?->slug]));
    $rows = collect($questions ?? [])->map(fn ($item) => [
        'question' => data_get($item, 'question'),
        'answer' => data_get($item, 'answer'),
        'by' => data_get($item, 'answered_by') ?: __('Mağaza'),
        'at' => data_get($item, 'answered_at') ?? data_get($item, 'created_at'),
    ]);
@endphp
<section {{ $attributes->class(['stack', 'stack--md']) }} aria-labelledby="{{ $id }}">
    <h2 class="title-md" id="{{ $id }}">{{ __('Soru ve Cevap') }}</h2>
    @if ($rows->isNotEmpty())
        <ul class="qa-list" role="list">@foreach ($rows as $row)<li class="qa"><p class="qa__question">{{ $row['question'] }}</p><p class="qa__answer">{{ $row['answer'] }}</p><p class="qa__meta">{{ $row['by'] }}@if ($row['at']) · <x-relative-time :datetime="$row['at']" />@endif
</p></li>@endforeach
</ul>
    @endif
    <div class="cluster"><x-button icon-start="message" :href="$askUrl">{{ __('Soru Sor') }}</x-button><a class="text-link" href="{{ route('faq') }}">{{ __('Sıkça Sorulanlar') }}</a></div>
</section>