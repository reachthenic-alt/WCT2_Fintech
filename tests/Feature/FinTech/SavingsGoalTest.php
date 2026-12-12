<?php

use App\Enums\SavingsGoalStatus;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Inertia\Testing\AssertableInertia as Assert;

test('user can create a savings goal, contribute funds, and complete target', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '1500.00', 'is_primary' => true]);

    $this->actingAs($user)->post(route('savings.store'), [
        'name' => 'New Laptop',
        'target_amount' => '1000.00',
        'wallet_id' => $wallet->id,
        'target_date' => now()->addMonths(4)->toDateString(),
        'initial_deposit' => '350.00',
    ])->assertRedirect(route('savings.index'));

    $goal = SavingsGoal::query()->where('user_id', $user->id)->firstOrFail();

    expect($goal->current_amount)->toBe('350.00')
        ->and($goal->status)->toBe(SavingsGoalStatus::Active)
        ->and($wallet->refresh()->balance)->toBe('1150.00');

    $this->actingAs($user)
        ->get(route('savings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Savings/Index')
            ->where('goals.0.percentage', 35)
        );

    // Contribute remaining 650.00 -> goal marks Completed
    $this->actingAs($user)->post(route('savings.contribute', $goal), [
        'wallet_id' => $wallet->id,
        'amount' => '650.00',
    ])->assertRedirect(route('savings.index'));

    expect($goal->refresh()->current_amount)->toBe('1000.00')
        ->and($goal->status)->toBe(SavingsGoalStatus::Completed)
        ->and($wallet->refresh()->balance)->toBe('500.00')
        ->and(Transaction::query()->where('wallet_id', $wallet->id)->count())->toBe(2);
});

test('savings contribution cannot exceed wallet balance and withdrawal cannot exceed saved amount', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '100.00', 'is_primary' => true]);
    $goal = SavingsGoal::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'target_amount' => '1000.00',
        'current_amount' => '200.00',
    ]);

    $this->actingAs($user)->post(route('savings.contribute', $goal), [
        'wallet_id' => $wallet->id,
        'amount' => '150.00',
    ])->assertSessionHasErrors('amount');

    $this->actingAs($user)->post(route('savings.withdraw', $goal), [
        'wallet_id' => $wallet->id,
        'amount' => '250.00',
    ])->assertSessionHasErrors('amount');

    // Valid withdrawal of 50.00 returns funds to wallet
    $this->actingAs($user)->post(route('savings.withdraw', $goal), [
        'wallet_id' => $wallet->id,
        'amount' => '50.00',
    ])->assertRedirect(route('savings.index'));

    expect($goal->refresh()->current_amount)->toBe('150.00')
        ->and($wallet->refresh()->balance)->toBe('150.00');
});

test('user cannot modify or contribute to another users savings goal', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $intruderWallet = Wallet::factory()->create(['user_id' => $intruder->id, 'balance' => '500.00']);
    $goal = SavingsGoal::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($intruder)->post(route('savings.contribute', $goal), [
        'wallet_id' => $intruderWallet->id,
        'amount' => '50.00',
    ])->assertForbidden();

    $this->actingAs($intruder)->delete(route('savings.destroy', $goal))
        ->assertForbidden();
});

test('savings ledger entries cannot be mutated directly and deleting a funded goal refunds wallet', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '1000.00', 'is_primary' => true]);

    $this->actingAs($user)->post(route('savings.store'), [
        'name' => 'Camera Fund',
        'target_amount' => '800.00',
        'wallet_id' => $wallet->id,
        'initial_deposit' => '300.00',
    ])->assertRedirect(route('savings.index'));

    $goal = SavingsGoal::query()->where('user_id', $user->id)->firstOrFail();
    $depositTx = Transaction::query()->where('wallet_id', $wallet->id)->firstOrFail();

    expect($wallet->refresh()->balance)->toBe('700.00');

    // Direct deletion/editing of savings ledger entry is forbidden
    $this->actingAs($user)->delete(route('transactions.destroy', $depositTx))->assertForbidden();

    // Deleting the funded savings goal atomically returns $300.00 to the wallet
    $this->actingAs($user)->delete(route('savings.destroy', $goal))
        ->assertRedirect(route('savings.index'));

    expect($wallet->refresh()->balance)->toBe('1000.00')
        ->and(SavingsGoal::query()->find($goal->id))->toBeNull();
});
