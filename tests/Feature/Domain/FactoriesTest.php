<?php

namespace Tests\Feature\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every model's factory makes a record the database accepts (required
 * columns, foreign keys, uniques), so the other areas' tests can build
 * on them.
 */
class FactoriesTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, array{class-string<Model>}> */
    public static function models(): array
    {
        $models = [];

        foreach (glob(dirname(__DIR__, 3).'/app/Models/*.php') ?: [] as $path) {
            $class = 'App\\Models\\'.basename($path, '.php');
            $models[class_basename($class)] = [$class];
        }

        return $models;
    }

    /** @param  class-string<Model>  $class */
    #[DataProvider('models')]
    public function test_factory_creates_a_record_the_database_accepts(string $class): void
    {
        $models = $class::factory()->count(2)->create();

        $this->assertCount(2, $models);
        $models->each(fn (Model $model) => $this->assertModelExists($model));
    }
}
