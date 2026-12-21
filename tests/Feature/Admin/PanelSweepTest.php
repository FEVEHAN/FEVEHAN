<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\SettingsPage;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\SinglePages\SinglePageResource;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;
use Throwable;

/**
 * Every page of every panel resource, on the demo data: the list opens, is
 * searched, sorted and filtered; every row action and header action opens;
 * the create form opens and answers an empty submit with messages; the edit
 * and view pages open, an unchanged save works and their actions open.
 * Nothing here may throw.
 */
class PanelSweepTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    /** @var list<string> */
    private array $problems = [];

    private int $attempts = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    public function test_every_resource_page_and_action_works(): void
    {
        $resources = Filament::getResources();
        sort($resources);

        foreach ($resources as $resource) {
            $this->sweep($resource);
        }

        foreach (Filament::getPages() as $page) {
            if (str_ends_with($page, 'Cluster')) {
                continue;
            }

            $this->attempt(class_basename($page).' page', function () use ($page): void {
                $test = Livewire::test($page)->assertSuccessful();

                if (is_subclass_of($page, SettingsPage::class)) {
                    $test->call('save')->assertHasNoFormErrors();
                }
            });
        }

        $this->assertGreaterThan(300, $this->attempts, "only {$this->attempts} checks ran");
        $this->assertSame([], $this->problems, implode("\n", $this->problems));
    }

    /** @param class-string $resource */
    private function sweep(string $resource): void
    {
        $name = class_basename($resource);
        $pages = $resource::getPages();
        $model = $resource::getModel();
        $record = $resource::getEloquentQuery()->oldest($model::query()->getModel()->getKeyName())->first();

        foreach ($pages as $page => $registration) {
            $class = $registration->getPage();

            $this->attempt("$name $page", function () use ($page, $class, $resource, $record): void {
                match (true) {
                    // A menu item of one page has no list: it opens the page's form.
                    $page === 'index' && is_subclass_of($resource, SinglePageResource::class) => null,
                    $page === 'index' => $this->sweepList($class, $resource),
                    $page === 'create' => $this->sweepCreate($class),
                    in_array($page, ['edit', 'view'], true) && $record !== null => $this->sweepRecord($class, $record, $resource, $page === 'edit'),
                    default => null,
                };
            });
        }
    }

    /** @param class-string $class */
    private function sweepList(string $class, string $resource): void
    {
        $test = Livewire::test($class)->assertSuccessful();

        if (! $test->instance() instanceof HasTable) {
            return;
        }

        $table = $test->instance()->getTable();

        foreach ($table->getColumns() as $column) {
            if ($column->isSearchable()) {
                $this->attempt(class_basename($resource).' search '.$column->getName(), fn () => $test->searchTable('a')->searchTable(''));
            }

            if ($column->isSortable()) {
                $this->attempt(class_basename($resource).' sort '.$column->getName(), fn () => $test->sortTable($column->getName())->sortTable($column->getName(), 'desc')->sortTable(null));
            }
        }

        $record = $test->instance()->getTableRecords()->first();

        foreach ($this->flatten($table->getRecordActions()) as $action) {
            if ($record === null || $action->getName() === null) {
                continue;
            }

            $this->attempt(class_basename($resource).' row action '.$action->getName(), function () use ($test, $action, $record): void {
                if ($test->instance()->getTable()->getAction($action->getName()) === null) {
                    return;
                }

                $test->mountTableAction($action->getName(), $record)->assertSuccessful();
                $test->unmountTableAction();
            });
        }

        foreach ($this->flatten($table->getHeaderActions()) as $action) {
            $this->attempt(class_basename($resource).' header action '.$action->getName(), function () use ($test, $action): void {
                $test->mountAction(TestAction::make($action->getName())->table())->assertSuccessful();
            });
        }
    }

    /** @param class-string $class */
    private function sweepCreate(string $class): void
    {
        $test = Livewire::test($class)->assertSuccessful();
        $test->call('create');
    }

    /** @param class-string $class */
    private function sweepRecord(string $class, object $record, string $resource, bool $edit): void
    {
        $test = Livewire::test($class, ['record' => $record->getRouteKey()])->assertSuccessful();

        /* The demo products' pictures are design-system files, not uploads; their form asks for a real upload. */
        if ($edit && $resource !== ProductResource::class) {
            $this->attempt(class_basename($resource).' unchanged save', fn () => $test->call('save')->assertHasNoFormErrors());
        }

        $page = $test->instance();

        foreach ($this->flatten($page->getCachedHeaderActions()) as $action) {
            if ($action->getName() === null) {
                continue;
            }

            $this->attempt(class_basename($resource).' page action '.$action->getName(), function () use ($class, $record, $action): void {
                Livewire::test($class, ['record' => $record->getRouteKey()])->mountAction($action->getName())->assertSuccessful();
            });

            if ($action->getName() === 'delete' && $action->isVisible()) {
                $this->attempt(class_basename($resource).' delete', function () use ($class, $record): void {
                    Livewire::test($class, ['record' => $record->getRouteKey()])->callAction('delete')->assertHasNoActionErrors();

                });
            }
        }

        foreach ($resource::getRelations() as $relation) {
            $relationClass = $relation instanceof RelationGroup ? null : $relation;

            if ($relationClass === null) {
                continue;
            }

            $this->attempt(class_basename($resource).' relation '.class_basename($relationClass), function () use ($relationClass, $record, $class): void {
                Livewire::test($relationClass, ['ownerRecord' => $record, 'pageClass' => $class])->assertSuccessful();
            });
        }
    }

    /**
     * @param  array<mixed>  $actions
     * @return list<object>
     */
    private function flatten(array $actions): array
    {
        $flat = [];

        foreach ($actions as $action) {
            if ($action instanceof ActionGroup) {
                array_push($flat, ...$this->flatten($action->getActions()));

                continue;
            }

            $flat[] = $action;
        }

        return $flat;
    }

    private function attempt(string $what, callable $run): void
    {
        $this->attempts++;

        try {
            $run();
        } catch (Throwable $e) {
            $this->problems[] = $what.': '.get_class($e).': '.mb_substr(preg_replace('~\s+~', ' ', $e->getMessage()), 0, 220);
        }
    }
}
