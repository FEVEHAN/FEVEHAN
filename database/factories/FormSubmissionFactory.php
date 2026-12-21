<?php

namespace Database\Factories;

use App\Enums\FormType;
use App\Enums\RequestStatus;
use App\Models\FormSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormSubmission>
 */
class FormSubmissionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => FormType::Wholesale,
            'name' => fake()->firstName().' '.fake()->lastName(),
            'email' => fake()->safeEmail(),
            'phone' => '+905'.fake()->numerify('#########'),
            'company' => fake()->company(),
            'data' => ['message' => 'Mağazamızda satmak için toptan fiyat listesi rica ediyoruz.', 'city' => 'İzmir'],
            'locale' => 'tr',
            'status' => RequestStatus::Received,
            'ip_address' => fake()->ipv4(),
        ];
    }

    public function ofType(FormType $type): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
        ]);
    }
}
