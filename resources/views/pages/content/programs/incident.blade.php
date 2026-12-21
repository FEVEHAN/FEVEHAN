{{--
    One incident of the status page: its title and state, when, what
    happened and the updates, newest first. incident: App\Domain\Status\Incident.
--}}
<article class="card stack stack--md" aria-labelledby="{{ $incident->id }}"><div class="cluster cluster--between"><h3 class="title-sm" id="{{ $incident->id }}">{{ $incident->title }}</h3><x-badge :variant="$incident->state->tone()">{{ $incident->state->label() }}</x-badge></div><p class="text-sm text-secondary">{{ $incident->when() }}</p>@if ($incident->text !== '')<p>{{ $incident->text }}</p>@endif
@if ($incident->updates)
<ul class="stack stack--sm" role="list" aria-label="{{ __('Güncellemeler') }}">@foreach ($incident->updates as $update)<li class="text-sm"><time class="text-semibold" datetime="{{ $update['at']->toIso8601String() }}">{{ $incident->at($update['at']) }}</time> · {{ $update['text'] }}</li>@endforeach</ul>
@endif
</article>
