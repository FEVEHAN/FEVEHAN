<?php

namespace Tests\Feature\Loyalty;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\FormType;
use App\Enums\LoyaltyTier;
use App\Enums\PointEntryType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Models\FormSubmission;
use App\Models\LoyaltyAccount;
use App\Models\PointEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The scheduled loyalty jobs: birthday points, the yearly tier renewal,
 * the 12-month spend, and the empty-jar points the team writes.
 */
class LoyaltyJobsTest extends TestCase
{
    use ActsAsPanelUser;
    use RefreshDatabase;

    private function member(string $birth, string $setAt = '2026-01-01', LoyaltyTier $tier = LoyaltyTier::Member): User
    {
        $user = User::factory()->create(['birth_date' => $birth]);
        $user->forceFill(['birth_date_set_at' => $setAt])->saveQuietly();
        LoyaltyAccount::factory()->for($user)->create(['tier' => $tier]);

        return $user;
    }

    public function test_the_birthday_points_follow_the_tier_and_come_once_a_year(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $member = $this->member('1990-12-18');
        $silver = $this->member('1985-12-18', tier: LoyaltyTier::Silver);
        $other = $this->member('1990-12-19');

        $this->assertSame(300, app(LoyaltyService::class)->awardBirthdays());
        $this->assertSame(0, app(LoyaltyService::class)->awardBirthdays(), 'A second run the same day writes nothing.');

        $this->assertSame(100, $member->loyaltyAccount->refresh()->balance_available);
        $this->assertSame(200, $silver->loyaltyAccount->refresh()->balance_available);
        $this->assertSame(0, $other->loyaltyAccount->refresh()->balance_available);
        $this->assertSame(PointEntryType::Birthday, PointEntry::query()->where('user_id', $member->getKey())->sole()->type);
    }

    public function test_a_birth_date_must_have_been_on_file_for_thirty_days(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $this->member('1990-12-18', setAt: '2026-12-01');
        $this->member('1991-12-18', setAt: '2026-11-18');

        $this->assertSame(100, app(LoyaltyService::class)->awardBirthdays());
    }

    public function test_the_birth_date_stamp_is_written_when_the_date_changes(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $user = User::factory()->create(['birth_date' => null]);
        $this->assertNull($user->birth_date_set_at);

        $user->update(['birth_date' => '1990-05-05']);
        $this->assertSame('2026-12-18', $user->refresh()->birth_date_set_at->toDateString());

        $user->update(['first_name' => 'Elif']);
        $this->travelTo('2026-12-20 09:00:00');
        $user->update(['first_name' => 'Ece']);
        $this->assertSame('2026-12-18', $user->refresh()->birth_date_set_at->toDateString(), 'Another change keeps the stamp.');
    }

    public function test_a_leap_day_birthday_comes_on_the_28th_in_other_years(): void
    {
        $user = $this->member('1996-02-29');

        $this->travelTo('2027-02-28 09:00:00');
        $this->assertSame(100, app(LoyaltyService::class)->awardBirthdays());

        $this->travelTo('2028-02-28 09:00:00');
        $this->assertSame(0, app(LoyaltyService::class)->awardBirthdays(), 'In a leap year the 29th is the day.');
        $this->travelTo('2028-02-29 09:00:00');
        $this->assertSame(100, app(LoyaltyService::class)->awardBirthdays());
        $this->assertSame(200, $user->loyaltyAccount->refresh()->balance_available);
    }

    public function test_the_birthday_command_runs(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $user = $this->member('1990-12-18');

        $this->artisan('loyalty:birthdays')->assertSuccessful();

        $this->assertSame(100, $user->loyaltyAccount->refresh()->balance_available);
    }

    public function test_an_ended_tier_is_worked_out_again_on_the_first_of_january(): void
    {
        $this->travelTo('2027-01-01 00:30:00');
        $user = User::factory()->create();
        LoyaltyAccount::factory()->for($user)->create([
            'tier' => LoyaltyTier::Gold,
            'tier_valid_until' => '2026-12-31',
            'spend_12m' => LoyaltyTier::Gold->threshold(),
        ]);
        $kept = User::factory()->create();
        LoyaltyAccount::factory()->for($kept)->create(['tier' => LoyaltyTier::Silver, 'tier_valid_until' => '2027-12-31', 'spend_12m' => LoyaltyTier::Silver->threshold()]);

        $this->artisan('loyalty:tiers')->assertSuccessful();

        $this->assertSame(LoyaltyTier::Member, $user->loyaltyAccount->refresh()->tier, 'No spend in the last 12 months: back to Üye.');
        $this->assertNull($user->loyaltyAccount->tier_valid_until);
        $this->assertSame(LoyaltyTier::Silver, $kept->loyaltyAccount->refresh()->tier, 'A tier still valid is not touched.');
    }

    public function test_the_spend_is_refreshed_daily(): void
    {
        $this->travelTo('2026-12-18 00:20:00');
        $user = User::factory()->create();
        LoyaltyAccount::factory()->for($user)->create(['spend_12m' => 500000]);

        $this->artisan('loyalty:spend')->assertSuccessful();

        $this->assertSame(0, $user->loyaltyAccount->refresh()->spend_12m, 'The orders that left the window no longer count.');
    }

    public function test_jars_checked_at_the_workshop_are_paid_out_once(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $admin = $this->actingAsAdmin(UserRole::Admin);
        $user = User::factory()->create();
        $request = FormSubmission::query()->create([
            'type' => FormType::EmptyJars, 'user_id' => $user->getKey(), 'name' => $user->full_name, 'email' => $user->email, 'data' => [], 'locale' => 'tr',
        ]);

        Livewire::test(ViewFormSubmission::class, ['record' => $request->getRouteKey()])
            ->callAction('jarsReceived', data: ['jars' => 3])
            ->assertHasNoFormErrors();

        $this->assertSame(150, $user->loyaltyAccount->refresh()->balance_available);
        $this->assertSame(RequestStatus::Answered, $request->refresh()->status);
        $this->assertSame($admin->getKey(), $request->adminNotes()->first()->user_id);
        $this->assertSame(0, app(LoyaltyService::class)->awardContainers($user, 3, $request), 'The same request is never paid twice.');

        Livewire::test(ViewFormSubmission::class, ['record' => $request->getRouteKey()])
            ->assertActionHidden('jarsReceived');
    }
}
