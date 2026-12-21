{{-- ui.recovery_codes: the recovery codes of two-step verification, shown once (Güvenlik). codes: list of strings. Each code is selectable in one tap; the alert that says "never shown again" comes before the list, in the page. --}}
@props(['codes' => []])
<ul {{ $attributes->class(['recovery-codes']) }} role="list">
@foreach ($codes as $code)
  <li><code>{{ $code }}</code></li>
@endforeach
</ul>
