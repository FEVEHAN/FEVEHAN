<?php

namespace Tests\Feature\Domain;

use App\Rules\NationalId;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NationalIdTest extends TestCase
{
    public function test_accepts_a_number_with_valid_check_digits(): void
    {
        $validator = Validator::make(['national_id' => '10000000146'], ['national_id' => [new NationalId]]);

        $this->assertTrue($validator->passes());
    }

    /** @return array<string, array{string}> */
    public static function invalidNumbers(): array
    {
        return [
            'wrong last digit' => ['10000000147'],
            'wrong tenth digit' => ['10000000156'],
            'starts with zero' => ['01234567890'],
            'ten digits' => ['1000000014'],
            'letters' => ['1000000014a'],
            'sequence' => ['12345678901'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_rejects_an_invalid_number(string $number): void
    {
        $validator = Validator::make(['national_id' => $number], ['national_id' => [new NationalId]]);

        $this->assertTrue($validator->fails());
    }
}
