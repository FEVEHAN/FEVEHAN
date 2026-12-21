<?php

namespace App\Domain\Auth;

use App\Enums\SubscriptionStatus;
use App\Events\AccountDeleted;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hesabı Sil (pages_member.delete_account; decision 0102): the account
 * closes at once (signed out everywhere, subscriptions paused so no
 * shipment goes out) and is erased GRACE_DAYS later; signing in meanwhile
 * cancels the deletion. Erasing keeps what the law keeps: orders and
 * invoices stay ten years without the account (orders.user_id becomes
 * null), reviews stay as “Silinmiş kullanıcı”. Addresses, saved cards,
 * points, coupons, the wishlist and the preferences go with the account.
 * The account-deleted e-mail goes out then (AccountDeleted).
 */
final class AccountDeletion
{
    public const GRACE_DAYS = 30;

    /** The name a review keeps once its author's account is erased. */
    public const DELETED_AUTHOR = 'Silinmiş kullanıcı';

    public function __construct(private AccountSessions $sessions) {}

    public function close(User $user, ?string $reason = null, ?string $note = null): void
    {
        DB::transaction(function () use ($user, $reason, $note): void {
            $user->forceFill([
                'deletion_requested_at' => now(),
                'deletion_reason' => $reason,
                'deletion_note' => filled($note) ? mb_substr(trim((string) $note), 0, 500) : null,
            ])->save();

            $user->subscriptions()
                ->where('status', SubscriptionStatus::Active)
                ->update(['status' => SubscriptionStatus::Paused]);
        });

        $this->sessions->endAll($user);
    }

    /** Signing in within the grace period keeps the account. */
    public function cancel(User $user): void
    {
        $user->forceFill([
            'deletion_requested_at' => null,
            'deletion_reason' => null,
            'deletion_note' => null,
        ])->save();
    }

    /** The day the account is erased. */
    public static function erasesOn(User $user): ?CarbonInterface
    {
        return $user->deletion_requested_at?->copy()->addDays(self::GRACE_DAYS);
    }

    /** Erases the accounts whose grace period is over; returns how many. */
    public function purgeDue(): int
    {
        $count = 0;

        User::query()
            ->deletionDue(now()->subDays(self::GRACE_DAYS))
            ->each(function (User $user) use (&$count): void {
                $this->erase($user);
                $count++;
            });

        return $count;
    }

    public function erase(User $user): void
    {
        $email = (string) $user->email;
        $firstName = (string) $user->first_name;
        $locale = (string) ($user->locale ?: 'tr');

        $paths = $user->dataExports()->whereNotNull('path')->pluck('path')->all();

        DB::transaction(function () use ($user): void {
            $user->reviews()->update(['author_name' => self::DELETED_AUTHOR]);
            $user->subscriptions()
                ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Paused])
                ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);
            $user->delete();
        });

        Storage::disk(DataExports::DISK)->delete($paths);
        $this->sessions->endAll($user);

        AccountDeleted::dispatch($email, $firstName, $locale);
    }
}
