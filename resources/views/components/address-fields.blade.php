{{--
    Address fields (design-system/src/pages_checkout.py › address_fields, _address_fields; decision 0075):
    first and last name, then province › district › neighbourhood or village with the postal code, then the
    street line. The page lists the chosen province's districts and the chosen district's places
    (database/data/address), so the form works without JavaScript; js/modules/address.js loads the rest from
    data-address-endpoint ("provinces.json", "district/<id>.json"). prefix "ship" or "bill" groups the names
    as shipping[...] / billing[...] and keeps the autofill sections apart; any other prefix (the account's
    address form, "addr") writes plain names. required-if: required only while that rule holds
    (data-required-if; Laravel required_unless / required_if). blank: a new address, nothing filled in.
    locate: "Konumumu Kullan" above the province (default: every address but billing). title: the optional
    "Adres Başlığı" field.
--}}
@props([
    'prefix' => 'ship',
    'group' => null,
    'address' => null,
    'requiredIf' => null,
    'blank' => false,
    'locate' => null,
    'title' => false,
])
@php
    $group ??= ['ship' => 'shipping', 'bill' => 'billing'][$prefix] ?? null;
    $locate ??= $prefix !== 'bill';
    $bag = $errors ?? null;
    $key = fn (string $field): string => $group ? $group.'.'.$field : $field;
    $name = fn (string $field): string => $group ? $group.'['.$field.']' : $field;
    $ac = fn (string $token): string => $group ? $group.' '.$token : $token;
    $value = fn (string $field, string $attribute): mixed => old($key($field), $blank ? null : data_get($address, $attribute));
    $error = fn (string $field): ?string => $bag?->first($key($field)) ?: null;
    $required = $requiredIf === null;
    /* Provinces no carrier goes to are closed at checkout's delivery address only: an invoice or a saved address may be there, and with shop collection open the buyer may live there. */
    $delivery = $prefix === 'ship' && (array) config('shop.closed_cities') !== [] && \App\Domain\Orders\StorePickup::options() === [];

    $provinces = once(fn (): array => json_decode(file_get_contents(database_path('data/address/provinces.json')), true, 512, JSON_THROW_ON_ERROR));
    $cityId = (string) ($value('city_id', 'city_id') ?? '');
    $districtId = (string) ($value('district_id', 'district_id') ?? '');
    $placeId = (string) ($value('neighborhood_id', 'place_id') ?? '');
    $province = collect($provinces)->first(fn (array $row): bool => (string) $row[0] === $cityId);
    $districts = $province[2] ?? [];
    if (! collect($districts)->contains(fn (array $row): bool => (string) $row[0] === $districtId)) {
        $districtId = '';
    }
    $places = $districtId === '' ? [] : once(function () use ($districtId): array {
        $path = database_path('data/address/district/'.(int) $districtId.'.json');

        return is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
    });
    $place = collect($places)->first(fn (array $row): bool => (string) $row[0] === $placeId);
    if ($place === null) {
        $placeId = '';
    }
    $postal = $place[2] ?? '';
    $endpoint = \Illuminate\Support\Str::beforeLast(route('address.provinces', [], false), '/');
