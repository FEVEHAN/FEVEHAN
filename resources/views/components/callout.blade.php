{{--
    A short box inside long text: tip, note or warning (safety); named by its
    title. The default slot: one or two sentences in <p>.
--}}@props([
    'kind',
    'title',
])
<aside {{ $attributes->class(['callout', 'callout--'.$kind]) }} aria-label="{{ $title }}"><x-icon :name="['tip' => 'sparkle', 'note' => 'info', 'warning' => 'alert'][$kind]" class="callout__icon" /><div class="callout__body"><p class="callout__title">{{ $title }}</p>{{ $slot }}</div></aside>