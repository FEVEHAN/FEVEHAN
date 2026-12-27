<?php

namespace App\Models;

use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasRecordNumber;
use Database\Factories\ReturnRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A return (IAD-2026-000045): the lines, refund or exchange, the drop-off
 * code at the carrier's branch. Bound by number (/hesabim/iadeler/iad-2026-000045/).
 * Codes are the return form's values: reason (disliked_scent, damaged,
 * wrong_item, changed_mind, other), return_method (drop_off, pickup),
 * refund_to (original: the card paid with; store_credit: gift card balance).
 * An order paid by transfer or at the door has no card to pay back:
 * refund_iban and refund_account_holder (encrypted, never in the activity
 * log) say where the money goes. gift_card_amount is the part of
 * refund_amount that went back to the gift card the order was paid with.
 */
#[Fillable([
    'number', 'order_id', 'user_id', 'gift_receipt_id', 'contact_name', 'contact_email', 'status', 'resolution', 'reason', 'reason_note', 'refund_amount', 'gift_card_amount', 'refund_to',
    'refund_iban', 'refund_account_holder',
    'return_method', 'return_code', 'return_code_expires_at', 'carrier', 'tracking_number', 'reject_reason',
    'received_at', 'inspect_by', 'refunded_at',
])]
#[Hidden(['refund_iban', 'refund_account_holder'])]
#[Table(name: 'returns')]
class ReturnRequest extends Model
{
    /** @use HasFactory<ReturnRequestFactory> */
    use Audited, HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'IAD';

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'requested',
        'resolution' => 'refund',
        'refund_amount' => 0,
        'gift_card_amount' => 0,
        'return_method' => 'drop_off',
    ];

    /** Reason codes and their labels (return-request form). */
    public const REASONS = [
        'disliked_scent' => 'Kokuyu Beğenmedim',
        'damaged' => 'Hasarlı Geldi',
        'wrong_item' => 'Yanlış Ürün Geldi',
        'changed_mind' => 'Vazgeçtim',
        'other' => 'Diğer',
    ];

    /** Where the money goes (refund_to). */
    public const REFUND_TO = [
        'original' => 'Kartıma İade',
        'store_credit' => 'Hediye Kartı Bakiyesi',
    ];

    /** How the parcel comes back (return_method). */
    public const RETURN_METHODS = [
        'drop_off' => 'Kargo Şubesine Teslim',
        'pickup' => 'Kapıdan Alım',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'resolution' => ReturnResolution::class,
            'refund_amount' => 'integer',
            'gift_card_amount' => 'integer',
            'refund_iban' => 'encrypted',
            'refund_account_holder' => 'encrypted',
            'return_code_expires_at' => 'date',
            'received_at' => 'datetime',
            'inspect_by' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** The gift receipt the recipient started the return from (no account, the buyer is not told). @return BelongsTo<GiftReceipt, $this> */
    public function giftReceipt(): BelongsTo
    {
        return $this->belongsTo(GiftReceipt::class);
    }

    /** Whether the gift's recipient started it: its e-mails and balance go to contact_email, not to the buyer. */
    public function isFromGiftReceipt(): bool
    {
        return $this->gift_receipt_id !== null && filled($this->contact_email);
    }

    /** Who the return's e-mails go to: the gift's recipient, else the order's customer. */
    public function recipientEmail(): string
    {
        return $this->isFromGiftReceipt() ? (string) $this->contact_email : (string) ($this->order?->email ?? $this->user?->email);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }

    /** The money it sent back to the order's payments. @return HasMany<PaymentRefund, $this> */
    public function paymentRefunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class, 'return_id');
    }

    /** The panel team's internal notes, newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }

    protected function reasonLabel(): Attribute
    {
        return Attribute::get(fn (): string => isset(self::REASONS[$this->reason]) ? __(self::REASONS[$this->reason]) : $this->reason);
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->status->label());
    }

    protected function statusTone(): Attribute
    {
        return Attribute::get(fn (): string => $this->status->tone());
    }

    /** @param  Builder<ReturnRequest>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [ReturnStatus::Requested, ReturnStatus::InTransit, ReturnStatus::Inspecting]);
    }
}
