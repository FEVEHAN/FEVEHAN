<?php

namespace App\Domain\Status;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The system status page (design-system/src/pages_services.py ›
 * system_status; decision 0097): five services with their state now and
 * thirty days of bars, the notice at the top while one is not working,
 * open and past incidents, planned maintenance.
 *
 * The panel writes the setting `status` (App\Models\Setting); every part is
 * optional, text is {"tr": …, "en": …} or a plain string, times are local
 * (config app.timezone) “Y-m-d H:i”:
 *
 *     [
 *         'saved_on' => '2026-12-16',         // the day the stored bars end with; days since carry the state
 *         'services' => [
 *             'shipping' => [                 // web, payment, shipping, notifications, support
 *                 'state' => 'warning',       // success | warning | danger
 *                 'days' => ['ok', …, 'minor'], // oldest first, up to saved_on: ok | minor | major
 *                 'uptime' => 99.4,           // percent over the 30 days
 *             ],
 *         ],
 *         'notice' => ['title' => {…}, 'text' => {…}],  // the alert while a service is not working
 *         'incidents' => [[
 *             'id' => 'inc-1', 'title' => {…}, 'text' => {…},
 *             'state' => 'monitoring',        // investigating | monitoring | resolved
 *             'started_at' => '2026-12-16 10:20', 'resolved_at' => null,
 *             'updates' => [['at' => '2026-12-16 11:40', 'text' => {…}], …],
 *         ]],
 *         'maintenance' => [[
 *             'id' => 'mt-1', 'title' => {…}, 'text' => {…},
 *             'starts_at' => '2026-12-22 03:00', 'ends_at' => '2026-12-22 04:00',
 *         ]],
 *     ]
 *
 * A service's state is the worse of the panel's and the live check's
 * (HealthChecks); without stored days every day reads “ok” but today, which
 * carries the live state. Without a stored uptime it is the share of days
 * without a problem. Resolved incidents stay listed for 30 days; maintenance
 * until it ends.
 */
class StatusBoard
{
    /** Service key => [name, what it covers] (Turkish keys; lang/en.json translates them). */
    public const SERVICES = [
        'web' => ['Web Sitesi ve Uygulama', 'Mağaza, hesap ve mobil uygulama'],
        'payment' => ['Ödeme ve 3D Secure', 'Kart, havale ve taksit'],
        'shipping' => ['Kargo Takibi', 'Kargo firmalarından gelen durum bilgisi'],
        'notifications' => ['E-posta ve SMS', 'Sipariş, kargo ve doğrulama iletileri'],
        'support' => ['Canlı Destek', 'Sohbet, WhatsApp ve telefon'],
    ];

    /** Days shown as bars, and how long a resolved incident stays listed. */
    public const DAYS = 30;

    /** @var array<string, mixed>|null */
    private ?array $setting = null;

    /** @var array<string, Health>|null */
    private ?array $live = null;

    public function __construct(private HealthChecks $checks) {}

    /**
     * The board's rows, as <x-status-board> reads them.
     *
     * @return list<array{key: string, name: string, description: string, tone: string, status: string, days: list<string>, uptime: float}>
     */
    public function services(): array
    {
        $rows = [];

        foreach (self::SERVICES as $key => [$name, $description]) {
            $health = $this->health($key);
            $days = $this->days($key, $health);

            $rows[] = [
                'key' => $key,
                'name' => __($name),
                'description' => __($description),
                'tone' => $health->value,
                'status' => $health->label(),
                'days' => $days,
                'uptime' => $this->uptime($key, $days),
            ];
        }

        return $rows;
    }

    /** A service's state now: the worse of the panel's and the live check's. */
    public function health(string $key): Health
    {
        $stored = data_get($this->setting(), "services.{$key}.state");
        $live = $this->live()[$key] ?? Health::Operational;

        return $stored === null ? $live : Health::fromStored($stored)->worst($live);
    }

    /** The worst state on the board. */
    public function overall(): Health
    {
        return array_reduce(array_keys(self::SERVICES), fn (Health $worst, string $key): Health => $worst->worst($this->health($key)), Health::Operational);
    }

    /**
     * The alert at the top while a service is not working: the panel's
     * words, else a title by the worst state and the services it touches.
     *
     * @return array{kind: string, title: string, text: string}|null
     */
    public function notice(): ?array
    {
        $overall = $this->overall();

        if ($overall === Health::Operational) {
            return null;
        }

        $notice = (array) data_get($this->setting(), 'notice', []);
        $affected = collect(self::SERVICES)->keys()
            ->filter(fn (string $key): bool => $this->health($key) !== Health::Operational)
            ->map(fn (string $key): string => __(self::SERVICES[$key][0]))
            ->values();
        $worst = count(array_filter(array_keys(self::SERVICES), fn (string $key): bool => $this->health($key) === $overall));

        return [
            'kind' => $overall->value,
            'title' => self::text($notice['title'] ?? null) ?: match (true) {
                $overall === Health::Outage && $worst > 1 => __('Bazı Servislerde Kesinti Var'),
                $overall === Health::Outage => __('Bir Serviste Kesinti Var'),
                $worst > 1 => __('Bazı Servislerde Gecikme Var'),
                default => __('Bir Serviste Gecikme Var'),
            },
            'text' => self::text($notice['text'] ?? null) ?: ($affected->count() === 1
                ? __('Etkilenen servis: :services.', ['services' => $affected->first()])
                : __('Etkilenen servisler: :services.', ['services' => $affected->implode(', ')])),
        ];
    }

    /** @return list<Incident> open incidents, newest first */
    public function openIncidents(): array
    {
        return array_values(array_filter($this->incidents(), fn (Incident $incident): bool => $incident->isOpen()));
    }

