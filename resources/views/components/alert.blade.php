{{-- ui.alert: a message on the page (info, success, warning, danger, neutral); the icon follows the kind. role: alert for an error that just happened, status for news, none for a message already on the page when it loads. With actions the title and text sit in alert__main and the button goes right once the alert is 30rem wide (decisions 0104, 0118). close: the Close button. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'kind',
    'title' => null,
    'role' => null,
    'close' => false,
])
@php
    $alertIcon = ['info' => 'info', 'success' => 'success', 'warning' => 'alert', 'danger' => 'alert', 'neutral' => 'info'][$kind] ?? 'info';
    $hasActions = isset($actions) && $actions->isNotEmpty();
    ob_start();
@endphp
@if (filled($title))<strong class="alert__title">{{ $title }}</strong>@endif
@if ($slot->isNotEmpty())<span>{{ $slot }}</span>@endif
@php
    $message = new \Illuminate\Support\HtmlString(ob_get_clean());
@endphp
<div class="{{ Attributes::classes($attributes, ['alert', "alert--{$kind}"]) }}"{{ Attributes::of(['role' => filled($role) ? $role : null]) }}{{ Attributes::tail($attributes->except('class')) }}><x-icon :name="$alertIcon" class="alert__icon" /><div class="alert__body">@if ($hasActions)<div class="alert__main">{{ $message }}</div><div {{ Attributes::root($actions->attributes, ['alert__actions']) }}>{{ $actions }}</div>@else{{ $message }}@endif
</div>@if ($close)<x-icon-button icon="close" :label="__('Kapat')" class="alert__close icon-button--sm" />@endif
</div>