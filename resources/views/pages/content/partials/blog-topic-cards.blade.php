{{-- Topic cards (pages_content.py › blog_category “Diğer Konular”): each topic with its number of posts, then the scent glossary. --}}
<ul class="grid grid--3" role="list">
@foreach ($topics as $topic)
<li class="card card--link stack stack--sm">
<span class="icon-well"><x-icon :name="$topic->icon ?: 'book'" /></span>
<div class="stack stack--xs">
<h3 class="title-sm"><a class="card__link" href="{{ route('blog', $topic) }}">{{ $topic->name }}</a></h3>
<p class="text-sm text-secondary">{{ $topic->description }}</p>
</div>
<p class="text-xs text-secondary">{{ trans_choice(':count yazı', $topic->posts_count, ['count' => number_text($topic->posts_count)]) }}</p>
</li>
@endforeach
<li class="card card--link card--subtle stack stack--sm">
<span class="icon-well"><x-icon name="book" /></span>
<div class="stack stack--xs">
<h3 class="title-sm"><a class="card__link" href="{{ route('scent-notes') }}">{{ __('Koku Sözlüğü') }}</a></h3>
<p class="text-sm text-secondary">{{ __('Kokularımızdaki bütün notalar ve aileleri, A’dan Z’ye.') }}</p>
</div>
<p class="text-xs text-secondary">{{ trans_choice(':count nota', $noteCount, ['count' => number_text($noteCount)]) }}</p>
</li>
</ul>