    /** @return list<Incident> incidents resolved in the last 30 days, newest first */
    public function pastIncidents(): array
    {
        $since = CarbonImmutable::now()->subDays(self::DAYS);

        return array_values(array_filter($this->incidents(), fn (Incident $incident): bool => ! $incident->isOpen()
            && ($incident->resolvedAt ?? $incident->startedAt)->greaterThanOrEqualTo($since)));
    }

    /** @return list<Maintenance> maintenance not over yet, soonest first */
    public function maintenance(): array
    {
        $now = CarbonImmutable::now();
        $windows = [];

        foreach ((array) data_get($this->setting(), 'maintenance', []) as $index => $window) {
            $starts = self::time($window['starts_at'] ?? null);
            $ends = self::time($window['ends_at'] ?? null);

            if ($starts === null || $ends === null || $ends->lessThanOrEqualTo($now)) {
                continue;
            }

            $windows[] = new Maintenance(
                id: (string) ($window['id'] ?? 'mt-'.($index + 1)),
                title: self::text($window['title'] ?? null),
                startsAt: $starts,
                endsAt: $ends,
                text: self::text($window['text'] ?? null),
            );
        }

        usort($windows, fn (Maintenance $a, Maintenance $b): int => $a->startsAt <=> $b->startsAt);

        return $windows;
    }

    /** “11 Aralık 2026, 21:05–21:40”; across days “30 Aralık 2026, 23:00 – 31 Aralık 2026, 01:00”. */
    public static function span(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->isSameDay($end)) {
            return date_text($start).', '.time_text($start).'–'.time_text($end);
        }

        return date_text($start).', '.time_text($start).' – '.date_text($end).', '.time_text($end);
    }

    /** A stored text in the page's language: {"tr": …, "en": …} (Turkish when the language is missing) or a plain string. */
    public static function text(mixed $value): string
    {
        if (is_array($value)) {
            return (string) ($value[app()->getLocale()] ?? $value['tr'] ?? reset($value) ?: '');
        }

        return (string) ($value ?? '');
    }

    /** @return list<Incident> */
    private function incidents(): array
    {
        $incidents = [];

        foreach ((array) data_get($this->setting(), 'incidents', []) as $index => $incident) {
            $started = self::time($incident['started_at'] ?? null);

            if ($started === null) {
                continue;
            }

            $updates = collect((array) ($incident['updates'] ?? []))
                ->map(fn (array $update): array => ['at' => self::time($update['at'] ?? null), 'text' => self::text($update['text'] ?? null)])
                ->filter(fn (array $update): bool => $update['at'] !== null)
                ->sortByDesc(fn (array $update): int => $update['at']->getTimestamp())
                ->values()
                ->all();

            $incidents[] = new Incident(
                id: (string) ($incident['id'] ?? 'inc-'.($index + 1)),
                title: self::text($incident['title'] ?? null),
                state: IncidentState::tryFrom((string) ($incident['state'] ?? '')) ?? (filled($incident['resolved_at'] ?? null) ? IncidentState::Resolved : IncidentState::Investigating),
                startedAt: $started,
                resolvedAt: self::time($incident['resolved_at'] ?? null),
                text: self::text($incident['text'] ?? null),
                updates: $updates,
            );
        }

        usort($incidents, fn (Incident $a, Incident $b): int => $b->startedAt <=> $a->startedAt);

        return $incidents;
    }

    /**
     * Thirty days of bars, oldest first: the stored history (padded with
     * “ok” before it), today at least as bad as the state now.
     *
     * @return list<string>
     */
    private function days(string $key, Health $health): array
    {
        $stored = self::history((array) data_get($this->setting(), "services.{$key}", []), data_get($this->setting(), 'saved_on'));
        $days = array_slice(array_merge(array_fill(0, self::DAYS, 'ok'), $stored), -self::DAYS);
        $today = Health::fromStored($days[self::DAYS - 1])->worst($health);
        $days[self::DAYS - 1] = $today->day();

        return $days;
    }

    /**
     * A service's stored bars up to today, oldest first. They were saved on
     * a day; every day after it leaves the state the service was saved with,
     * so the bars move on by themselves and a problem that lasts is seen.
     *
     * @param  array<string, mixed>  $service
     * @return list<string>
     */
    public static function history(array $service, mixed $savedOn): array
    {
        $days = array_values(array_filter(
            (array) ($service['days'] ?? []),
            fn (mixed $day): bool => in_array($day, ['ok', 'minor', 'major'], true),
        ));
        $saved = self::time($savedOn)?->startOfDay();

        if ($saved === null) {
            return $days;
        }

        $state = Health::fromStored($service['state'] ?? null);
        $last = Health::fromStored(array_pop($days) ?? 'ok')->worst($state);
        $since = min(self::DAYS, max(0, (int) $saved->diffInDays(CarbonImmutable::today())));

        return array_slice([...$days, $last->day(), ...array_fill(0, $since, $state->day())], -self::DAYS);
    }

    /** The stored uptime, else the share of the days without a problem. */
    private function uptime(string $key, array $days): float
    {
        $stored = data_get($this->setting(), "services.{$key}.uptime");

        if (is_numeric($stored)) {
            return (float) $stored;
        }

        $clear = count(array_filter($days, fn (string $day): bool => $day === 'ok'));

        return round($clear / count($days) * 100, 2);
    }

    /** @return array<string, mixed> */
    private function setting(): array
    {
        return $this->setting ??= (array) Setting::get('status', []);
    }

    /** @return array<string, Health> */
    private function live(): array
    {
        return $this->live ??= $this->checks->all();
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
