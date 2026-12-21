<?php

namespace App\Mail\Concerns;

use App\Mail\Support\MailText;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Str;

/**
 * What the shipping e-mails say about a parcel (shipped, partial-shipment,
 * shipping-delayed, out-for-delivery, delivery-failed): the carrier, the
 * tracking number, the estimate and the public tracking page.
 */
trait DescribesShipment
{
    /** The parcel the e-mail is about: the one given, else the order's latest. */
    protected function parcel(Order $order, ?Shipment $shipment = null): ?Shipment
    {
        return $shipment ?? $order->latestShipment;
    }

    /** "Yurtiçi Kargo", or an empty string before a carrier is known. */
    protected function carrierText(Order $order, ?Shipment $shipment = null): string
    {
        $parcel = $this->parcel($order, $shipment);

        return (string) ($parcel !== null && filled($parcel->carrier) ? $parcel->carrier_name : $order->carrier_name);
    }

    protected function trackingText(Order $order, ?Shipment $shipment = null): string
    {
        return (string) ($this->parcel($order, $shipment)?->tracking_number ?? $order->tracking_number);
    }

    /** "17–18 Aralık": the order's delivery estimate, empty when there is none. */
    protected function estimateText(Order $order): string
    {
        return MailText::dayRange($order->estimated_delivery_from, $order->estimated_delivery_to);
    }

    /** The public tracking page with the order filled in (/siparis-takip/?order_number=ord-…). */
    protected function trackingUrl(string $number): string
    {
        return route('order-tracking', ['order_number' => Str::lower($number)]);
    }

    /**
     * The carrier's dative ending as Turkish writes a company name ending
     * in a common noun: "Yurtiçi Kargoya" (no apostrophe); none in English.
     */
    protected static function carrierDative(string $carrier): string
    {
        return ltrim(tr_suffix($carrier, 'dative'), '’');
    }

    /**
     * Label / value rows without the ones that have no value.
     *
     * @param  array<int, array{0: string, 1: mixed}>  $rows
     * @return list<array{0: string, 1: mixed}>
     */
    protected static function filledRows(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row): bool => filled($row[1])));
    }
}
