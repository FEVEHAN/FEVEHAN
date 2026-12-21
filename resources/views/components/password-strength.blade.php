{{-- ui.password_strength: the strength line under a new password, shown once the customer types (enhance.js); length first, no forced symbols. The server rule is Password::min(8)->uncompromised(). --}}
@use('App\View\Components\Support\Attributes')
@props([
    'for',
])
<div class="{{ Attributes::classes($attributes, ['password-strength', 'js-only']) }}" data-password-strength="{{ $for }}" hidden{{ Attributes::tail($attributes->except('class')) }}><span class="password-strength__bar" aria-hidden="true"><i></i><i></i><i></i></span><span class="password-strength__text" aria-live="polite" data-password-strength-text></span></div>