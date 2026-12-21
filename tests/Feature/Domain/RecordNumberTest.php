<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\RecordNumber;
use App\Models\ContactRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecordNumberTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_numbers_count_up_per_prefix_within_the_year(): void
    {
        $this->travelTo('2026-12-18 10:00:00');

        $first = RecordNumber::next('ORD');
        $second = RecordNumber::next('ORD');
        $other = RecordNumber::next('IAD');

        $this->assertSame('ORD-2026-000001', $first);
        $this->assertSame('ORD-2026-000002', $second);
        $this->assertSame('IAD-2026-000001', $other);
    }

    public function test_a_new_year_starts_the_count_again(): void
    {
        $this->travelTo('2026-12-31 23:00:00');
        RecordNumber::next('ORD');
        $this->travelTo('2027-01-01 00:10:00');

        $number = RecordNumber::next('ORD');

        $this->assertSame('ORD-2027-000001', $number);
    }

    public function test_customer_numbers_have_no_year(): void
    {
        $this->travelTo('2026-12-18 10:00:00');

        $number = RecordNumber::next('mus');

        $this->assertSame('MUS-000001', $number);
    }

    public function test_reserve_moves_the_counter_past_an_existing_number(): void
    {
        $this->travelTo('2026-12-18 10:00:00');
        RecordNumber::reserve('ORD-2026-000321');
        RecordNumber::reserve('ORD-2026-000100');

        $number = RecordNumber::next('ORD');

        $this->assertSame('ORD-2026-000322', $number);
    }

    public function test_rejects_an_unknown_prefix(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RecordNumber::next('XYZ');
    }

    public function test_parse_reads_prefix_year_and_value(): void
    {
        $this->assertSame(['prefix' => 'ORD', 'year' => 2026, 'value' => 318], RecordNumber::parse('ord-2026-000318'));
        $this->assertSame(['prefix' => 'MUS', 'year' => 0, 'value' => 123], RecordNumber::parse('MUS-000123'));
    }

    /** @return array<string, array{string}> */
    public static function malformedNumbers(): array
    {
        return [
            'unknown prefix' => ['ABC-2026-000001'],
            'yearless prefix with a year' => ['MUS-2026-000123'],
            'yearly prefix without a year' => ['ORD-000318'],
            'not a number' => ['siparis'],
        ];
    }

    #[DataProvider('malformedNumbers')]
    public function test_parse_returns_null_for_a_malformed_number(string $number): void
    {
        $this->assertNull(RecordNumber::parse($number));
    }

    public function test_models_receive_their_number_on_create(): void
    {
        $this->travelTo('2026-12-18 10:00:00');

        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create();
        $request = ContactRequest::factory()->create();

        $this->assertSame('ORD-2026-000001', $order->number);
        $this->assertSame('TLP-2026-000001', $request->number);
        $this->assertSame('MUS-000001', $user->customer_number);
    }
}
