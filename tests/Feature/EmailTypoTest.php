<?php

namespace Tests\Feature;

use App\Support\EmailTypo;
use Tests\TestCase;

class EmailTypoTest extends TestCase
{
    public function test_common_domain_typo_is_corrected(): void
    {
        $this->assertSame('elif@gmail.com', EmailTypo::correction('elif@gmial.com'));
        $this->assertSame('a@hotmail.com', EmailTypo::correction('a@HOTMAIL.con'));
    }

    public function test_valid_or_unknown_address_has_no_suggestion(): void
    {
        $this->assertNull(EmailTypo::correction('elif@gmail.com'));
        $this->assertNull(EmailTypo::correction('elif@sirket.com.tr'));
        $this->assertNull(EmailTypo::correction(null));
        $this->assertNull(EmailTypo::suggestion('x', 'email'));
    }

    public function test_suggestion_is_a_fill_button_for_the_field(): void
    {
        $html = (string) EmailTypo::suggestion('elif@gmial.com', 'email');

        $this->assertStringContainsString('data-fill="email"', $html);
        $this->assertStringContainsString('data-value="elif@gmail.com"', $html);
    }
}
