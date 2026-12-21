<?php

namespace App\Filament\Resources\FormSubmissions\Tables;

use App\Enums\FormType;
use App\Filament\Exports\FormSubmissionExporter;
use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\FormSubmissions\Actions\JarsReceivedAction;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\Shared\Display;
use App\Models\FormSubmission;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class FormSubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')
                    ->label(__('Form'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('name')
                    ->label(__('Ad Soyad'))
                    ->placeholder(__('Yok'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('E-posta'))
                    ->placeholder(__('Yok'))
                    ->searchable(),
                TextColumn::make('company')
                    ->label(__('Firma'))
                    ->placeholder(__('Yok'))
                    ->searchable()
                    ->toggleable(),
                IconColumn::make('has_attachments')
                    ->label(__('Ek'))
                    ->state(fn (FormSubmission $record): bool => filled($record->attachments))
                    ->icon(fn (bool $state): ?Heroicon => $state ? Heroicon::OutlinedPaperClip : null)
                    ->color('gray')
                    ->tooltip(fn (bool $state): ?string => $state ? __('Ek var') : null),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('Alındı'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Form'))
                    ->options(FormType::class),
                InboxLinks::statusFilter(),
                InboxLinks::dateFilter(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->headerActions([
                ExportAction::make()
                    ->label(__('Dışa Aktar'))
                    ->exporter(FormSubmissionExporter::class)
                    ->visible(fn (): bool => FormSubmissionResource::allows('export')),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([JarsReceivedAction::make(), ...RequestStatusActions::make(FormSubmissionResource::class)]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label(__('Seçilenleri Dışa Aktar'))
                        ->exporter(FormSubmissionExporter::class)
                        ->visible(fn (): bool => FormSubmissionResource::allows('export')),
                    DeleteBulkAction::make()
                        ->after(fn (Collection $records) => $records->each(
                            fn (FormSubmission $record) => FormSubmissionResource::deleteAttachments($record),
                        )),
                ]),
            ])
            ->emptyStateHeading(__('Açık başvuru yok'))
            ->emptyStateDescription(__('Yeni başvurular burada görünür; yanıtlananları görmek için durum filtresini değiştirin.'));
    }
}
