<?php

namespace Tests\Feature\Blueprints;

use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Resources\Occasions\OccasionResource;
use App\Filament\Resources\Occasions\Pages\CreateOccasion;
use App\Filament\Resources\Occasions\Pages\EditOccasion;
use App\Filament\Resources\Occasions\Pages\ListOccasions;
use App\Filament\Resources\ScentFamilies\Pages\CreateScentFamily;
use App\Filament\Resources\ScentFamilies\Pages\EditScentFamily;
use App\Filament\Resources\ScentFamilies\Pages\ListScentFamilies;
use App\Filament\Resources\ScentNotes\Pages\CreateScentNote;
use App\Filament\Resources\ScentNotes\Pages\EditScentNote;
use App\Filament\Resources\ScentNotes\Pages\ListScentNotes;
use App\Filament\Resources\Scents\Pages\CreateScent;
use App\Filament\Resources\Scents\Pages\EditScent;
use App\Filament\Resources\Scents\Pages\ListScents;
use App\Models\Concerns\HasRootSlug;
use App\Models\Coupon;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\Reminder;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/scent-families.md, scent-notes.md, scents.md, occasions.md */
class ScentsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    // ---- scent-families.md ------------------------------------------------

    public function test_family_form_fields_and_validation(): void
    {
        $this->assertFormHasFields(CreateScentFamily::class, ['key', 'name.tr', 'name.en', 'description.tr', 'description.en', 'notes.tr', 'notes.en', 'neighbours', 'sort', 'shape', 'tone']);

        Livewire::test(CreateScentFamily::class)->fillForm(['key' => null, 'name' => ['tr' => 'Odunsu']])->call('create')->assertHasFormErrors(['key' => 'required']);
        Livewire::test(CreateScentFamily::class)->fillForm(['key' => 'woody', 'name' => ['tr' => '']])->call('create')->assertHasFormErrors(['name.tr' => 'required']);
        Livewire::test(CreateScentFamily::class)->fillForm(['key' => 'woody', 'name' => ['tr' => str_repeat('a', 61)]])->call('create')->assertHasFormErrors(['name.tr' => 'max']);

        ScentFamily::factory()->create(['key' => 'woody']);
        Livewire::test(CreateScentFamily::class)->fillForm(['key' => 'woody', 'name' => ['tr' => 'Odunsu']])->call('create')->assertHasFormErrors(['key']);
    }

    public function test_family_key_is_locked_on_edit_and_a_neighbour_cannot_be_itself(): void
    {
        $family = ScentFamily::factory()->create(['key' => 'floral']);

        $this->assertTrue($this->formField(Livewire::test(EditScentFamily::class, ['record' => $family->getRouteKey()]), 'key')->isDisabled());

        $options = $this->formField(Livewire::test(EditScentFamily::class, ['record' => $family->getRouteKey()]), 'neighbours')->getOptions();
        $this->assertArrayNotHasKey('floral', $options);
    }

    public function test_family_table_columns_filter_actions_and_delete_guard(): void
    {
        $used = ScentFamily::factory()->create();
        Product::factory()->withDefaultVariant()->create(['scent_family_id' => $used->getKey()]);
        $free = ScentFamily::factory()->create();

        $this->assertListHas(ListScentFamilies::class, columns: ['name', 'products_count', 'scent_notes_count', 'sort'], filters: ['has_products'], rowActions: ['view', 'edit'], bulkActions: ['delete']);

        Livewire::test(ListScentFamilies::class)->filterTable('has_products')->assertCanSeeTableRecords([$used])->assertCanNotSeeTableRecords([$free]);

        Livewire::test(EditScentFamily::class, ['record' => $used->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelExists($used);

        $withNote = ScentFamily::factory()->create();
        ScentNote::factory()->create(['scent_family_id' => $withNote->getKey()]);
        Livewire::test(EditScentFamily::class, ['record' => $withNote->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelExists($withNote);

        Livewire::test(EditScentFamily::class, ['record' => $free->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelMissing($free);
    }

    // ---- scent-notes.md ---------------------------------------------------

    public function test_note_form_fields_and_validation(): void
    {
        $this->assertFormHasFields(CreateScentNote::class, [
            'name.tr', 'name.en', 'slug.tr', 'slug.en', 'scent_family_id', 'tier', 'lead.tr', 'lead.en', 'is_published', 'sort', 'shape', 'tone',
            'content.tr.smell', 'content.tr.character', 'content.tr.season', 'content.tr.profile.warmth', 'content.tr.profile.sweetness', 'content.tr.profile.lasting',
            'content.tr.sources', 'content.tr.made', 'content.tr.ours', 'content.tr.pairs', 'content.tr.home', 'content.tr.faq',
            'content.en.smell', 'content.en.faq', 'seo_title.tr', 'seo_title.en', 'seo_description.tr', 'seo_description.en',
        ]);

        $valid = ['name' => ['tr' => 'Bergamot'], 'slug' => ['tr' => 'bergamot-notasi']];
        Livewire::test(CreateScentNote::class)->fillForm(['name' => ['tr' => ''], 'slug' => ['tr' => 'x']])->call('create')->assertHasFormErrors(['name.tr' => 'required']);
        Livewire::test(CreateScentNote::class)->fillForm(['name' => ['tr' => str_repeat('a', 61)], 'slug' => ['tr' => 'uzun']])->call('create')->assertHasFormErrors(['name.tr' => 'max']);
        Livewire::test(CreateScentNote::class)->fillForm($valid + ['tier' => 3])->call('create')->assertHasFormErrors(['tier']);
    }

    public function test_a_note_without_page_content_has_no_long_page_and_an_empty_language_is_not_written(): void
    {
        Livewire::test(CreateScentNote::class)
            ->fillForm(['name' => ['tr' => 'Sedir'], 'slug' => ['tr' => 'sedir-notasi'], 'tier' => 2, 'content' => ['tr' => ['smell' => [['paragraph' => 'Odunsu ve sıcak.']]]]])
            ->call('create')
            ->assertHasNoFormErrors();
        $note = ScentNote::query()->where('slug->tr', 'sedir-notasi')->firstOrFail();
        $content = $note->getTranslations('content');
        $this->assertArrayHasKey('tr', $content);
        $this->assertArrayNotHasKey('en', $content);

        Livewire::test(CreateScentNote::class)
            ->fillForm(['name' => ['tr' => 'Kısa'], 'slug' => ['tr' => 'kisa-notasi'], 'tier' => 0])
            ->call('create');
        $this->assertEmpty(ScentNote::query()->where('slug->tr', 'kisa-notasi')->firstOrFail()->getTranslations('content'));
    }

    public function test_note_slug_must_be_unique_among_notes(): void
    {
        $existing = ScentNote::factory()->create();

        Livewire::test(CreateScentNote::class)
            ->fillForm(['name' => ['tr' => 'Başka'], 'slug' => ['tr' => $existing->translate('slug', 'tr')]])
            ->call('create')
            ->assertHasFormErrors(['slug.tr']);
    }

    public function test_note_table_filters_actions_and_bulk_actions(): void
    {
        $this->assertListHas(ListScentNotes::class, columns: ['name', 'scentFamily', 'tier', 'products_count', 'has_page', 'is_published', 'updated_at'], filters: ['scent_family_id', 'tier', 'is_published', 'has_page'], rowActions: ['view', 'edit', 'storefront'], bulkActions: ['publish', 'unpublish', 'delete']);

        $note = ScentNote::factory()->create(['is_published' => false]);
        Livewire::test(ListScentNotes::class)->selectTableRecords([$note->getKey()])->callAction(TestAction::make('publish')->table()->bulk());
        $this->assertTrue($note->fresh()->is_published);
        Livewire::test(ListScentNotes::class)->selectTableRecords([$note->getKey()])->callAction(TestAction::make('unpublish')->table()->bulk());
        $this->assertFalse($note->fresh()->is_published);
    }

    public function test_a_note_used_by_a_product_is_not_deleted(): void
    {
        $note = ScentNote::factory()->create();
        $product = Product::factory()->withDefaultVariant()->create();
        $product->notes()->attach($note->getKey(), ['tier' => 'top', 'sort' => 0]);
        $free = ScentNote::factory()->create();

        Livewire::test(EditScentNote::class, ['record' => $note->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelExists($note);

        Livewire::test(EditScentNote::class, ['record' => $free->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelMissing($free);
    }

    // ---- scents.md --------------------------------------------------------

    public function test_scent_form_fields_and_validation(): void
    {
        $this->assertFormHasFields(CreateScent::class, [
            'name.tr', 'name.en', 'slug.tr', 'slug.en', 'scent_family_id', 'lead.tr', 'lead.en', 'is_active', 'shape', 'tone', 'pairs',
            'content.tr.journey_intro', 'content.tr.rooms', 'content.tr.story', 'content.tr.faq', 'content.en.journey_intro', 'content.en.rooms', 'content.en.story', 'content.en.faq',
            'seo_title.tr', 'seo_title.en', 'seo_description.tr', 'seo_description.en',
        ]);

        Livewire::test(CreateScent::class)->fillForm(['name' => ['tr' => ''], 'slug' => ['tr' => 'x']])->call('create')->assertHasFormErrors(['name.tr' => 'required']);
        Livewire::test(CreateScent::class)->fillForm(['name' => ['tr' => str_repeat('a', 81)], 'slug' => ['tr' => 'uzun']])->call('create')->assertHasFormErrors(['name.tr' => 'max']);
    }

    public function test_a_scent_may_not_take_a_products_address_or_a_reserved_word(): void
    {
        $product = Product::factory()->withDefaultVariant()->create();

        Livewire::test(CreateScent::class)->fillForm(['name' => ['tr' => 'Yeni'], 'slug' => ['tr' => $product->translate('slug', 'tr')]])->call('create')->assertHasFormErrors(['slug.tr']);
        Livewire::test(CreateScent::class)->fillForm(['name' => ['tr' => 'Yeni'], 'slug' => ['tr' => 'admin']])->call('create')->assertHasFormErrors(['slug.tr']);
    }

    public function test_scent_table_filters_actions_and_delete_guard(): void
    {
        $this->assertListHas(ListScents::class, columns: ['name', 'scentFamily', 'products_count', 'is_active', 'updated_at'], filters: ['scent_family_id', 'is_active'], rowActions: ['view', 'edit', 'storefront'], bulkActions: ['delete']);

        $used = Scent::factory()->create();
        Product::factory()->withDefaultVariant()->create(['scent_id' => $used->getKey()]);

        Livewire::test(EditScent::class, ['record' => $used->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertNull($used->fresh()->deleted_at);
    }

    // ---- occasions.md -----------------------------------------------------

    public function test_occasion_roles_and_pages(): void
    {
        $this->assertOnlyRolesOpen(OccasionResource::getUrl('index'), [UserRole::Admin, UserRole::Editor]);
        $this->actingAsAdmin();
        $this->assertSame(['index', 'create', 'edit'], array_keys(OccasionResource::getPages()));
    }

    public function test_occasion_form_fields_key_locked_and_unique(): void
    {
        $this->assertFormHasFields(CreateOccasion::class, ['key', 'next_date', 'name.tr', 'name.en', 'description.tr', 'description.en', 'icon', 'sort', 'default_on']);

        $occasion = Occasion::factory()->create(['key' => 'mothers_day']);
        $this->assertTrue($this->formField(Livewire::test(EditOccasion::class, ['record' => $occasion->getRouteKey()]), 'key')->isDisabled());

        Livewire::test(CreateOccasion::class)->fillForm(['key' => 'mothers_day', 'name' => ['tr' => 'Aynı']])->call('create')->assertHasFormErrors(['key']);
        Livewire::test(CreateOccasion::class)->fillForm(['key' => 'Büyük Harf', 'name' => ['tr' => 'Kötü']])->call('create')->assertHasFormErrors(['key']);
    }

    public function test_occasion_table_columns_filter_actions_and_marker_for_a_missing_date(): void
    {
        $this->assertListHas(ListOccasions::class, columns: ['name', 'next_date', 'default_on', 'reminders_count'], filters: ['default_on'], rowActions: ['edit', 'delete'], bulkActions: ['delete']);
        $this->assertFalse(Livewire::test(ListOccasions::class)->instance()->getTable()->isPaginated());
        $this->assertTrue(Livewire::test(ListOccasions::class)->instance()->getTable()->isReorderable());
        $this->assertSame([], array_filter(array_keys(Livewire::test(ListOccasions::class)->instance()->getTable()->getFlatActions()), fn (string $name): bool => str_contains($name, 'send')));

        $dated = Occasion::factory()->create(['next_date' => now()->addMonth()]);
        $undated = Occasion::factory()->create(['next_date' => now()->subDay()]);

        Livewire::test(ListOccasions::class)->assertSee('Tarih girilmeli');
    }

    public function test_deleting_an_occasion_keeps_its_reminders_and_only_the_administrator_deletes(): void
    {
        $occasion = Occasion::factory()->create();
        $reminder = Reminder::factory()->create(['occasion_id' => $occasion->getKey()]);

        $this->actingAsAdmin(UserRole::Editor);
        Livewire::test(ListOccasions::class)->assertTableActionHidden('delete', $occasion);

        $this->actingAsAdmin();
        Livewire::test(ListOccasions::class)->callAction(TestAction::make('delete')->table($occasion));

        $this->assertModelMissing($occasion);
        $this->assertModelExists($reminder);
        $this->assertNull($reminder->fresh()->occasion_id);
    }

    public function test_a_bayram_moves_to_the_listed_date_and_stays_marked_when_its_year_is_missing(): void
    {
        $occasion = Occasion::factory()->create(['key' => 'ramadan_bayram', 'next_date' => '2026-03-20']);

        $this->assertTrue($occasion->advance(CarbonImmutable::parse('2026-12-20')));
        $this->assertSame('2027-03-10', $occasion->fresh()->next_date->toDateString());

        $stuck = Occasion::factory()->create(['key' => 'kurban_bayram', 'next_date' => '2027-05-16']);
        $today = CarbonImmutable::parse('2027-12-20');
        $this->assertFalse($stuck->advance($today));
        $this->assertSame('2027-05-16', $stuck->fresh()->next_date->toDateString());
        $this->assertTrue($stuck->fresh()->needsDate($today));
    }

    public function test_duplicating_a_coupon_makes_a_passive_unused_copy_with_a_new_code(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'KIS15', 'is_active' => true, 'used_count' => 4]);

        Livewire::test(ListCoupons::class)->callAction(TestAction::make('duplicate')->table($coupon));

        $copy = Coupon::query()->where('code', 'KIS15-2')->firstOrFail();
        $this->assertFalse($copy->is_active);
        $this->assertSame(0, $copy->used_count);
        $this->assertNull($copy->order_id);

        Livewire::test(ListCoupons::class)->callAction(TestAction::make('duplicate')->table($coupon));
        $this->assertTrue(Coupon::query()->where('code', 'KIS15-3')->exists());
    }

    /** scents satır 7. */
    public function test_a_scent_groups_all_forms_of_one_fragrance_and_keeps_a_root_address(): void
    {
        $this->assertContains(HasRootSlug::class, class_uses_recursive(Scent::class));
        $this->assertInstanceOf(Relation::class, (new Scent)->products());
        $this->assertSame(['candle', 'reed_diffuser', 'room_spray', 'refill'], array_values(array_intersect(['candle', 'reed_diffuser', 'room_spray', 'refill'], array_map(fn ($t) => $t->value, ProductType::cases()))));
    }

    /** occasions satır 26: elle gönderim eylemi yok, e-posta zamanlanmış komutla. */
    public function test_the_occasion_list_has_no_send_action_and_the_reminder_command_is_scheduled(): void
    {
        $this->actingAsAdmin();
        Occasion::factory()->create();

        Livewire::test(ListOccasions::class)->assertTableActionDoesNotExist('send')->assertTableActionDoesNotExist('remind');
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'reminders:send'));
        $this->assertNotNull($event);
    }
}
