@extends('mail.layouts.email')
@use('Illuminate\Support\HtmlString')

@section('body')
<x-mail.heading>{{ __('Artık :tier Üyesiniz', ['tier' => $tierName]) }}</x-mail.heading>
<x-mail.paragraph>{{ __('Son :months aydaki alışverişiniz :amount’yi geçti; üyeliğiniz bugünden itibaren :tier.', ['months' => $months, 'amount' => $threshold, 'tier' => $tierName]) }}</x-mail.paragraph>
<x-mail.box>{{ new HtmlString('<strong>'.e(__(':tier Üyelikle', ['tier' => $tierName])).'</strong><br>'.implode('<br>', array_map(fn (string $perk): string => e($perk), $perks))) }}</x-mail.box>
<x-mail.button :href="route('loyalty-program')">{{ __('Üyelik Seviyeleri') }}</x-mail.button>
@if ($validDate)
<x-mail.paragraph muted small>{{ __(':tier üyeliğiniz :date:suffix kadar geçerli; sonra seviyeniz son :months aydaki alışverişinize göre yeniden belirlenir.', ['tier' => $tierName, 'date' => $validDate, 'suffix' => $validSuffix, 'months' => $months]) }}</x-mail.paragraph>
@endif
@endsection
