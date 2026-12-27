<?php

namespace Tests\Feature\Blueprints;

use App\Enums\UserRole;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\EventTickets\EventTicketResource;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Filament\Resources\MarketplaceListings\MarketplaceListingResource;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\Occasions\OccasionResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Resources\Scents\ScentResource;
use App\Filament\Resources\SlugRedirects\SlugRedirectResource;
use App\Filament\Resources\StockAlerts\StockAlertResource;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The "Yetki" section of every blueprint: who may do what, exactly
 * (A = yönetici, E = editör, S = destek; the customer may do nothing).
 */
class RolesBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    /** @return array<string, array{0: class-string, 1: array<string, string>}> */
    public static function matrices(): array
    {
        return [
            'admins' => [AdminResource::class, ['viewAny' => 'A', 'view' => 'A', 'create' => 'A', 'update' => 'A', 'delete' => 'A']],
            'coupons' => [CouponResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'create' => 'A', 'update' => 'A', 'delete' => 'A', 'assign' => 'A', 'export' => 'A', 'toggle' => 'A']],
            'customers' => [CustomerResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'update' => 'AS', 'withdrawConsent' => 'AS', 'adjustPoints' => 'A', 'export' => 'A', 'assignCoupon' => 'A']],
            'event-tickets' => [EventTicketResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'checkIn' => 'AS', 'cancel' => 'A']],
            'gift-cards' => [GiftCardResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'update' => 'A', 'resend' => 'AS', 'toggle' => 'A', 'reissue' => 'A']],
            'marketplace-listings' => [MarketplaceListingResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'create' => 'A', 'update' => 'A', 'delete' => 'A', 'sync' => 'AS']],
            'newsletter-subscribers' => [NewsletterSubscriberResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'unsubscribe' => 'AS', 'export' => 'A']],
            'notification-logs' => [NotificationLogResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'delete' => 'A', 'deleteAny' => 'A']],
            'activity-logs' => [ActivityLogResource::class, ['viewAny' => 'A', 'view' => 'A', 'delete' => 'A', 'deleteAny' => 'A']],
            'return-requests' => [ReturnRequestResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'approve' => 'AS', 'markArrived' => 'AS', 'shipExchange' => 'AS', 'reject' => 'AS', 'cancel' => 'AS', 'downloadPhoto' => 'AS', 'refund' => 'A', 'export' => 'A']],
            'subscriptions' => [SubscriptionResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'manage' => 'A']],
            'stock-alerts' => [StockAlertResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'delete' => 'AS', 'deleteAny' => 'AS']],
            'contact-requests' => [ContactRequestResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'changeStatus' => 'AS', 'viewIpAddress' => 'A', 'delete' => 'A']],
            'corporate-quotes' => [CorporateQuoteResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'changeStatus' => 'AS', 'viewIpAddress' => 'A', 'delete' => 'A']],
            'form-submissions' => [FormSubmissionResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'changeStatus' => 'AS', 'download' => 'AS', 'downloadCv' => 'A', 'viewIpAddress' => 'A', 'delete' => 'A']],
            'kvkk-requests' => [KvkkRequestResource::class, ['viewAny' => 'AS', 'view' => 'AS', 'changeStatus' => 'AS', 'revealIdentity' => 'A', 'downloadAttachments' => 'A', 'viewIpAddress' => 'A']],
            'reviews' => [ReviewResource::class, ['viewAny' => 'AES', 'view' => 'AES', 'update' => 'AES', 'moderate' => 'AES', 'delete' => 'A']],
            'product-questions' => [ProductQuestionResource::class, ['viewAny' => 'AES', 'view' => 'AES', 'update' => 'AES', 'moderate' => 'AES', 'delete' => 'A']],
            'products' => [ProductResource::class, ['viewAny' => 'AE', 'create' => 'AE', 'update' => 'AE', 'delete' => 'A', 'restore' => 'A', 'forceDelete' => 'A']],
            'pages' => [PageResource::class, ['viewAny' => 'AE', 'create' => 'AE', 'update' => 'AE', 'delete' => 'A']],
            'scents' => [ScentResource::class, ['viewAny' => 'AE', 'create' => 'AE', 'update' => 'AE', 'delete' => 'A']],
            'scent-notes' => [ScentNoteResource::class, ['viewAny' => 'AE', 'create' => 'AE', 'update' => 'AE', 'delete' => 'A']],
            'occasions' => [OccasionResource::class, ['viewAny' => 'AE', 'create' => 'AE', 'update' => 'AE', 'delete' => 'A']],
            'slug-redirects' => [SlugRedirectResource::class, ['viewAny' => 'AE', 'delete' => 'A']],
            'live-chats' => [LiveChatResource::class, ['viewAny' => 'AS', 'view' => 'AS']],
        ];
    }

    /** @param  array<string, string>  $matrix */
    #[DataProvider('matrices')]
    public function test_each_ability_is_open_to_exactly_the_documented_roles(string $resource, array $matrix): void
    {
        $letters = ['A' => UserRole::Admin, 'E' => UserRole::Editor, 'S' => UserRole::Support];

        foreach ($matrix as $ability => $allowed) {
            foreach ($letters as $letter => $role) {
                $this->actingAsAdmin($role);
                $this->assertSame(str_contains($allowed, $letter), $resource::allows($ability), "{$resource} {$ability} for {$role->name}");
            }

            $this->actingAsCustomer();
            $this->assertFalse($resource::allows($ability), "{$resource} {$ability} for a customer");
        }
    }
}
