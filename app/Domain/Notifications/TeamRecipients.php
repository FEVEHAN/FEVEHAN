<?php

namespace App\Domain\Notifications;

/**
 * Who in the team gets the internal e-mails (low-stock-alert): the panel
 * setting automations.low_stock.recipients, else config shop.team_emails,
 * else the shop's support address.
 */
class TeamRecipients
{
    public function __construct(
        private AutomationSettings $settings,
    ) {}

    /** @return array<int, string> */
    public function lowStock(): array
    {
        $emails = $this->settings->list('low_stock', 'recipients');

        if ($emails === []) {
            $emails = array_map('strval', (array) config('shop.team_emails', []));
        }

        if ($emails === []) {
            $emails = [(string) config('shop.company.email')];
        }

        return array_values(array_unique(array_filter(
            array_map(fn (string $email): string => mb_strtolower(trim($email)), $emails),
            fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false,
        )));
    }
}
