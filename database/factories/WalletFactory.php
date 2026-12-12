<?php

namespace Database\Factories;

use App\Enums\WalletStatus;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Main Wallet',
            'currency' => 'USD',
            'balance' => number_format(fake()->randomFloat(2, 100, 5000), 2, '.', ''),
            'status' => WalletStatus::Active,
            'is_primary' => true,
        ];
    }

    public function frozen(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WalletStatus::Frozen,
        ]);
    }

    public function secondary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => fake()->randomElement(['Travel Vault', 'Daily Spending', 'Side Hustle']),
            'is_primary' => false,
        ]);
    }
}
