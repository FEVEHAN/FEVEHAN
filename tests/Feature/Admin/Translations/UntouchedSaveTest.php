<?php

namespace Tests\Feature\Admin\Translations;

use App\Models\Setting;
use App\Support\Localization\Locales;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Admin\Translations\Concerns\SnapshotsTranslations;
use Tests\TestCase;
use Throwable;

/**
 * Every record of every content resource, on the fully translated demo
 * data: its edit form is opened and saved without a touch, and nothing
 * stored may change in either language (the JSON byte for byte, the slugs
 * and old addresses row for row). Once with English on, once with English
 * off: the form then has no English field and the stored English stays.
 */
class UntouchedSaveTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase, SnapshotsTranslations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();

        /* The demo products' pictures are design-system files, not uploads; the form would ask for a real upload. */
        DB::table('product_images')->delete();
    }

    public function test_an_untouched_save_changes_nothing_in_either_language(): void
    {
        $this->assertNothingChanges();
    }

    public function test_an_untouched_save_keeps_the_stored_english_while_english_is_off(): void
    {
        Setting::put('languages', ['en' => ['name' => 'English', 'region' => 'International', 'active' => false]]);
        $this->assertSame(['tr'], Locales::all());

        $this->assertNothingChanges();
    }

    /**
     * The first save may write a hand-written page text in the editor's own form (no line breaks between
     * blocks, an anchor on every heading): the words stay the same. From then on a save changes nothing at all.
     */
    private function assertNothingChanges(): void
    {
        $words = fn (): array => DB::table('pages')->pluck('body', 'id')
            ->map(fn (?string $body): string => (string) preg_replace('/\s+/u', '', html_entity_decode(strip_tags(implode(' ', (array) json_decode((string) $body, true))))))
            ->all();
        $before = $words();

        [$saved, $problems] = $this->saveEverything();
        $problems = array_values(array_filter($problems, fn (string $line): bool => preg_match('/: pages#\d+\.body › /', $line) !== 1));

        $this->assertGreaterThan(60, $saved, "only {$saved} records were saved");
        $this->assertSame([], $problems, implode("\n", $problems));
        $this->assertSame($before, $words());

        [, $problems] = $this->saveEverything();

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /** @return array{0: int, 1: list<string>} */
    private function saveEverything(): array
    {
        $saved = 0;
        $problems = [];
        $resources = Filament::getResources();
        sort($resources);

        foreach ($resources as $resource) {
            $model = $resource::getModel();
            $page = ($resource::getPages()['edit'] ?? null)?->getPage();

            if ($page === null || ! in_array((new $model)->getTable(), $this->translatedTables, true)) {
                continue;
            }

            foreach ($resource::getEloquentQuery()->get() as $record) {
                /** @var Model $record */
                $name = class_basename($resource).' #'.$record->getKey();
                $before = $this->snapshot();

                try {
                    $test = Livewire::test($page, ['record' => $record->getRouteKey()]);

                    if ($test->effects['redirect'] ?? null) {
                        continue;
                    }

                    $test->call('save')->assertHasNoFormErrors();
                } catch (Throwable $exception) {
                    $problems[] = "{$name}: ".$exception::class.': '.mb_substr($exception->getMessage(), 0, 400);

                    continue;
                }

                $saved++;

                foreach ($this->differences($before, $this->snapshot()) as $line) {
                    $problems[] = "{$name}: {$line}";
                }
            }
        }

        return [$saved, $problems];
    }
}
