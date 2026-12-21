<?php

namespace App\Models;

use App\Support\Localization\Locales;
use Database\Factories\EventTicketFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A ticket to an event or workshop (product type event_ticket, decision
 * 0151): one row per seat bought. Created closed with the order, opened
 * and e-mailed when it is paid (ConfirmOrder::issueTickets); the page of
 * the ticket (/bilet/, signed) shows its code and QR code; at the door the
 * team checks the code in (Filament: Etkinlik Biletleri). A cancelled or
 * refunded order closes its tickets.
 *
 * @property int $id
 * @property int $order_item_id
 * @property int $product_id
 * @property string $code
 * @property string $token
 * @property ?string $holder_name
 * @property ?Carbon $issued_at
 * @property ?Carbon $checked_in_at
 * @property ?int $checked_in_by
 * @property ?Carbon $cancelled_at
 */
class EventTicket extends Model
{
    /** @use HasFactory<EventTicketFactory> */
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (EventTicket $ticket): void {
            $ticket->code = blank($ticket->code) ? static::newCode() : mb_strtoupper($ticket->code);
            $ticket->token = blank($ticket->token) ? Str::random(40) : $ticket->token;
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    /** @param  Builder<EventTicket>  $query */
    public function scopeValid(Builder $query): void
    {
        $query->whereNotNull('issued_at')->whereNull('cancelled_at');
    }

    public function isValid(): bool
    {
        return $this->issued_at !== null && $this->cancelled_at === null;
    }

    /** The ticket's own page: signed, in the given language; the link of the e-mail. */
    public function viewUrl(?string $locale = null): string
    {
        return Locales::in($locale ?? app()->getLocale(), fn (): string => URL::signedRoute('event-ticket', ['t' => $this->token]));
    }

    /** What was typed (“k7m2 9qx4”, lower case, spaces) as stored: XXXX-XXXX. */
    public static function normalizeCode(string $typed): string
    {
        $plain = mb_strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $typed));

        return strlen($plain) === 8 ? substr($plain, 0, 4).'-'.substr($plain, 4) : mb_strtoupper(trim($typed));
    }

    /** XXXX-XXXX without look-alike characters (0/O, 1/I/L). */
    public static function newCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        do {
            $code = implode('-', array_map(
                fn (): string => implode('', array_map(fn (): string => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 4))),
                range(1, 2),
            ));
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }
}
