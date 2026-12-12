<?php

namespace Database\Factories;

use App\Enums\SavingsGoalStatus;
use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavingsGoal>
 */
class SavingsGoalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'wallet_id' => null,
            'name' => fake()->randomElement(['Emergency Fund', 'New Laptop', 'Summer Trip', 'Home Deposit']),
            'target_amount' => '1000.00',
            'current_amount' => '250.00',
            'target_date' => now()->addMonths(6)->toDateString(),
            'status' => SavingsGoalStatus::Active,
            'color' => '#0F766E',
        ];
    }
}
