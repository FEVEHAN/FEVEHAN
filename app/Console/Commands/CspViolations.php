<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Reads the csp log back (docs/20-architecture/50-security.md): the
 * violations of the last days grouped by directive and blocked address, and
 * the verdict on SECURITY_CSP_ENFORCE: no violation in the period means the
 * policy can be enforced.
 */
#[Signature('csp:violations {--days=7 : How many days back to read}')]
#[Description('Summarise the Content-Security-Policy violations the browsers reported')]
class CspViolations extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $since = now()->subDays($days)->startOfDay();
        $groups = [];

        foreach (File::glob(storage_path('logs/csp*.log')) ?: [] as $file) {
            foreach (File::lines($file) as $line) {
                if (! preg_match('/^\[(\d{4}-\d{2}-\d{2}) [\d:]+\] \S+: csp (\{.*\})/', $line, $match)) {
                    continue;
                }

                if (now()->parse($match[1])->lt($since)) {
                    continue;
                }

                $row = json_decode($match[2], true);

                if (! is_array($row)) {
                    continue;
                }

                $key = ($row['directive'] ?? '?').' › '.($row['blocked'] ?? '?');
                $groups[$key] ??= ['count' => 0, 'page' => $row['page'] ?? ''];
                $groups[$key]['count']++;
            }
        }

        if ($groups === []) {
            $this->info("No violation in the last {$days} day(s): the policy can be enforced (SECURITY_CSP_ENFORCE=true).");

            return self::SUCCESS;
        }

        uasort($groups, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $this->table(
            ['Directive › blocked', 'Reports', 'Page'],
            array_map(fn (string $key, array $group): array => [$key, $group['count'], $group['page']], array_keys($groups), $groups),
        );
        $this->warn('Fix these before SECURITY_CSP_ENFORCE=true.');

        return self::FAILURE;
    }
}
