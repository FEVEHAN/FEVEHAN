<?php

namespace App\Filament\Resources\Shared;

use App\Enums\UserRole;

/**
 * The role groups the resources' ability tables are built from
 * (docs/40-blueprints/security-audit.md › Yetki matrisi). The editor works
 * on the catalogue and the content; customers, money and messages belong
 * to the administrator and the support team.
 */
final class PanelRoles
{
    /** Money, deletions, reports, panel users. */
    public const ADMIN = [UserRole::Admin];

    /** Day-to-day work on orders, returns, customers and the inbox. */
    public const STAFF = [UserRole::Admin, UserRole::Support];

    public const NONE = [];
}
