<?php

namespace App\Filament\Resources\ContactRequests\Support;

use App\Enums\RequestStatus;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the inbox resources share: links to the records a message talks
 * about (the customer, the order, the return) when the panel has their
 * resource and the user may open it, and the status and date filters.
 */
final class InboxLinks
{
    /** Resources other parts of the panel own; linked only when they exist. */
    public const CUSTOMER_RESOURCE = 'App\\Filament\\Resources\\Customers\\CustomerResource';

    public const ORDER_RESOURCE = 'App\\Filament\\Resources\\Orders\\OrderResource';

    public const RETURN_RESOURCE = 'App\\Filament\\Resources\\ReturnRequests\\ReturnRequestResource';

    public static function customer(?User $user): ?string
    {
        if ($user === null || $user->is_admin) {
            return null;
        }

        return self::recordUrl(self::CUSTOMER_RESOURCE, $user);
    }

    /** The order with this number (ORD-2026-000318, any case), when it exists. */
    public static function order(?string $number): ?string
    {
        if (blank($number)) {
            return null;
        }

        $order = Order::query()->where('number', strtoupper(trim($number)))->first();

        return $order === null ? null : self::recordUrl(self::ORDER_RESOURCE, $order);
    }

    /** The return with this number (IAD-2026-000045), when it exists. */
    public static function returnRequest(?string $number): ?string
    {
        if (blank($number)) {
            return null;
        }

        $return = ReturnRequest::query()->where('number', strtoupper(trim($number)))->first();

        return $return === null ? null : self::recordUrl(self::RETURN_RESOURCE, $return);
    }

    /** Status (several), open ones by default: the inbox shows what still needs an answer. */
    public static function statusFilter(): SelectFilter
    {
        return SelectFilter::make('status')
            ->label(__('Durum'))
            ->options(RequestStatus::class)
            ->multiple()
            ->default([RequestStatus::Received->value, RequestStatus::InProgress->value]);
    }

    /** Received between two days (either may be empty). */
    public static function dateFilter(string $column = 'created_at'): Filter
    {
        return Filter::make('received_between')
            ->label(__('Tarih Aralığı'))
            ->schema([
                DatePicker::make('from')
                    ->label(__('Başlangıç Tarihi'))
                    ->native(false)
                    ->displayFormat('d.m.Y'),
                DatePicker::make('until')
                    ->label(__('Bitiş Tarihi'))
                    ->native(false)
                    ->displayFormat('d.m.Y'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate($column, '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate($column, '<=', $date)))
            ->indicateUsing(function (array $data): array {
                $indicators = [];

                if (filled($data['from'] ?? null)) {
                    $indicators[] = Indicator::make(__('Başlangıç: :date', ['date' => date_text($data['from'])]))->removeField('from');
                }

                if (filled($data['until'] ?? null)) {
                    $indicators[] = Indicator::make(__('Bitiş: :date', ['date' => date_text($data['until'])]))->removeField('until');
                }

                return $indicators;
            });
    }

    /** @param  class-string<resource>  $resource */
    private static function recordUrl(string $resource, User|Order|ReturnRequest $record): ?string
    {
        if (! class_exists($resource) || ! $resource::hasPage('view') || ! $resource::canView($record)) {
            return null;
        }

        return $resource::getUrl('view', ['record' => $record]);
    }
}
