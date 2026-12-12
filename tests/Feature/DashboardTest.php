<?php

use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard computes real financial KPIs and category breakdown', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '850.00', 'is_primary' => true]);
    $salaryCat = Category::factory()->system()->income()->create(['name' => 'Salary']);
    $foodCat = Category::factory()->system()->create(['name' => 'Food', 'type' => CategoryType::Expense]);

    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $salaryCat->id,
        'type' => TransactionType::Income,
        'amount' => '1000.00',
        'occurred_at' => now(),
    ]);

    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $foodCat->id,
        'type' => TransactionType::Expense,
        'amount' => '150.00',
        'occurred_at' => now(),
    ]);

    // Savings deposits are internal allocations and must not inflate expense breakdown
    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => null,
        'type' => TransactionType::SavingsDeposit,
        'amount' => '300.00',
        'occurred_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('summary.kpis.totalBalance', '850.00')
            ->where('summary.kpis.monthlyIncome', '1000.00')
            ->where('summary.kpis.monthlyExpenses', '150.00')
            ->where('summary.kpis.netChange', '850.00')
            ->where('summary.spendingByCategory.0.name', 'Food')
            ->where('summary.spendingByCategory.0.total', '150.00')
        );
});

test('database seeder produces demo data with reconciled wallet balances', function () {
    $this->seed(DatabaseSeeder::class);

    $alex = User::query()->where('email', 'alex@fintech.demo')->first();
    expect($alex)->not->toBeNull();

    $wallets = Wallet::query()->where('user_id', $alex->id)->get();
    expect($wallets)->toHaveCount(2);

    foreach ($wallets as $wallet) {
        $credits = Transaction::query()
            ->where('wallet_id', $wallet->id)
            ->whereIn('type', [
                TransactionType::Income->value,
                TransactionType::TransferIn->value,
                TransactionType::SavingsWithdrawal->value,
            ])
            ->sum('amount');

        $debits = Transaction::query()
            ->where('wallet_id', $wallet->id)
            ->whereIn('type', [
                TransactionType::Expense->value,
                TransactionType::TransferOut->value,
                TransactionType::SavingsDeposit->value,
            ])
            ->sum('amount');

        expect(Money::sub((string) $credits, (string) $debits))->toBe($wallet->balance);
    }
});
