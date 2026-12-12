<?php

namespace Database\Factories;

use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'wallet_id' => Wallet::factory(),
            'category_id' => Category::factory(),
            'transfer_id' => null,
            'type' => TransactionType::Expense,
            'amount' => number_format(fake()->randomFloat(2, 5, 250), 2, '.', ''),
            'balance_after' => '1000.00',
            'description' => fake()->sentence(3),
            'occurred_at' => fake()->dateTimeBetween('-30 days', 'now'),
            'reference' => 'TXN-'.Str::upper(Str::random(10)),
            'metadata' => null,
        ];
    }

    public function income(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => TransactionType::Income,
            'category_id' => Category::factory()->income(),
        ]);
    }
}
