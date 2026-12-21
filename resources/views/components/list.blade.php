@props(['rows', 'boxed' => true, 'label' => null])
@php
    /*
     * List rows (ui.py › list_rows). Each row: label, href, meta, end, icon,
     * current, danger, disabled, post. An action with side effects (log out)
     * is a post form (post: true), never a GET link, so prefetching or a
     * crawler cannot trigger it.
     */
@endphp
<ul {{ $attributes->merge(array_filter(['class' => $boxed ? 'list list--boxed' : 'list', 'role' => 'list', 'aria-label' => $label])) }}>
@foreach ($rows as $row)
@php($rowClass = ($row['danger'] ?? false) ? 'list__row list__row--danger' : 'list__row')
@if ($row['post'] ?? false)
  <li class="list__item"><form action="{{ $row['href'] }}" method="post">@csrf<button class="{{ $rowClass }}" type="submit">@isset($row['icon'])<x-icon :name="$row['icon']" />@endisset<span class="list__text"><span>{{ $row['label'] }}</span>@if (filled($row['meta'] ?? null))<span class="list__meta">{{ $row['meta'] }}</span>@endif</span>@if (filled($row['end'] ?? null))<span class="list__end">{{ $row['end'] }}</span>@endif</button></form></li>
@elseif ($row['disabled'] ?? false)
  <li class="list__item"><a class="{{ $rowClass }}" role="link" aria-disabled="true">@isset($row['icon'])<x-icon :name="$row['icon']" />@endisset<span class="list__text"><span>{{ $row['label'] }}</span>@if (filled($row['meta'] ?? null))<span class="list__meta">{{ $row['meta'] }}</span>@endif</span>@if (filled($row['end'] ?? null))<span class="list__end">{{ $row['end'] }}</span>@endif</a></li>
@else
  <li class="list__item"><a class="{{ $rowClass }}" href="{{ $row['href'] }}"@if ($row['current'] ?? false) aria-current="page"@endif>@isset($row['icon'])<x-icon :name="$row['icon']" />@endisset<span class="list__text"><span>{{ $row['label'] }}</span>@if (filled($row['meta'] ?? null))<span class="list__meta">{{ $row['meta'] }}</span>@endif</span>@if (filled($row['end'] ?? null))<span class="list__end">{{ $row['end'] }}</span>@endif</a></li>
@endif
@endforeach
</ul>
