<?php

namespace App\Filament\Resources\NotificationLogs;

use App\Filament\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Filament\Resources\NotificationLogs\Schemas\NotificationLogInfolist;
use App\Filament\Resources\NotificationLogs\Tables\NotificationLogsTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\NotificationLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Every e-mail and SMS the shop sent or decided not to send
 * (App\Domain\Notifications\Notifier): read-only. A row is the guarantee
 * that the same event never goes twice, so nothing here is created,
 * changed or deleted. docs/40-blueprints/notification-logs.md
 */
class NotificationLogResource extends Resource
{
    use AuthorizesByRole;

    /** Record numbers an event key may carry ("order-shipped:ORD-2026-000318"). */
    public const RECORD_NUMBER = '/\b(ORD|IAD)-\d{4}-\d{6}\b/';

    protected static ?string $model = NotificationLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'template';

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'delete' => PanelRoles::ADMIN,
            'deleteAny' => PanelRoles::ADMIN,
        ];
    }

    public static function getModelLabel(): string
    {
        return __('Bildirim Kaydı');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Bildirim Kayıtları');
    }

    public static function getNavigationLabel(): string
    {
        return __('Bildirim Kayıtları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Ayarlar');
    }

    /** Not in the panel's global search: the log is looked at through its filters. */
    public static function canGloballySearch(): bool
    {
        return false;
    }

    /** The order or return number in the event key, upper case; null when there is none. */
    public static function recordNumber(NotificationLog $log): ?string
    {
        return preg_match(self::RECORD_NUMBER, (string) $log->event_key, $matches) === 1 ? $matches[0] : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return NotificationLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return NotificationLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNotificationLogs::route('/'),
        ];
    }
}
