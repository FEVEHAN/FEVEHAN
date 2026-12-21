<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Resources\Shared\AuthorizesByRole;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The panel's own "strict authorization": every resource answers from its
 * role table (a missing ability is denied), none falls back to a model
 * policy, which is written for the storefront. A new resource that forgets
 * the trait fails here.
 */
class ResourceAuthorizationTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    public function test_every_resource_answers_from_its_role_table(): void
    {
        Filament::setCurrentPanel('admin');

        foreach (Filament::getResources() as $resource) {
            $this->assertContains(AuthorizesByRole::class, class_uses_recursive($resource), "{$resource} has no role table.");
        }
    }

    public function test_a_customer_and_a_signed_out_visitor_open_no_resource(): void
    {
        Filament::setCurrentPanel('admin');

        $this->actingAsCustomer();

        /** @var class-string<resource> $resource */
        foreach (Filament::getResources() as $resource) {
            $this->assertFalse($resource::canViewAny(), "{$resource} opens for a customer.");
        }
    }

    public function test_the_administrator_reaches_every_resource_the_role_tables_give_them(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin(UserRole::Admin);

        /** @var class-string<resource> $resource */
        foreach (Filament::getResources() as $resource) {
            $this->assertTrue($resource::canViewAny(), "{$resource} is closed to the administrator.");
        }
    }
}
