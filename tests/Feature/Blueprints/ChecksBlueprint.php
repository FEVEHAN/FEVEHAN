<?php

namespace Tests\Feature\Blueprints;

use App\Enums\UserRole;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;

/**
 * Shared checks for the blueprint tests (docs/40-blueprints/*.md): a plan's
 * form fields, table columns, filters and actions must exist on the page.
 */
trait ChecksBlueprint
{
    use ActsAsPanelUser;

    /** @param  list<string>  $fields */
    protected function assertFormHasFields(string $page, array $fields, array $mount = []): void
    {
        $component = Livewire::test($page, $mount);
        $found = [];
        $walk = function (iterable $components) use (&$walk, &$found): void {
            foreach ($components as $child) {
                if (method_exists($child, 'getName') && method_exists($child, 'getStatePath') && $child->getName() !== null) {
                    $found[] = $child->getStatePath(false);
                }

                if (method_exists($child, 'getChildComponents')) {
                    $walk($child->getChildComponents());
                }
            }
        };
        $walk($component->instance()->getSchema('form')->getComponents());

        foreach ($fields as $field) {
            $this->assertContains($field, $found, "Form field [{$field}] is missing on {$page}");
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $filters
     * @param  list<string>  $rowActions
     * @param  list<string>  $bulkActions
     * @param  list<string>  $headerActions
     */
    protected function assertListHas(string $page, array $columns = [], array $filters = [], array $rowActions = [], array $bulkActions = [], array $headerActions = []): void
    {
        $component = Livewire::test($page);

        foreach ($columns as $column) {
            $component->assertTableColumnExists($column);
        }

        foreach ($filters as $filter) {
            $component->assertTableFilterExists($filter);
        }

        foreach ($rowActions as $action) {
            $component->assertTableActionExists($action);
        }

        foreach ($bulkActions as $action) {
            $component->assertTableBulkActionExists($action);
        }

        foreach ($headerActions as $action) {
            $component->assertActionExists($action);
        }
    }

    /** The form field (or component) of a page by its state path, found even inside tabs and sections. */
    protected function formField(Testable $component, string $path): object
    {
        $result = null;
        $walk = function (iterable $components) use (&$walk, &$result, $path): void {
            foreach ($components as $child) {
                if (method_exists($child, 'getName') && method_exists($child, 'getStatePath') && $child->getName() !== null && $child->getStatePath(false) === $path) {
                    $result = $child;
                }

                if (method_exists($child, 'getChildComponents')) {
                    $walk($child->getChildComponents());
                }
            }
        };
        $walk($component->instance()->getSchema('form')->getComponents());
        $this->assertNotNull($result, "Form field [{$path}] is missing");

        return $result;
    }

    /**
     * Who may open a resource list: the roles named see it (200), every other panel role and a customer get 403.
     *
     * @param  list<UserRole>  $allowed
     */
    protected function assertOnlyRolesOpen(string $url, array $allowed): void
    {
        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::Customer) {
                continue;
            }

            $this->actingAsAdmin($role);
            in_array($role, $allowed, true) ? $this->get($url)->assertOk() : $this->get($url)->assertForbidden();
        }

        $this->actingAsCustomer();
        $this->get($url)->assertForbidden();
    }
}
