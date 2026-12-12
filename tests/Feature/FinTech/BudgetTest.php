<?php

use App\Enums\BudgetPeriod;
use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Inertia\Testing\AssertableInertia as Assert;

test('budget calculates spent, remaining, percentage, and exceeded status from real transactions', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '2000.00']);
    $otherWallet = Wallet::factory()->create(['user_id' => $otherUser->id, 'balance' => '2000.00']);

    $foodCat = Category::factory()->system()->create(['name' => 'Food', 'type' => CategoryType::Expense]);
    $shoppingCat = Category::factory()->system()->create(['name' => 'Shopping', 'type' => CategoryType::Expense]);

    $this->actingAs($user)->post(route('budgets.store'), [
        'category_id' => $foodCat->id,
        'name' => 'Monthly Food Cap',
        'amount_limit' => '200.00',
        'period' => BudgetPeriod::Monthly->value,
    ])->assertRedirect(route('budgets.index'));

    // In-window expenses for this user totaling 240.00 (exceeded by 40.00, 120%)
    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $foodCat->id,
        'type' => TransactionType::Expense,
        'amount' => '140.00',
        'occurred_at' => now()->startOfMonth()->addDay(),
    ]);

    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $foodCat->id,
        'type' => TransactionType::Expense,
        'amount' => '100.00',
        'occurred_at' => now()->startOfMonth()->addDays(2),
    ]);

    // Noise that must NOT count: previous month, different category, and another user's expense
    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $foodCat->id,
        'type' => TransactionType::Expense,
        'amount' => '500.00',
        'occurred_at' => now()->subMonth(),
    ]);
    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $shoppingCat->id,
        'type' => TransactionType::Expense,
        'amount' => '300.00',
        'occurred_at' => now(),
    ]);
    Transaction::factory()->create([
        'user_id' => $otherUser->id,
        'wallet_id' => $otherWallet->id,
        'category_id' => $foodCat->id,
        'type' => TransactionType::Expense,
        'amount' => '999.00',
        'occurred_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('budgets.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Budgets/Index')
            ->has('budgets', 1)
            ->where('budgets.0.spent_amount', '240.00')
            ->where('budgets.0.remaining_amount', '-40.00')
            ->where('budgets.0.percentage_used', 120)
            ->where('budgets.0.is_exceeded', true)
        );
});

test('budget rejects income categories and protects ownership', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $incomeCat = Category::factory()->system()->income()->create();
    $expenseCat = Category::factory()->system()->create(['type' => CategoryType::Expense]);

    $this->actingAs($owner)->post(route('budgets.store'), [
        'category_id' => $incomeCat->id,
        'amount_limit' => '500.00',
        'period' => BudgetPeriod::Monthly->value,
    ])->assertSessionHasErrors('amount_limit');

    $budget = Budget::factory()->create([
        'user_id' => $owner->id,
        'category_id' => $expenseCat->id,
    ]);

    $this->actingAs($intruder)->patch(route('budgets.update', $budget), [
        'category_id' => $expenseCat->id,
        'amount_limit' => '999.00',
        'period' => BudgetPeriod::Monthly->value,
    ])->assertForbidden();

    $this->actingAs($intruder)->delete(route('budgets.destroy', $budget))
        ->assertForbidden();
});
