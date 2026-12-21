<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Models\ProductTypeOption;
use Filament\Support\Contracts\HasLabel;

/**
 * What a product is; its label is the "kind" line of the product card
 * (data.py › kind: "Kokulu Mum", "Oda Kokusu" is a product's own kind_name).
 */
enum ProductType: string implements HasLabel
{
    use HasLabelOptions;

    case Candle = 'candle';
    case ReedDiffuser = 'reed_diffuser';
    case RoomSpray = 'room_spray';
    case Incense = 'incense';
    case GiftSet = 'gift_set';
    case Refill = 'refill';
    case Accessory = 'accessory';
    case GiftCard = 'gift_card';
    /** A candle jar the customer sends back to be poured again (decision 0151): a service, sent back full. */
    case JarRefill = 'jar_refill';
    /** A ticket to an event or workshop (decision 0151): delivered by e-mail with a code, nothing is shipped. */
    case EventTicket = 'event_ticket';

    public function label(?string $locale = null): string
    {
        return ProductTypeOption::builtinName($this->value, $locale ?? app()->getLocale()) ?? __($this->labelKey(), [], $locale);
    }

    /** The Turkish label, which is also its translation key. */
    public function labelKey(): string
    {
        return match ($this) {
            self::Candle => 'Kokulu Mum',
            self::ReedDiffuser => 'Çubuklu Difüzör',
            self::RoomSpray => 'Oda Spreyi',
            self::Incense => 'Tütsü',
            self::GiftSet => 'Hediye Seti',
            self::Refill => 'Difüzör Dolumu',
            self::Accessory => 'Aksesuar',
            self::GiftCard => 'Dijital Hediye Kartı',
            self::JarRefill => 'Mum Kabı Yenileme',
            self::EventTicket => 'Etkinlik Bileti',
        };
    }

    /** Burnt products: burn time and the candle safety notes apply. */
    public function burns(): bool
    {
        return in_array($this, [self::Candle, self::Incense], true);
    }

    /** Shipped products (a gift card and a ticket are sent by e-mail). */
    public function isPhysical(): bool
    {
        return ! in_array($this, [self::GiftCard, self::EventTicket], true);
    }

    /** Services: a jar poured again, a ticket. Never suggested, ranked or bought again like a product. */
    public function isService(): bool
    {
        return in_array($this, [self::JarRefill, self::EventTicket], true);
    }

    /** @return list<self> */
    public static function services(): array
    {
        return [self::JarRefill, self::EventTicket];
    }
}
