{{--
    The scent finder's form and profile (pages_shop.py › scent_finder; the
    component's class says how it works). $questions: Questions::all();
    $chosen: name → the chosen option or null; $total: 5.
--}}
<div class="container">
  <div class="split">
    <form class="quiz" action="{{ route('scent-finder-result') }}" data-steps>
      <div class="quiz__progress js-only"><span data-steps-status aria-live="polite">{{ __('Soru :n / :total', ['n' => $step, 'total' => $total]) }}</span><progress class="progress__bar" max="{{ $total }}" value="{{ $step }}" aria-label="{{ __('İlerleme') }}" data-steps-progress>{{ $step }} / {{ $total }}</progress></div>
@foreach ($questions as $question)
@php
    $n = $loop->iteration;
    $answer = $chosen[$question['name']] ?? null;
@endphp
      <fieldset class="quiz__step stack stack--md" id="step-{{ $n }}" data-step="{{ $n }}" aria-describedby="step-{{ $n }}-help">
        <legend class="quiz__question"><span class="quiz__count">{{ __('Soru :n / :total', ['n' => $n, 'total' => $total]) }}</span><span class="title-md">{{ $question['question'] }}</span></legend>
        <p class="text-secondary" id="step-{{ $n }}-help">{{ $question['help'] }}</p>
        <div @class(['quiz__options', 'quiz__options--3' => $question['columns'] === 3])>@foreach ($question['options'] as $option)<label class="quiz-option"><input class="quiz-option__input" type="radio" name="{{ $question['name'] }}" value="{{ $option['value'] }}" required data-effect="{{ $option['effect'] }}"{{ $answer !== null && $answer['value'] === $option['value'] ? new \Illuminate\Support\HtmlString(' checked') : '' }}><span class="quiz-option__body">@if (isset($option['icon']))<x-icon :name="$option['icon']" />@elseif (isset($option['swatch']))<span class="quiz-option__swatch swatch--{{ $option['swatch'] }}" aria-hidden="true"></span>@elseif (isset($option['level']))<span class="meter" data-level="{{ $option['level'] }}" aria-hidden="true"><span class="meter__track"><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span><span class="meter__segment"></span></span></span>@endif<span class="quiz-option__title">{{ $option['title'] }}</span><span class="quiz-option__text">{{ $option['text'] }}</span></span></label>@endforeach</div>
@if ($answer !== null)
        <p class="status status--success" data-steps-effect aria-live="polite">{{ $answer['effect'] }}</p>
@else
        <p class="status status--success" data-steps-effect aria-live="polite" hidden></p>
@endif
      </fieldset>
@endforeach
      <p class="field__message field__message--error" data-steps-error role="alert" hidden>{{ __('Devam etmek için bir seçenek seçin.') }}</p>
      <div class="quiz__actions"><x-button class="js-only" icon-start="arrow-left" data-steps-back hidden>{{ __('Geri') }}</x-button><x-button variant="primary" class="js-only" icon-end="arrow-right" data-steps-next>{{ __('Devam Et') }}</x-button><x-button variant="primary" type="submit" icon-end="arrow-right" data-steps-submit>{{ __('Sonucu Göster') }}</x-button></div>
    </form>
    <aside class="card stack stack--md" aria-labelledby="qf-profile">
      <div class="stack stack--xs">
        <h2 class="title-sm" id="qf-profile">{{ __('Koku Profiliniz') }}</h2>
        <p class="text-sm text-secondary">{{ __('Yanıtladıkça dolar; bir satıra dokunup o soruya dönebilirsiniz.') }}</p>
      </div>
      <ol class="quiz-summary" role="list" data-steps-summary>
@foreach ($questions as $question)
@php($answer = $chosen[$question['name']] ?? null)
        <li class="quiz-summary__item"{{ $answer !== null ? new \Illuminate\Support\HtmlString(' data-done') : '' }}><a class="quiz-summary__link" href="#step-{{ $loop->iteration }}"><span class="quiz-summary__mark" aria-hidden="true"><span class="quiz-summary__number">{{ $loop->iteration }}</span><x-icon name="check" size="sm" /></span><span class="quiz-summary__text"><span class="quiz-summary__label">{{ \App\Domain\ScentFinder\Questions::label($question['name']) }}</span><span class="quiz-summary__value" data-summary-value>{{ $answer['title'] ?? __('Henüz seçilmedi') }}</span></span></a></li>
@endforeach
      </ol>
      <p class="text-sm text-secondary">{{ __('Sonuçta size en uygun üç koku nedenleriyle gelir; siparişinize ikisini deneme boyu olarak ücretsiz ekleyebilirsiniz.') }}</p>
    </aside>
  </div>
</div>
