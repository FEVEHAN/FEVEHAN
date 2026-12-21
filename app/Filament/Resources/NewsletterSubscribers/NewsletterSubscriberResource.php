<?php

namespace App\Filament\Resources\NewsletterSubscribers;

use App\Filament\Resources\NewsletterSubscribers\Pages\ListNewsletterSubscribers;
use App\Filament\Resources\NewsletterSubscribers\Schemas\NewsletterSubscriberInfolist;
use App\Filament\Resources\NewsletterSubscribers\Tables\NewsletterSubscribersTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\NewsletterSubscriber;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Newsletter subscribers (docs/40-blueprints/newsletter-subscribers.md):
 * consent comes from the person, so the panel lists, exports and ends a
 * subscription but never adds or edits one.
 */
class NewsletterSubscriberResource extends Resource
{
    use AuthorizesByRole;

    /** Where people signed up (newsletter_subscribers.source). */
    public const SOURCES = [
        'footer' => 'Alt Bilgi',
        'newsletter' => 'Bülten Sayfası',
        'coming-soon' => 'Açılış Sayfası',
    ];

    protected static ?string $model = NewsletterSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $recordTitleAttribute = 'email';

    /** No record page to open: the list's search finds an address. */
    protected static bool $isGloballySearchable = false;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('Bülten Abonesi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Bülten Aboneleri');
    }

    public static function getNavigationLabel(): string
    {
        return __('Bülten Aboneleri');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Müşteriler');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'unsubscribe' => PanelRoles::STAFF,
            'export' => PanelRoles::ADMIN,
        ];
    }

    public static function sourceLabel(?string $source): ?string
    {
        if (blank($source)) {
            return null;
        }

        return isset(self::SOURCES[$source]) ? __(self::SOURCES[$source]) : $source;
    }

    /**
     * Active (confirmed, still subscribed), waiting for the confirmation
     * link, or left: the label and the badge colour.
     *
     * @return array{0: string, 1: string}
     */
    public static function status(NewsletterSubscriber $subscriber): array
    {
        return match (true) {
            $subscriber->unsubscribed_at !== null => [__('Ayrıldı'), 'gray'],
            $subscriber->confirmed_at === null => [__('Onay Bekliyor'), 'warning'],
            default => [__('Etkin'), 'success'],
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return NewsletterSubscriberInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return NewsletterSubscribersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsletterSubscribers::route('/'),
        ];
    }
}
