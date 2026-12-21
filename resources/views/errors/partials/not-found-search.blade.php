{{-- The 404's search (pages_system.py › not_found › aside): filled with the missing address's words, the popular searches under it. --}}
<search class="stack stack--sm" aria-labelledby="nf-search">
  <h2 class="title-sm" id="nf-search">{{ __('Başka Bir Şey mi Arıyorsunuz?') }}</h2>
  <form class="search-form" action="{{ route('search') }}"><label class="visually-hidden" for="nf-q">{{ __('Mağazada Ara') }}</label><div class="input-group"><x-icon name="search" class="input-group__icon" /><input class="input" id="nf-q" name="q" type="search" value="{{ $notFound['query'] }}" enterkeyhint="search"></div><x-button variant="primary" type="submit">{{ __('Ara') }}</x-button></form>
@if ($notFound['popular'])
  <ul class="chip-list" role="list" aria-label="{{ __('Popüler Aramalar') }}">@foreach ($notFound['popular'] as $popular)<li><a class="chip" href="{{ route('search', ['q' => __($popular)]) }}">{{ __($popular) }}</a></li>@endforeach</ul>
@endif
</search>
