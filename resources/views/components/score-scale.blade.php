{{--
    0 to 10 in one tap (pages_account.score_scale, the NPS question): radio
    chips, the meaning of both ends under them. value: the number the
    e-mail's link carried; id: the prefix; error: the field's message.
--}}@props([
    'name' => 'score',
    'value' => null,
    'id' => 'nps',
    'error' => null,
])
<fieldset {{ $attributes->class(['fieldset']) }}><legend class="fieldset__legend">{{ __('Bizi bir arkadaşınıza önerme olasılığınız nedir?') }}</legend><ul class="chip-list" role="list" aria-describedby="{{ $id }}-ends">@foreach (range(0, 10) as $number)<li><label class="chip"><input type="radio" name="{{ $name }}" value="{{ $number }}" @checked((string) $value === (string) $number) required>{{ $number }}</label></li>@endforeach</ul><p class="text-sm text-secondary" id="{{ $id }}-ends">{{ __('0: Hiç önermem. 10: Kesinlikle öneririm.') }}</p>@if (filled($error))<p class="field__error"><x-icon name="alert" size="sm" />{{ $error }}</p>@endif</fieldset>
