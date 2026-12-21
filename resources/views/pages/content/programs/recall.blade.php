{{--
    One safety notice (design-system/src/pages_services.py › recalls): the
    title with its state, what, the risk and what was done, then its
    timeline. notice: RecallsPage's notice; badge: [variant, text].
--}}
<article class="card stack stack--md" aria-labelledby="{{ $notice['id'] }}"><div class="cluster cluster--between"><h3 class="title-sm" id="{{ $notice['id'] }}">{{ $notice['title'] }}</h3><x-badge :variant="$badge[0]">{{ $badge[1] }}</x-badge></div><x-kv :items="$notice['facts']" />@if ($notice['timeline'] !== [])<x-timeline :items="$notice['timeline']" stack />@endif</article>
