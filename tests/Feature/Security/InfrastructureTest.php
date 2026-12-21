<?php

namespace Tests\Feature\Security;

use App\Domain\Catalog\ProductSearch;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Scout\EngineManager;
use Meilisearch\Client;
use Meilisearch\Endpoints\Indexes;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InfrastructureTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function people(): array
    {
        return [
            'administrator' => [['is_admin' => true, 'role' => UserRole::Admin], true],
            'editor' => [['is_admin' => true, 'role' => UserRole::Editor], false],
            'support' => [['is_admin' => true, 'role' => UserRole::Support], false],
            'administrator without the panel' => [['is_admin' => false, 'role' => UserRole::Admin], false],
        ];
    }

    /** @param  array<string, mixed>  $attributes */
    #[DataProvider('people')]
    public function test_only_the_administrator_opens_horizon(array $attributes, bool $allowed): void
    {
        $user = User::factory()->create();
        $user->forceFill($attributes)->save();

        $this->assertSame($allowed, Gate::forUser($user)->allows('viewHorizon'));
        $this->actingAs($user)->get('/horizon')->assertStatus($allowed ? 200 : 403);
    }

    public function test_a_guest_does_not_open_horizon(): void
    {
        $this->get('/horizon')->assertForbidden();
    }

    public function test_meilisearch_is_asked_for_every_hit_of_every_word(): void
    {
        $this->assertSame(['search_text'], config('scout.meilisearch.index-settings')[Product::class]['searchableAttributes']);

        $index = Mockery::mock(Indexes::class);
        $index->shouldReceive('rawSearch')
            ->with('amber', Mockery::on(fn (array $options): bool => $options['matchingStrategy'] === 'all' && $options['hitsPerPage'] ?? $options['limit'] >= 1000))
            ->andReturn(['hits' => [['id' => 7], ['id' => 9]], 'estimatedTotalHits' => 2]);
        $index->shouldReceive('rawSearch')->with('mum', Mockery::any())->andReturn(['hits' => [['id' => 9]], 'estimatedTotalHits' => 1]);
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('index')->andReturn($index);
        $this->app->instance(Client::class, $client);
        config(['scout.driver' => 'meilisearch']);
        $this->app->forgetInstance(EngineManager::class);

        $this->assertSame([9], app(ProductSearch::class)->matchingIds([['amber'], ['mum']])->all());
    }
}
