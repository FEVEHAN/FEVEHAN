<?php

namespace App\Filament\Resources\FormSubmissions;

use App\Enums\FormType;
use App\Enums\RequestStatus;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Filament\Resources\FormSubmissions\Schemas\FormSubmissionInfolist;
use App\Filament\Resources\FormSubmissions\Tables\FormSubmissionsTable;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\FormSubmission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * The smaller forms (wholesale, events, space scenting, early access,
 * careers, build-a-set): read, answered from the team's mailbox,
 * moved through RequestStatus. A careers CV is for the administrator only.
 * docs/40-blueprints/form-submissions.md
 */
class FormSubmissionResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = FormSubmission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 3;

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'changeStatus' => PanelRoles::STAFF,
            'download' => PanelRoles::STAFF,
            'downloadCv' => PanelRoles::ADMIN,
            'export' => PanelRoles::ADMIN,
            'viewIpAddress' => PanelRoles::ADMIN,
            'delete' => PanelRoles::ADMIN,
            'deleteAny' => PanelRoles::ADMIN,
        ];
    }

    /** A careers CV only for the administrator; other attachments for the support team too. */
    public static function canDownloadAttachments(FormSubmission $submission): bool
    {
        return static::allows($submission->type === FormType::Careers ? 'downloadCv' : 'download');
    }

    /** Removes a deleted submission's files from the private disk. */
    public static function deleteAttachments(FormSubmission $submission): void
    {
        foreach ((array) $submission->attachments as $attachment) {
            $path = is_array($attachment) ? ($attachment['path'] ?? null) : $attachment;

            if (is_string($path) && $path !== '' && ! str_contains($path, '..')) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    public static function getModelLabel(): string
    {
        return __('Form Başvurusu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Form Başvuruları');
    }

    public static function getNavigationLabel(): string
    {
        return __('Form Başvuruları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Destek');
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = FormSubmission::query()->where('status', RequestStatus::Received)->count();

        return $waiting > 0 ? number_text($waiting) : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Yanıt bekleyen başvurular');
    }

    /** “Toptan Satış · Ayşe Yılmaz” */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof FormSubmission) {
            return parent::getRecordTitle($record);
        }

        return collect([$record->type->label(), $record->name ?: $record->email])->filter()->implode(' · ');
    }

    public static function infolist(Schema $schema): Schema
    {
        return FormSubmissionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FormSubmissionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AdminNotesRelationManager::class,
        ];
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'company'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFormSubmissions::route('/'),
            'view' => ViewFormSubmission::route('/{record}'),
        ];
    }
}