@endphp
<div class="form-row">
<x-field :label="__('Ad')" :id="$prefix.'-first'" :name="$name('first_name')" :error="$error('first_name')" :required="$required"><x-input :id="$prefix.'-first'" :name="$name('first_name')" :value="$value('first_name', 'first_name')" :autocomplete="$ac('given-name')" :required="$required" :data-required-if="$requiredIf" /></x-field>
<x-field :label="__('Soyad')" :id="$prefix.'-last'" :name="$name('last_name')" :error="$error('last_name')" :required="$required"><x-input :id="$prefix.'-last'" :name="$name('last_name')" :value="$value('last_name', 'last_name')" :autocomplete="$ac('family-name')" :required="$required" :data-required-if="$requiredIf" /></x-field>
</div>
<div {{ $attributes->class(['address']) }} data-address data-address-endpoint="{{ $endpoint }}">
@if ($locate)
<div class="address__locate js-only"><x-button size="sm" icon-start="locate" :data-address-locate="route('address.locate', [], false)" :aria-describedby="$prefix.'-locate-status'">{{ __('Konumumu Kullan') }}</x-button><span class="address__locate-status" id="{{ $prefix }}-locate-status" data-address-locate-status aria-live="polite">{{ __('İl, ilçe ve mahalleyi bulur; sokağı ve numarayı siz yazarsınız.') }}</span></div>
@endif
<div class="form-row form-row--3">
<x-field :label="__('İl')" :id="$prefix.'-city'" :name="$name('city_id')" :error="$error('city_id')" :required="$required"><select class="select" id="{{ $prefix }}-city" name="{{ $name('city_id') }}" autocomplete="{{ $ac('address-level1') }}" @if ($required) required @else data-required-if="{{ $requiredIf }}" @endif data-address-city data-combobox>
<option value="" disabled @selected($cityId === '')>{{ __('Seçin') }}</option>
@foreach ($provinces as [$id, $label])
@php($closed = $delivery && \App\Domain\Orders\DeliveryPlan::isClosed($id))
<option value="{{ $id }}" @selected((string) $id === $cityId) @disabled($closed) translate="no">{{ $closed ? __(':city (teslimat yok)', ['city' => $label]) : $label }}</option>
@endforeach
</select></x-field>
<x-field :label="__('İlçe')" :id="$prefix.'-district'" :name="$name('district_id')" :error="$error('district_id')" :required="$required"><select class="select" id="{{ $prefix }}-district" name="{{ $name('district_id') }}" autocomplete="{{ $ac('address-level2') }}" @if ($required) required @else data-required-if="{{ $requiredIf }}" @endif @disabled($districts === []) data-address-district data-combobox>
<option value="" disabled @selected($districtId === '')>{{ $cityId === '' ? __('Önce İl Seçin') : __('Seçin') }}</option>
@foreach ($districts as [$id, $label])
<option value="{{ $id }}" @selected((string) $id === $districtId) translate="no">{{ $label }}</option>
@endforeach
</select></x-field>
<x-field :label="__('Mahalle / Köy')" :id="$prefix.'-neighborhood'" :name="$name('neighborhood_id')" :error="$error('neighborhood_id')" :required="$required"><select class="select" id="{{ $prefix }}-neighborhood" name="{{ $name('neighborhood_id') }}" autocomplete="{{ $ac('address-level3') }}" @if ($required) required @else data-required-if="{{ $requiredIf }}" @endif @disabled($places === []) data-address-place data-combobox>
<option value="" disabled @selected($placeId === '')>{{ $places === [] ? __('Önce İlçe Seçin') : __('Seçin') }}</option>
@foreach ($places as [$id, $label, $code])
<option value="{{ $id }}" @selected((string) $id === $placeId) translate="no" data-postal="{{ $code }}">{{ $label }}</option>
@endforeach
</select></x-field>
</div>
<p class="address__postal" data-address-postal aria-live="polite" @if ($postal === '') hidden @endif>{{ tagged(__('Posta kodu: <0>:code</0>', ['code' => $postal]), ['<strong translate="no" data-address-postal-code>']) }}</p>
</div>
<x-field :label="__('Adres')" :id="$prefix.'-line'" :name="$name('address_line')" :hint="__('Cadde, sokak, bina ve daire numarası')" :error="$error('address_line')" :required="$required"><x-textarea :id="$prefix.'-line'" :name="$name('address_line')" :value="$value('address_line', 'line')" :rows="1" line :autocomplete="$ac('street-address')" :required="$required" :data-required-if="$requiredIf" /></x-field>
@if ($title)
<x-field :label="__('Adres Başlığı')" :id="$prefix.'-title'" :name="$name('label')" :hint="__('Örnek: Ev, İş')" :error="$error('label')" optional><x-input :id="$prefix.'-title'" :name="$name('label')" :value="$value('label', 'title')" /></x-field>
@endif
