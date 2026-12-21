{{-- ui.field: label, hint, control and messages together. The control is the slot (x-select, x-textarea, x-input-group, x-phone-input, x-date-input, x-file-input …, its id the field's id) or, when the slot is empty, an x-input that takes every attribute but class. The error comes from $errors unless given; required is read from the control too (required, data-required-if); the label floats in text inputs, text areas and selects (decision 0107). --}}
@props([
    'label',
    'name' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'placeholder' => null,
    'hint' => null,
    'tip' => null,
    'error' => null,
    'required' => false,
    'optional' => false,
    'counter' => null,
    'suggestion' => null,
    'success' => null,
])
@php
    $id ??= \App\View\Components\Support\FormMarkup::id($name);
    if (blank($id)) {
        throw new \InvalidArgumentException('<x-field> needs a name or an id.');
    }
    $error ??= \App\View\Components\Support\FormMarkup::error($name, $errors ?? null);
    $notes = array_keys(array_filter(['tip' => $tip, 'hint' => $hint, 'error' => $error, 'success' => $success, 'suggestion' => $suggestion, 'counter' => $counter], 'filled'));
    $control = $slot->isEmpty() ? null : (string) $slot;
    // With a control in the slot the other attributes (wire:key, data-*) stay on the field itself.
    $rootAttributes = $control === null ? $attributes->only('class') : $attributes;
@endphp
@if ($control === null)
@php ob_start(); @endphp
<x-input :id="$id" :name="$name" :type="$type" :value="$value" :placeholder="$placeholder" :required="$required" {{ $attributes->except('class') }} />
@php $control = ob_get_clean(); @endphp
@endif
@php
    $control = \App\View\Components\Support\FieldControl::make($control, $id)
        ->describedBy(array_map(fn (string $note): string => "{$id}-{$note}", $notes), filled($error));
    $required = $required || $control->isRequired();
    $float = $control->canFloat();
    $control = $float ? $control->withEmptyPlaceholder() : $control;
    $labelled = $float || filled($tip);
    ob_start();
@endphp
<label class="field__label" for="{{ $id }}"@if ($labelled) id="{{ $id }}-label"@endif>{{ $label }}@if ($required) <span class="field__required" aria-hidden="true">*</span>@endif
@if ($optional) <span class="field__optional">{{ __('(isteğe bağlı)') }}</span>@endif</label>@php
    $labelHtml = new \Illuminate\Support\HtmlString(trim(ob_get_clean()));
@endphp
@if ($float)
<div {{ \App\View\Components\Support\Attributes::root($rootAttributes, ['field', 'field--float']) }}><div class="field__box">@if ($control->isGrouped()){{ $control->withBefore($labelHtml) }}@else{{ $labelHtml }}{{ $control }}@endif
@if (filled($tip))<x-toggletip :id="$id.'-tip'" :for="$id.'-label'">{{ $tip }}</x-toggletip>
@endif
</div>@if (filled($hint))<span class="field__hint" id="{{ $id }}-hint">{{ $hint }}</span>@endif
@else
<div {{ \App\View\Components\Support\Attributes::root($rootAttributes, ['field']) }}>@if (filled($tip))<div class="field__head">{{ $labelHtml }}<x-toggletip :id="$id.'-tip'" :for="$id.'-label'">{{ $tip }}</x-toggletip></div>@else{{ $labelHtml }}@endif
@if (filled($hint))<span class="field__hint" id="{{ $id }}-hint">{{ $hint }}</span>@endif
{{ $control }}@endif
@if (filled($error))<span class="field__message field__message--error" id="{{ $id }}-error"><x-icon name="alert" />{{ $error }}</span>@endif
@if (filled($success))<span class="field__message field__message--success" id="{{ $id }}-success" role="status"><x-icon name="success" />{{ $success }}</span>@endif
@if (filled($suggestion))<span class="field__suggestion" id="{{ $id }}-suggestion">{{ $suggestion }}</span>@endif
@if (filled($counter))<span class="field__counter" id="{{ $id }}-counter">{{ $counter }}</span>@endif
</div>