<?php

namespace Tests\Feature\Domain;

use App\Rules\TaxId;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaxIdTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function validNumbers(): array
    {
        return [
            'company tax number' => ['1234567890'],
            'another company tax number' => ['4840847211'],
            'sole trader national id' => ['10000000146'],
        ];
    }

    #[DataProvider('validNumbers')]
    public function test_accepts_a_valid_tax_number_or_national_id(string $number): void
    {
        $validator = Validator::make(['tax_number' => $number], ['tax_number' => [new TaxId]]);

        $this->assertTrue($validator->passes());
    }

    /** @return array<string, array{string}> */
    public static function invalidNumbers(): array
    {
        return [
            'wrong check digit' => ['1234567891'],
            'nine digits' => ['123456789'],
            'invalid national id' => ['10000000147'],
            'letters' => ['12345678a0'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_rejects_an_invalid_number(string $number): void
    {
        $validator = Validator::make(['tax_number' => $number], ['tax_number' => [new TaxId]]);

        $this->assertTrue($validator->fails());
    }
}
