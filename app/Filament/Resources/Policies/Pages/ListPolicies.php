<?php

namespace App\Filament\Resources\Policies\Pages;

use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Resources\Policies\PolicyResource;
use App\Filament\Resources\Policies\Widgets\AgreementsTable;
use App\Filament\Resources\Policies\Widgets\PoliciesTable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/** The legal texts in two cards: the policies, then the agreements. */
class ListPolicies extends Page
{
    protected static string $resource = PolicyResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return PolicyResource::canViewAny();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Politikalar & Sözleşmeler');
    }

    public function getBreadcrumb(): ?string
    {
        return __('Liste');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->url(PolicyResource::getUrl('create'))
                ->visible(fn (): bool => PolicyResource::canCreate() && PageForm::keyOptions(legal: true) !== []),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [PoliciesTable::class, AgreementsTable::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
