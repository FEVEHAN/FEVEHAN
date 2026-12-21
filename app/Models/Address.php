<?php

namespace App\Models;

use App\Enums\BillingType;
use Database\Factories\AddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An address-book entry: delivery address and, with billing_type, the
 * invoice details (T.C. kimlik no. for a person, tax office and number for
 * a company). The screen shows it in two lines (lines()).
 */
#[Fillable([
    'user_id', 'title', 'first_name', 'last_name', 'phone', 'phone_country', 'city_id', 'district_id', 'place_id',
    'line', 'postal_code', 'delivery_note', 'billing_type', 'national_id', 'company', 'tax_office', 'tax_number',
    'e_invoice', 'is_default', 'is_billing_default',
])]
class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'billing_type' => BillingType::class,
            'e_invoice' => 'boolean',
            'is_default' => 'boolean',
            'is_billing_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * The two lines on screen (data.py › ADDRESSES):
     * "Caferağa Mah. Moda Cad. No.: 12 D.: 4", "Kadıköy / İstanbul".
     *
     * @return array{0: string, 1: string}
     */
    public function lines(): array
    {
        $place = $this->place?->label();

        return [
            trim(($place !== null ? $place.' ' : '').$this->line),
            trim(($this->district?->name ?? '').' / '.($this->city?->name ?? ''), ' /'),
        ];
    }

    /** The snapshot an order keeps (orders.shipping_address, billing_address). */
    public function toSnapshot(): array
    {
        return [
            'title' => $this->title,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'phone' => $this->phone,
            'phone_country' => $this->phone_country,
            'city_id' => $this->city_id,
            'city' => $this->city?->name,
            'district_id' => $this->district_id,
            'district' => $this->district?->name,
            'place_id' => $this->place_id,
            'place' => $this->place?->name,
            'line' => $this->line,
            'postal_code' => $this->postal_code,
            'delivery_note' => $this->delivery_note,
            'lines' => $this->lines(),
            'billing_type' => $this->billing_type?->value,
            'national_id' => $this->national_id,
            'company' => $this->company,
            'tax_office' => $this->tax_office,
            'tax_number' => $this->tax_number,
            'e_invoice' => $this->e_invoice,
        ];
    }
}
