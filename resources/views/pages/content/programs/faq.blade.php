{{--
    A services page's questions (design-system/src/pages_promo.py › faq_block):
    the heading, then one accordion; one answer open at a time (the details
    share the heading's id as their name). id: the heading's id; faqTitle:
    defaults to “Sıkça Sorulanlar” (its own name, so a page's $title never
    leaks in through @include); items: [question, answer] pairs, plain text.
--}}
<section class="stack stack--md" aria-labelledby="{{ $id }}"><h2 class="title-md" id="{{ $id }}">{{ $faqTitle ?? __('Sıkça Sorulanlar') }}</h2><div class="accordion">@foreach ($items as [$question, $answer])<x-accordion-item :title="$question" :name="$id"><div class="prose"><p>{{ $answer }}</p></div></x-accordion-item>@endforeach</div></section>
