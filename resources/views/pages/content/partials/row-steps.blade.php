{{-- Numbered steps across (pages_content.py › _row_steps): steps are [title, text]. --}}
<ol class="care-list care-list--row" role="list">@foreach ($steps as [$stepTitle, $stepText])<li class="care-list__item"><div class="stack stack--xs"><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>@endforeach</ol>
