<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\FormType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Models\FormSubmission;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class FormSubmissionResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_and_support_see_the_answers_with_their_labels(): void
    {
        $submission = FormSubmission::factory()->ofType(FormType::Events)->create([
            'name' => 'Ayşe Yılmaz',
            'data' => [
                'event_type' => 'wedding',
                'quantity' => 120,
                'event_date' => '2027-06-12',
                'package' => 'match',
                'event_note' => null,
            ],
        ]);

        foreach ([UserRole::Admin, UserRole::Support] as $role) {
            $this->actingAsAdmin($role);

            $this->get(FormSubmissionResource::getUrl('index'))->assertOk()->assertSee('Ayşe Yılmaz');
            $this->get(FormSubmissionResource::getUrl('view', ['record' => $submission]))
                ->assertOk()
                ->assertSee('Etkinlik Türü')
                ->assertSee('Düğün ve Nikâh')
                ->assertSee('Mum ve Kibrit')
                ->assertSee('12 Haziran 2027');
        }
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $submission = FormSubmission::factory()->create();

        $this->actingAsCustomer();
        $this->get(FormSubmissionResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(FormSubmissionResource::getUrl('view', ['record' => $submission]))->assertForbidden();
    }

    public function test_type_filter(): void
    {
        $this->actingAsAdmin();
        $wholesale = FormSubmission::factory()->ofType(FormType::Wholesale)->create();
        $events = FormSubmission::factory()->ofType(FormType::Events)->create();

        Livewire::test(ListFormSubmissions::class)
            ->assertCanSeeTableRecords([$wholesale, $events])
            ->filterTable('type', FormType::Events->value)
            ->assertCanSeeTableRecords([$events])
            ->assertCanNotSeeTableRecords([$wholesale]);
    }

    public function test_status_moves_from_the_list(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $submission = FormSubmission::factory()->create();

        Livewire::test(ListFormSubmissions::class)
            ->callAction(TestAction::make('startRequest')->table($submission));

        $this->assertSame(RequestStatus::InProgress, $submission->fresh()->status);
    }

    public function test_a_cv_is_for_the_administrator_only(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('cv.pdf', 40, 'application/pdf')->store('form-submissions/careers', 'local');
        $application = FormSubmission::factory()->ofType(FormType::Careers)->create(['attachments' => [$path]]);

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewFormSubmission::class, ['record' => $application->getKey()])
            ->assertActionHidden('downloadAttachment');

        $this->actingAsAdmin();
        Livewire::test(ViewFormSubmission::class, ['record' => $application->getKey()])
            ->assertActionVisible('downloadAttachment')
            ->callAction('downloadAttachment', data: ['file' => 0])
            ->assertFileDownloaded(basename($path));

        $this->assertDatabaseHas('admin_notes', [
            'notable_type' => $application->getMorphClass(),
            'notable_id' => $application->id,
            'body' => 'Dosya indirildi: '.basename($path).'.',
        ]);
    }

    public function test_support_downloads_other_attachments_and_a_missing_file_is_reported(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('katalog.pdf', 40, 'application/pdf')->store('form-submissions/wholesale', 'local');
        $submission = FormSubmission::factory()->ofType(FormType::Wholesale)->create(['attachments' => [$path, '../.env', 'form-submissions/yok.pdf']]);

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewFormSubmission::class, ['record' => $submission->getKey()])
            ->callAction('downloadAttachment', data: ['file' => 0])
            ->assertFileDownloaded(basename($path));

        Livewire::test(ViewFormSubmission::class, ['record' => $submission->getKey()])
            ->callAction('downloadAttachment', data: ['file' => 1])
            ->assertHasActionErrors(['file']);

        Livewire::test(ViewFormSubmission::class, ['record' => $submission->getKey()])
            ->callAction('downloadAttachment', data: ['file' => 2])
            ->assertNoFileDownloaded()
            ->assertNotified('Dosya bulunamadı.');
    }

    public function test_deleting_removes_the_files(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('cv.pdf', 40, 'application/pdf')->store('form-submissions/careers', 'local');
        $application = FormSubmission::factory()->ofType(FormType::Careers)->create(['attachments' => [$path]]);

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewFormSubmission::class, ['record' => $application->getKey()])
            ->assertActionHidden(DeleteAction::class);

        $this->actingAsAdmin();
        Livewire::test(ViewFormSubmission::class, ['record' => $application->getKey()])
            ->callAction(DeleteAction::class);

        $this->assertModelMissing($application);
        Storage::disk('local')->assertMissing($path);
    }
}
