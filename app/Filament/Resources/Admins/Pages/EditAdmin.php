<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Filament\Resources\Admins\AdminResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAdmin extends EditRecord
{
    protected static string $resource = AdminResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * The role stays for oneself and for the last administrator; a new
     * password records its time.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();
        $role = AdminResource::roleFrom($data['role'] ?? null) ?? $user->role;

        if ($user->is(auth()->user()) || AdminResource::isLastAdministrator($user) || ! in_array($role, AdminResource::ROLES, true)) {
            $role = $user->role;
        }

        $data['role'] = $role;

        if (filled($data['password'] ?? null)) {
            $data['password_changed_at'] = now();
        }

        return $data;
    }

    /**
     * The role is not fillable (decision 0190): written here on purpose.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->forceFill($data)->save();

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return AdminResource::getUrl('index');
    }
}
