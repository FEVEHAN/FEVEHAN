<?php

namespace App\Models;

use App\Enums\PaymentRefundStatus;
use Database\Factories\PaymentRefundFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money going back to a payment (kuruş). A card payment's refund is sent
 * by its provider (App\Domain\Payments\PaymentRefunds), a transfer or
 * cash on delivery by the team, who marks it as sent. parts: what the
 * provider gave back of each basket item, so the next refund knows what is
 * left on them.
 */
#[Fillable(['payment_id', 'return_id', 'amount', 'status', 'reference', 'parts', 'error', 'attempts', 'user_id', 'completed_at'])]
class PaymentRefund extends Model
{
    /** @use HasFactory<PaymentRefundFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'pending',
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PaymentRefundStatus::class,
            'parts' => 'array',
            'attempts' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** The return the money is for; null for a cancellation or a refund the team made by hand. @return BelongsTo<ReturnRequest, $this> */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_id');
    }

    /** Who marked it as sent. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Why it was not sent, for the team: the provider's own words, or ours (RefundResult) in the reader's language. */
    public function errorText(): ?string
    {
        return filled($this->error) ? __($this->error) : null;
    }

    /** The provider sends it itself when asked; otherwise the team makes the transfer. */
    public function isAutomatic(): bool
    {
        return $this->payment?->isAutomatic() ?? false;
    }

    /**
     * Money the customer still waits for.
     *
     * @param  Builder<PaymentRefund>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [PaymentRefundStatus::Pending->value, PaymentRefundStatus::Failed->value]);
    }
}
