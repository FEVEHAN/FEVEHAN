<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\Admins\AdminResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAdmin extends CreateRecord
{
    protected static string $resource = AdminResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * A panel user is always is_admin with one of the panel roles; the
     * e-mail counts as verified (the administrator typed it).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $role = AdminResource::roleFrom($data['role'] ?? null) ?? UserRole::Support;

        return [
            ...$data,
            'role' => in_array($role, AdminResource::ROLES, true) ? $role : UserRole::Support,
            'is_admin' => true,
            'locale' => 'tr',
            'email_verified_at' => now(),
            'password_changed_at' => now(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return AdminResource::getUrl('index');
    }
}
