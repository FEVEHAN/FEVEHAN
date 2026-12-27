<?php

namespace App\Domain\Shipping;

use App\Models\Shipment;
use Illuminate\Support\Facades\Storage;

/**
 * The parcel label the team prints: sender, receiver, the parcel's items
 * and the Code 128 barcode of the carrier's number. Kept as a private file
 * (shipments.label holds its path) and downloaded from the order page.
 */
class ParcelLabel
{
    public function render(Shipment $shipment, ?string $barcode = null): string
    {
        $shipment->loadMissing(['order.items']);
        $order = $shipment->order;
        $to = (array) $order->shipping_address;
        $from = (array) config('shop.company');
        $barcode = $barcode ?: $shipment->tracking_number;
        $items = collect($shipment->parcel_items ?: $order->items->map(fn ($item): array => ['order_item_id' => $item->getKey(), 'quantity' => $item->quantity])->all())
            ->map(fn (array $line): string => (int) $line['quantity'].' × '.($order->items->firstWhere('id', $line['order_item_id'])?->name ?? ''))
            ->implode('<br>');

        return '<!DOCTYPE html><html lang="'.e(app()->getLocale()).'"><head><meta charset="utf-8"><title>'.e($shipment->tracking_number).'</title>'
            .'<style>@page{size:100mm 150mm;margin:4mm}'
            .'body{font:400 12px/16px system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue","Noto Sans",Arial,sans-serif;margin:0;color:#000}'
            .'.label{border:1px solid #000;padding:3mm}h1{font-size:15px;line-height:20px;font-weight:600;margin:0 0 2mm}h2{font-size:12px;line-height:16px;font-weight:600;margin:3mm 0 1mm}strong{font-weight:600}'
            .'.barcode{height:22mm;margin:4mm 0 1mm}.barcode svg{width:100%;height:100%}'
            .'.number{font:600 17px/24px ui-monospace,"SF Mono",SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;text-align:center}</style></head><body>'
            .'<div class="label"><h1>'.e((string) config("shop.carriers.{$shipment->carrier}", $shipment->carrier)).'</h1>'
            .'<h2>'.e(__('Alıcı')).'</h2><div><strong>'.e(trim(($to['first_name'] ?? '').' '.($to['last_name'] ?? ''))).'</strong><br>'
            .e(implode(', ', array_filter((array) ($to['lines'] ?? [])))).'<br>'.e((string) ($to['phone'] ?? '')).'</div>'
            .'<h2>'.e(__('Gönderen')).'</h2><div>'.e((string) ($from['legal'] ?? '')).'<br>'.e((string) ($from['address'] ?? '')).'</div>'
            .'<h2>'.e(__('Sipariş')).'</h2><div>'.e($order->number).'<br>'.$items.'</div>'
            .'<div class="barcode">'.Code128::svg($barcode, 100).'</div><div class="number">'.e($barcode).'</div></div>'
            .'<script>window.addEventListener("load",function(){window.print()})</script></body></html>';
    }

    /** Writes the label to the private disk and keeps its path on the parcel. */
    public function store(Shipment $shipment, ?string $barcode = null): string
    {
        $path = 'shipping-labels/'.$shipment->order_id.'-'.$shipment->getKey().'.html';

        Storage::disk('local')->put($path, $this->render($shipment, $barcode));
        $shipment->forceFill(['label' => $path])->save();

        return $path;
    }
}
