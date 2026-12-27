<?php

namespace Database\Factories\Core\Addressbook;

use App\Core\Addressbook\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @template TContact of Contact
 *
 * @extends Factory<TContact>
 */
class ContactFactory extends Factory
{
    /** @var class-string<TContact> */
    protected $model = Contact::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company' => fake()->company(),
            'name' => fake()->name(),
            'street' => fake()->streetName(),
            'house_number' => (string) fake()->numberBetween(1, 120),
            'postal_code' => (string) fake()->numberBetween(1000, 9658),
            'city' => fake()->city(),
            'country' => 'CH',
            'email' => fake()->safeEmail(),
            'locale' => 'de',
        ];
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
