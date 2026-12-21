<?php

namespace Tests\Feature\Blueprints;

use App\Filament\Resources\Policies\PolicyResource;
use App\Filament\Resources\Policies\Widgets\PoliciesTable;
use App\Filament\Resources\ServicePages\Pages\ListServicePages;
use App\Filament\Resources\SinglePages\SinglePageResource;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every column, filter and action label the panel really shows on a list
 * page must be named in the resource's blueprint (docs/40-blueprints),
 * and every form field label on its create / edit page too.
 */
class DocLabelsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    /** Filament's own standard labels (soft-delete filter, bulk delete and restore). */
    private const GENERIC = ['Silinmiş kayıtlar', 'Seçilenleri sil', 'Seçileni geri yükle', 'Seçiliyi kalıcı olarak sil', 'Gelişmiş Süzgeç'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    /** @return array<string, array{0: string, 1: class-string<resource>}> */
    public static function resources(): array
    {
        $cases = [];

        foreach (glob(dirname(__DIR__, 3).'/app/Filament/Resources/*/*Resource.php') as $file) {
            $dir = basename(dirname($file));
            $class = 'App\\Filament\\Resources\\'.$dir.'\\'.basename($file, '.php');
            $cases[Str::kebab($dir)] = [Str::kebab($dir), $class];
        }

        return $cases;
    }

    private function doc(string $name): string
    {
        $path = dirname(__DIR__, 4).'/docs/40-blueprints/'.$name.'.md';
        $this->assertFileExists($path);

        return mb_strtolower(str_replace(['’', '“', '”'], ["'", '"', '"'], (string) file_get_contents($path)));
    }

    /** @param  list<string>  $labels */
    private function assertDocNames(string $doc, array $labels, string $what): void
    {
        $missing = [];

        foreach (array_unique($labels) as $label) {
            if (in_array($label, self::GENERIC, true)) {
                continue;
            }

            $needle = mb_strtolower(str_replace(['’', '“', '”'], ["'", '"', '"'], $label));

            if ($needle !== '' && ! str_contains($doc, $needle)) {
                $missing[] = $label;
            }
        }

        $this->assertSame([], $missing, $what.' not named in the blueprint: '.implode(' | ', $missing));
    }

    #[DataProvider('resources')]
    public function test_the_list_page_labels_are_named_in_the_blueprint(string $name, string $resource): void
    {
        $doc = $this->doc($name);
        $pages = $resource::getPages();
        $this->assertArrayHasKey('index', $pages);

        $page = match (true) {
            // A menu item that opens one page's form: its list is the service pages'.
            is_subclass_of($resource, SinglePageResource::class) => ListServicePages::class,
            // Two cards on the page, one table each with the same columns.
            $resource === PolicyResource::class => PoliciesTable::class,
            default => $pages['index']->getPage(),
        };
        $table = Livewire::test($page)->instance()->getTable();
        $labels = [];

        foreach ($table->getColumns() as $column) {
            $labels[] = (string) $column->getLabel();
        }

        $this->assertDocNames($doc, $labels, 'column');

        $labels = [];

        foreach ($table->getFilters() as $filter) {
            $labels[] = (string) $filter->getLabel();
        }

        $this->assertDocNames($doc, $labels, 'filter');

        $labels = [];

        foreach ([...$table->getFlatActions(), ...$table->getFlatBulkActions()] as $action) {
            try {
                $label = $action->getLabel();
            } catch (\TypeError) {
                $label = null;
            }

            $labels[] = is_string($label) ? $label : '';
        }

        $this->assertDocNames($doc, $labels, 'action');
    }
}
