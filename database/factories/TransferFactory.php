<?php

namespace Database\Factories;

use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transfer>
 */
class TransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sender_user_id' => User::factory(),
            'receiver_user_id' => User::factory(),
            'sender_wallet_id' => Wallet::factory(),
            'receiver_wallet_id' => Wallet::factory(),
            'amount' => number_format(fake()->randomFloat(2, 10, 500), 2, '.', ''),
            'reference' => 'TRF-'.Str::upper(Str::random(10)),
            'note' => fake()->sentence(4),
            'status' => TransferStatus::Completed,
            'executed_at' => now(),
        ];
    }
}
