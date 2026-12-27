<?php

namespace Tests\Feature\Content;

use App\Enums\FormType;
use App\Models\FormSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JobApplicationRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_job_application_older_than_a_year_is_deleted_with_its_cv(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('careers/old.pdf', 'cv');
        Storage::disk('local')->put('careers/new.pdf', 'cv');

        $old = FormSubmission::factory()->create(['type' => FormType::Careers, 'attachments' => ['careers/old.pdf'], 'created_at' => now()->subDays(FormSubmission::KEEP_APPLICATION_DAYS + 1)]);
        $recent = FormSubmission::factory()->create(['type' => FormType::Careers, 'attachments' => ['careers/new.pdf'], 'created_at' => now()->subDays(FormSubmission::KEEP_APPLICATION_DAYS - 1)]);

        $this->artisan('model:prune', ['--model' => [FormSubmission::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        Storage::disk('local')->assertMissing('careers/old.pdf');
        Storage::disk('local')->assertExists('careers/new.pdf');
    }

    public function test_other_forms_are_not_deleted_by_the_retention_rule(): void
    {
        $wholesale = FormSubmission::factory()->create(['type' => FormType::Wholesale, 'created_at' => now()->subYears(3)]);

        $this->artisan('model:prune', ['--model' => [FormSubmission::class]])->assertSuccessful();

        $this->assertModelExists($wholesale);
    }
}
