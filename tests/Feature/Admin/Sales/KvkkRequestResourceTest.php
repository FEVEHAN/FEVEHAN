<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\KvkkRequests\Pages\ListKvkkRequests;
use App\Filament\Resources\KvkkRequests\Pages\ViewKvkkRequest;
use App\Models\AdminNote;
use App\Models\KvkkRequest;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class KvkkRequestResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_and_support_see_the_application(): void
    {
        $application = KvkkRequest::factory()->create(['requests' => ['learn', 'delete']]);

        foreach ([UserRole::Admin, UserRole::Support] as $role) {
            $this->actingAsAdmin($role);

            $this->get(KvkkRequestResource::getUrl('index'))->assertOk()->assertSee($application->number);
            $this->get(KvkkRequestResource::getUrl('view', ['record' => $application]))
                ->assertOk()
                ->assertSee('Silinmesini ya da yok edilmesini istemek');
        }
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $application = KvkkRequest::factory()->create();

        $this->actingAsCustomer();
        $this->get(KvkkRequestResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(KvkkRequestResource::getUrl('view', ['record' => $application]))->assertForbidden();
    }

    public function test_the_national_id_is_for_the_administrator_only(): void
    {
        $application = KvkkRequest::factory()->create(['national_id' => '10000000146']);

        $this->actingAsAdmin(UserRole::Support);
        $this->get(KvkkRequestResource::getUrl('view', ['record' => $application]))
            ->assertOk()
            ->assertDontSee('10000000146')
            ->assertDontSee('••••••••146');
        Livewire::test(ViewKvkkRequest::class, ['record' => $application->getRouteKey()])
            ->assertActionHidden('revealIdentity');

        $admin = $this->actingAsAdmin();
        $this->get(KvkkRequestResource::getUrl('view', ['record' => $application]))
            ->assertOk()
            ->assertSee('••••••••146')
            ->assertDontSee('10000000146');

        Livewire::test(ViewKvkkRequest::class, ['record' => $application->getRouteKey()])
            ->mountAction('revealIdentity')
            ->assertActionMounted('revealIdentity')
            ->assertMountedActionModalSee('10000000146');

        $this->assertDatabaseHas('admin_notes', [
            'notable_type' => $application->getMorphClass(),
            'notable_id' => $application->id,
            'user_id' => $admin->id,
            'body' => 'Kimlik numarası görüntülendi.',
        ]);
    }

    public function test_answering_needs_a_summary(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $application = KvkkRequest::factory()->create();

        Livewire::test(ViewKvkkRequest::class, ['record' => $application->getRouteKey()])
            ->callAction('answerRequest', data: ['summary' => ''])
            ->assertHasActionErrors(['summary' => 'required']);

        $this->assertSame(RequestStatus::Received, $application->fresh()->status);

        Livewire::test(ViewKvkkRequest::class, ['record' => $application->getRouteKey()])
            ->callAction('answerRequest', data: ['summary' => 'Veri kopyası e-postayla gönderildi; hesap silindi.'])
            ->assertHasNoActionErrors();

        $application->refresh();
        $this->assertSame(RequestStatus::Answered, $application->status);
        $this->assertNotNull($application->answered_at);
        $this->assertTrue(AdminNote::query()->where('notable_id', $application->id)->where('body', 'like', '%Veri kopyası%')->exists());
    }

    public function test_the_deadline_badge_and_the_order_of_the_list(): void
    {
        $this->actingAsAdmin();
        $overdue = KvkkRequest::factory()->create(['due_at' => today()->subDay()]);
        $soon = KvkkRequest::factory()->create(['due_at' => today()->addDays(5)]);
        $later = KvkkRequest::factory()->create(['due_at' => today()->addDays(20)]);
        $answered = KvkkRequest::factory()->create(['due_at' => today()->subDays(3), 'status' => RequestStatus::Answered]);

        $this->assertSame('Süre Geçti', KvkkRequestResource::deadlineLabel($overdue));
        $this->assertSame('danger', KvkkRequestResource::deadlineColor($overdue));
        $this->assertSame('5 Gün Kaldı', KvkkRequestResource::deadlineLabel($soon));
        $this->assertSame('warning', KvkkRequestResource::deadlineColor($soon));
        $this->assertSame('gray', KvkkRequestResource::deadlineColor($later));
        $this->assertNull(KvkkRequestResource::deadlineLabel($answered));
        $this->assertSame('danger', KvkkRequestResource::getNavigationBadgeColor());
        $this->assertSame('3', KvkkRequestResource::getNavigationBadge());

        Livewire::test(ListKvkkRequests::class)
            ->assertCanSeeTableRecords([$overdue, $soon, $later], inOrder: true)
            ->assertCanNotSeeTableRecords([$answered])
            ->filterTable('overdue', true)
            ->assertCanSeeTableRecords([$overdue])
            ->assertCanNotSeeTableRecords([$soon, $later]);
    }

    public function test_attachments_are_for_the_administrator_and_nothing_is_deleted(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('kimlik.pdf', 20, 'application/pdf')->store('kvkk-requests', 'local');
        $application = KvkkRequest::factory()->create(['attachments' => [$path]]);

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewKvkkRequest::class, ['record' => $application->getRouteKey()])
            ->assertActionHidden('downloadAttachment')
            ->assertActionDoesNotExist(DeleteAction::class);

        $this->actingAsAdmin();
        Livewire::test(ViewKvkkRequest::class, ['record' => $application->getRouteKey()])
            ->callAction('downloadAttachment', data: ['file' => 0])
            ->assertFileDownloaded(basename($path));
    }
}
