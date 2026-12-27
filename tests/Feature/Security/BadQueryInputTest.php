<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BadQueryInputTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function addresses(): array
    {
        return [
            'array search words' => ['/arama/?q[]=a&sort[]=b'],
            'absurd search page' => ['/arama/?q=mum&page=99999999999999999999'],
            'absurd journal page' => ['/blog/?page=99999999999999999999'],
            'absurd district' => ['/adres/district/99999999999999999999.json'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_bad_input_is_never_a_server_error(string $address): void
    {
        $this->assertLessThan(500, $this->get($address)->getStatusCode());
    }
}
