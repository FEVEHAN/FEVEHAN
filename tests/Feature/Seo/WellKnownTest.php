<?php

namespace Tests\Feature\Seo;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WellKnownTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_txt_names_the_contact_and_a_future_expiry(): void
    {
        config(['shop.company.email' => 'info@fevehan.com', 'shop.url' => 'https://fevehan.com', 'shop.security_contact' => null]);

        $body = $this->get('/.well-known/security.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->getContent();

        $this->assertStringContainsString("Contact: mailto:info@fevehan.com\n", $body);
        $this->assertStringContainsString('Canonical: https://fevehan.com/.well-known/security.txt', $body);
        preg_match('/Expires: (\S+)/', $body, $match);
        $this->assertTrue(strtotime($match[1]) > now()->addMonths(11)->timestamp);
    }

    public function test_change_password_leads_to_the_security_page_without_a_slash_detour(): void
    {
        $this->get('/.well-known/change-password')->assertStatus(302)->assertRedirect(route('account-security'));
    }
}
