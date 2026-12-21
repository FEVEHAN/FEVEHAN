{{--
    The courier's delivery photo under a delivered timeline: where the parcel
    was left. The carrier's webhook writes the photo's address to
    shipments.proof_url and the line under it (where, to whom, when) to
    proof_caption; no photo, no block.
--}}@props([
    'shipment' => null,
    'image' => null,
    'caption' => null,
    'label' => null,
])
@php
    $image ??= data_get($shipment, 'proof_url');
    $caption ??= data_get($shipment, 'proof_caption');
    $label ??= data_get($shipment, 'proof_label') ?? __('Teslimat fotoğrafı');
@endphp
@if (filled($image))
<figure {{ $attributes->class(['delivery-proof']) }}><x-media :image="$image" :alt="$label" ratio="3x2" shape="box" tone="clay" /><figcaption class="delivery-proof__caption"><x-icon name="camera" size="sm" /><span>{{ $caption }}</span></figcaption></figure>@endif