<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\UserRole;
use App\Filament\Resources\Occasions\OccasionResource;
use App\Filament\Resources\Occasions\Pages\CreateOccasion;
use App\Filament\Resources\Occasions\Pages\EditOccasion;
use App\Filament\Resources\Occasions\Pages\ListOccasions;
use App\Models\Occasion;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/** Önemli Günler: the days a customer can switch a reminder on for. */
class OccasionResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_pages_open_by_the_days_key(): void
    {
        $this->actingAsAdmin();
        $occasion = Occasion::factory()->create(['key' => 'mothers_day']);

        $this->assertStringEndsWith('/admin/occasions/mothers_day/edit', OccasionResource::getUrl('edit', ['record' => $occasion]));
        $this->get(OccasionResource::getUrl('index'))->assertOk()->assertSee('Anneler Günü');
        $this->get(OccasionResource::getUrl('create'))->assertOk();
        $this->get(OccasionResource::getUrl('edit', ['record' => $occasion]))->assertOk();
    }

    public function test_the_editor_adds_a_day_and_a_passed_date_without_a_next_one_is_marked(): void
    {
        $this->actingAsAdmin(UserRole::Editor);

        Livewire::test(CreateOccasion::class)
            ->fillForm([
                'key' => 'teachers_day',
                'next_date' => '2027-11-24',
                'name' => ['tr' => 'Öğretmenler Günü', 'en' => 'Teachers’ Day'],
                'default_on' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $occasion = Occasion::query()->where('key', 'teachers_day')->sole();
        $this->assertSame('2027-11-24', $occasion->next_date->toDateString());

        $occasion->forceFill(['next_date' => now()->subDay()->toDateString()])->save();
        Livewire::test(ListOccasions::class)->assertSee('Tarih girilmeli');
    }

    public function test_the_key_is_unique_and_does_not_change_on_edit(): void
    {
        $this->actingAsAdmin();
        Occasion::factory()->create(['key' => 'valentines']);
        $other = Occasion::factory()->create(['key' => 'new_year']);

        Livewire::test(CreateOccasion::class)
            ->fillForm(['key' => 'valentines', 'next_date' => '2027-02-14', 'name' => ['tr' => 'Sevgililer Günü']])
            ->call('create')
            ->assertHasFormErrors(['key' => 'unique']);

        Livewire::test(EditOccasion::class, ['record' => 'new_year'])
            ->assertFormFieldIsDisabled('key')
            ->fillForm(['next_date' => '2027-12-31'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('new_year', $other->refresh()->key);
        $this->assertSame('2027-12-31', $other->next_date->toDateString());
    }

    public function test_a_new_customer_gets_the_days_that_are_on_by_default(): void
    {
        $on = Occasion::factory()->create(['key' => 'new_year', 'default_on' => true]);
        Occasion::factory()->create(['key' => 'womens_day', 'default_on' => false]);

        $customer = User::factory()->create();
        User::factory()->admin()->create();

        $this->assertSame([$on->getKey()], $customer->reminders()->pluck('occasion_id')->all());
        $this->assertSame(1, Reminder::query()->count(), 'A panel user gets none.');
    }

    public function test_support_cannot_open_it(): void
    {
        $this->actingAsAdmin(UserRole::Support);

        $this->get(OccasionResource::getUrl('index'))->assertForbidden();
    }
}
