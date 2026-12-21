@props(['index' => null, 'script' => null, 'action' => null, 'popular' => null, 'shortcuts' => []])
@php
    /*
     * <x-search-palette> (shell.py › search_palette): opened by the top
     * bar's trigger, Ctrl K / Command K or "/". The search module (loaded on
     * the first opening, data-search-script) fills the list from the search
     * index (data-search-palette: route('search-index'), the page's
     * language, cached). An empty query shows the popular searches and the
     * shortcuts (label, icon, address); Enter goes to the search page.
     */
    $index ??= route('search-index');
    $script ??= \Illuminate\Support\Facades\Vite::asset('resources/js/modules/search.js');
    $action ??= route('search');
    $popular ??= (array) config('shop.popular_searches');
    $scopes = ['all' => __('Tümü'), 'products' => __('Ürünler'), 'notes' => __('Notalar'), 'articles' => __('Yazılar'), 'help' => __('Yardım')];
@endphp
<dialog {{ $attributes->class(['dialog', 'search-palette']) }} id="search-palette" aria-labelledby="sp-title" closedby="any" data-search-palette="{{ $index }}" data-search-script="{{ $script }}">
  <h2 class="visually-hidden" id="sp-title">{{ __('Ara') }}</h2>
  <form class="search-palette__form" role="search" action="{{ $action }}">
    <div class="search-palette__field"><x-icon name="search" class="search-palette__icon" /><label class="visually-hidden" for="sp-q">{{ __('Ürün, koku notası, yazı ya da yardım arayın') }}</label><input class="search-palette__input" id="sp-q" name="q" type="search" role="combobox" aria-expanded="true" aria-controls="sp-list" aria-autocomplete="list" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" maxlength="100" placeholder="{{ __('Ürün, nota, yazı ya da yardım arayın') }}"><x-button variant="tertiary" size="sm" class="search-palette__close" command="close" commandfor="search-palette">{{ __('Vazgeç') }}</x-button><button type="submit" hidden>{{ __('Ara') }}</button></div>
    <fieldset class="search-palette__scopes">
      <legend class="visually-hidden">{{ __('Arama Kapsamı') }}</legend>
      @foreach ($scopes as $value => $label)<label class="chip"><input type="radio" name="scope" value="{{ $value }}"{{ $value === 'all' ? ' checked' : '' }} data-search-scope>{{ $label }}</label>@endforeach{{ "\n" }}    </fieldset>
  </form>
  <div class="search-palette__body">
    <div class="search-palette__list" id="sp-list" role="listbox" aria-label="{{ __('Öneriler') }}" data-search-results>
@if ($popular)
      <div role="group" aria-labelledby="sp-g-popular">
        <p class="search-palette__group" id="sp-g-popular" role="none">{{ __('Popüler Aramalar') }}</p>
@foreach (array_values($popular) as $query)
        <div class="search-option" role="option" id="sp-popular-{{ $loop->index }}" aria-selected="false" data-query="{{ __($query) }}"><x-icon name="search" class="search-option__icon" /><span class="search-option__title">{{ __($query) }}</span></div>
@endforeach
      </div>
@endif
@if ($shortcuts)
      <div role="group" aria-labelledby="sp-g-links">
        <p class="search-palette__group" id="sp-g-links" role="none">{{ __('Kısayollar') }}</p>
@foreach (array_values($shortcuts) as $shortcut)
        <div class="search-option" role="option" id="sp-link-{{ $loop->index }}" aria-selected="false" data-href="{{ $shortcut['href'] }}"><x-icon :name="$shortcut['icon']" class="search-option__icon" /><span class="search-option__title">{{ $shortcut['label'] }}</span></div>
@endforeach
      </div>
@endif
    </div>
  </div>
  <div class="search-palette__footer" aria-hidden="true"><span>{{ tagged(__('<0></0><1></1> gezin'), ['<kbd>↑', '<kbd>↓']) }}</span><span>{{ tagged(__('<0></0> aç'), ['<kbd>↵']) }}</span><span>{{ tagged(__('<0>esc</0> kapat'), ['<kbd>']) }}</span></div>
  <p class="visually-hidden" role="status" data-search-status></p>
</dialog>
