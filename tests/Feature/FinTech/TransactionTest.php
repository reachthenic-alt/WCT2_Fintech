<?php

use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Inertia\Testing\AssertableInertia as Assert;

test('recording income and expense updates wallet balance consistently', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '0.00', 'is_primary' => true]);
    $incomeCat = Category::factory()->system()->income()->create(['name' => 'Salary', 'slug' => 'salary']);
    $expenseCat = Category::factory()->system()->create(['name' => 'Food', 'slug' => 'food', 'type' => CategoryType::Expense]);

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $incomeCat->id,
        'type' => TransactionType::Income->value,
        'amount' => '1200.50',
        'description' => 'Monthly Paycheck',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    expect($wallet->refresh()->balance)->toBe('1200.50');

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '45.25',
        'description' => 'Lunch & Groceries',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    expect($wallet->refresh()->balance)->toBe('1155.25');
});

test('expense exceeding wallet balance is rejected without changing balance', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '40.00']);
    $expenseCat = Category::factory()->system()->create(['type' => CategoryType::Expense]);

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '40.01',
        'description' => 'Overspend attempt',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasErrors('amount');

    expect($wallet->refresh()->balance)->toBe('40.00')
        ->and(Transaction::query()->where('wallet_id', $wallet->id)->count())->toBe(0);
});

test('mismatched category type and negative or unauthorized wallet transactions are rejected', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '500.00']);
    $otherWallet = Wallet::factory()->create(['user_id' => $otherUser->id, 'balance' => '500.00']);
    $expenseCat = Category::factory()->system()->create(['type' => CategoryType::Expense]);

    // Expense category used for income transaction
    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Income->value,
        'amount' => '100.00',
        'description' => 'Mismatch',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasErrors('amount');

    // Negative amount
    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '-10.00',
        'description' => 'Negative',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasErrors('amount');

    // Unauthorized wallet
    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $otherWallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '10.00',
        'description' => 'IDOR attempt',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasErrors('amount');

    expect($otherWallet->refresh()->balance)->toBe('500.00');
});

test('updating and deleting a transaction reverses prior wallet balance changes', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '0.00']);
    $incomeCat = Category::factory()->system()->income()->create();
    $expenseCat = Category::factory()->system()->create(['type' => CategoryType::Expense]);

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $incomeCat->id,
        'type' => TransactionType::Income->value,
        'amount' => '500.00',
        'description' => 'Initial Freelance',
        'occurred_at' => now()->toDateTimeString(),
    ]);

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '100.00',
        'description' => 'Initial Expense',
        'occurred_at' => now()->toDateTimeString(),
    ]);

    expect($wallet->refresh()->balance)->toBe('400.00');

    $expense = Transaction::query()
        ->where('wallet_id', $wallet->id)
        ->where('type', TransactionType::Expense->value)
        ->firstOrFail();

    // Update expense from 100.00 -> 150.00
    $this->actingAs($user)->patch(route('transactions.update', $expense), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '150.00',
        'description' => 'Updated Expense',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    expect($wallet->refresh()->balance)->toBe('350.00');

    // Delete the expense -> balance returns to 500.00
    $this->actingAs($user)->delete(route('transactions.destroy', $expense))
        ->assertSessionHasNoErrors();

    expect($wallet->refresh()->balance)->toBe('500.00');
});

test('deleting an income transaction whose funds were already spent is rejected', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '0.00']);
    $incomeCat = Category::factory()->system()->income()->create();
    $expenseCat = Category::factory()->system()->create(['type' => CategoryType::Expense]);

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $incomeCat->id,
        'type' => TransactionType::Income->value,
        'amount' => '200.00',
        'description' => 'Freelance Deposit',
        'occurred_at' => now()->toDateTimeString(),
    ]);

    $this->actingAs($user)->post(route('transactions.store'), [
        'wallet_id' => $wallet->id,
        'category_id' => $expenseCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '150.00',
        'description' => 'Hardware Purchase',
        'occurred_at' => now()->toDateTimeString(),
    ]);

    $income = Transaction::query()
        ->where('wallet_id', $wallet->id)
        ->where('type', TransactionType::Income->value)
        ->firstOrFail();

    $this->actingAs($user)->delete(route('transactions.destroy', $income))
        ->assertSessionHasErrors('transaction');

    expect($wallet->refresh()->balance)->toBe('50.00')
        ->and(Transaction::query()->find($income->id))->not->toBeNull();
});

test('user cannot edit or delete another users transaction', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $owner->id, 'balance' => '500.00']);
    $category = Category::factory()->system()->create(['type' => CategoryType::Expense]);
    $tx = Transaction::factory()->create([
        'user_id' => $owner->id,
        'wallet_id' => $wallet->id,
        'category_id' => $category->id,
        'type' => TransactionType::Expense,
        'amount' => '50.00',
    ]);

    $this->actingAs($intruder)->patch(route('transactions.update', $tx), [
        'wallet_id' => $wallet->id,
        'category_id' => $category->id,
        'type' => TransactionType::Expense->value,
        'amount' => '10.00',
        'description' => 'Tamper',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertForbidden();

    $this->actingAs($intruder)->delete(route('transactions.destroy', $tx))
        ->assertForbidden();
});

test('transaction history filters by search, type, and category', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '1000.00']);
    $foodCat = Category::factory()->system()->create(['name' => 'Food', 'type' => CategoryType::Expense]);
    $salaryCat = Category::factory()->system()->income()->create(['name' => 'Salary']);

    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $foodCat->id,
        'type' => TransactionType::Expense,
        'amount' => '25.00',
        'description' => 'Ramen Lunch',
    ]);

    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $salaryCat->id,
        'type' => TransactionType::Income,
        'amount' => '2000.00',
        'description' => 'Monthly Payroll',
    ]);

    $this->actingAs($user)
        ->get(route('transactions.index', ['search' => 'Ramen', 'type' => 'expense']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Transactions/Index')
            ->has('transactions.data', 1)
            ->where('transactions.data.0.description', 'Ramen Lunch')
        );
});
