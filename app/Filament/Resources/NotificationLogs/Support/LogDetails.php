<?php

namespace App\Filament\Resources\NotificationLogs\Support;

use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\ActivityDisplay;
use App\Mail\Support\MailCatalog;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Illuminate\Support\Str;
use Throwable;

/**
 * A notification log row as the panel reads it: the channel's name, the
 * recipient (an e-mail address, or the masked phone of an SMS), why a
 * message was skipped or failed, and the order or return it was about.
 */
final class LogDetails
{
    public const CHANNELS = [
        'mail' => 'E-posta',
        'sms' => 'SMS',
    ];

    /** Notifier's skip reasons (meta.reason). */
    public const REASONS = [
        'consent' => 'İleti izni yok',
        'preference' => 'Müşteri bu hatırlatmayı kapattı',
        'frequency' => 'Sıklık sınırı',
        'monthly' => 'Aylık bülten sınırı',
    ];

    public const META_LABELS = [
        'error' => 'Hata',
        'reason' => 'Neden',
        'send_at' => 'Planlanan Gönderim',
        'phone' => 'Telefon',
    ];

    /** The template in the panel's words ("Kargo · Kargoya Verildi"), never its code. */
    public static function template(?string $template): ?string
    {
        if ($template === null) {
            return null;
        }

        return MailCatalog::known($template) ? MailCatalog::label($template) : Str::headline($template);
    }

    /**
     * The template codes whose panel name contains the search text.
     *
     * @return list<string>
     */
    public static function templatesMatching(string $search): array
    {
        $needle = tr_lower($search);

        return array_values(array_filter(
            NotificationLog::query()->distinct()->pluck('template')->all(),
            fn (string $template): bool => str_contains(tr_lower((string) self::template($template)), $needle),
        ));
    }

    /** The event in words: the template's name and, when it is about an order or return, its number. */
    public static function event(NotificationLog $log): string
    {
        $number = NotificationLogResource::recordNumber($log);

        return self::template($log->template).($number !== null ? ' · '.$number : '');
    }

    /** @return array<string, string> */
    public static function channelOptions(): array
    {
        return array_map(fn (string $label): string => __($label), self::CHANNELS);
    }

    public static function channel(?string $channel): ?string
    {
        return isset(self::CHANNELS[$channel]) ? __(self::CHANNELS[$channel]) : $channel;
    }

    public static function recipient(NotificationLog $log): ?string
    {
        if ($log->channel === 'sms') {
            return $log->meta['phone'] ?? null;
        }

        return $log->email;
    }

    /** Why it was skipped (“İleti izni yok”) or the error it failed with. */
    public static function problem(NotificationLog $log, ?int $limit = 80): ?string
    {
        $meta = (array) $log->meta;

        if (filled($meta['error'] ?? null)) {
            return $limit === null ? (string) $meta['error'] : Str::limit((string) $meta['error'], $limit);
        }

        $reason = $meta['reason'] ?? null;

        if (! is_string($reason)) {
            return null;
        }

        return isset(self::REASONS[$reason]) ? __(self::REASONS[$reason]) : $reason;
    }

    /** @return array<string, string> */
    public static function meta(NotificationLog $log): array
    {
        $rows = [];

        foreach ((array) $log->meta as $key => $value) {
            $label = isset(self::META_LABELS[$key]) ? __(self::META_LABELS[$key]) : ActivityDisplay::field((string) $key);

            $rows[$label] = match (true) {
                $key === 'reason' && isset(self::REASONS[$value]) => __(self::REASONS[$value]),
                $key === 'send_at' && is_string($value) => self::moment($value),
                is_scalar($value) => (string) $value,
                default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            };
        }

        return $rows;
    }

    /**
     * The order or return the message was about, linked when the panel has
     * its resource and the user may open it; no query per row.
     */
    public static function relatedUrl(NotificationLog $log): ?string
    {
        $number = NotificationLogResource::recordNumber($log);

        if ($number === null) {
            return null;
        }

        /** @var class-string<resource> $resource */
        $resource = str_starts_with($number, 'IAD-') ? InboxLinks::RETURN_RESOURCE : InboxLinks::ORDER_RESOURCE;

        if (! class_exists($resource) || ! $resource::hasPage('view') || ! $resource::canViewAny()) {
            return null;
        }

        /* A message about a record that is gone has nothing to open. */
        if (! $resource::getModel()::query()->where('number', $number)->exists()) {
            return null;
        }

        return $resource::getUrl('view', ['record' => strtolower($number)]);
    }

    private static function moment(string $value): string
    {
        try {
            $moment = CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));

            return Display::dateTime($moment);
        } catch (Throwable) {
            return $value;
        }
    }
}
