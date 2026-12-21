<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestRedirectCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sign_in_redirect_for_a_guest_is_never_stored(): void
    {
        $response = $this->get('/hesabim/');

        $response->assertRedirect(route('login'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
