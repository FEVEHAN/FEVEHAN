<?php

namespace App\Livewire;

use App\Domain\ScentFinder\Questions;
use App\Domain\ScentFinder\ScentFinder as Finder;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The scent finder's form and the profile beside it (35-component-api.md ›
 * Quiz; pages_shop.py › scent_finder; decision 0119): <livewire:scent-finder
 * :answers="…" />. One form, five questions (fieldset.quiz__step[data-step]);
 * the form's steps, the effect line under each question and the profile's
 * rows are enhance.js's (form[data-steps], mountSteps). Without JavaScript
 * every question is on the page, in order, with one “Sonucu Göster”: the
 * form is a plain GET to the result page, so it works the same with or
 * without Livewire's script.
 *
 * answers: the answers already given (the address's ?room=living&…, as the
 * result page's “Değiştir” links send them back): the server checks them,
 * writes their effect and fills their profile rows, so the page is right
 * before any script runs. Unknown codes are dropped. step: the question
 * the progress line starts on (1–5).
 */
class ScentFinder extends Component
{
    /** @var array<string, string> */
    #[Locked]
    public array $answers = [];

    #[Locked]
    public int $step = 1;

    /** @param  array<string, mixed>  $answers */
    public function mount(array $answers = [], int $step = 1): void
    {
        $this->answers = app(Finder::class)->answers($answers)->query();
        $this->step = max(1, min(count(Questions::NAMES), $step));
    }

    public function render(): View
    {
        $questions = Questions::all(app(Finder::class)->families());
        $chosen = [];

        foreach ($questions as $question) {
            $value = $this->answers[$question['name']] ?? null;
            $chosen[$question['name']] = collect($question['options'])->firstWhere('value', $value);
        }

        return view('livewire.scent-finder', [
            'questions' => $questions,
            'chosen' => $chosen,
            'total' => count($questions),
        ]);
    }
}
