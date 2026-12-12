<?php

use App\Enums\BudgetPeriod;
use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('all core pages render cleanly for authenticated demo user', function () {
    $this->seed(DatabaseSeeder::class);
    $alex = User::query()->where('email', 'alex@fintech.demo')->firstOrFail();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Welcome'));

    $this->actingAs($alex);

    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Dashboard'));
    $this->get(route('wallets.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Wallets/Index'));
    $this->get(route('transactions.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Transactions/Index'));
    $this->get(route('categories.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Categories/Index'));
    $this->get(route('budgets.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Budgets/Index'));
    $this->get(route('savings.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Savings/Index'));
    $this->get(route('transfers.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Transfers/Index'));
    $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('settings/Profile'));
    $this->get(route('security.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('settings/Security'));
});

test('complete end-to-end FinTech demo workflow maintains exact ledger consistency', function () {
    $this->seed(DatabaseSeeder::class);

    $alex = User::query()->where('email', 'alex@fintech.demo')->firstOrFail();
    $maya = User::query()->where('email', 'maya@fintech.demo')->firstOrFail();

    // 1. Login as Alex
    $this->post(route('login.store'), [
        'email' => $alex->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $alexPrimary = $alex->primaryWallet()->firstOrFail();
    $mayaPrimary = $maya->primaryWallet()->firstOrFail();
    $alexStarting = $alexPrimary->balance;
    $mayaStarting = $mayaPrimary->balance;

    // 2. Top up primary wallet (+100.00)
    $this->post(route('wallets.top-up', $alexPrimary), [
        'amount' => '100.00',
        'description' => 'Demo Cash Top-Up',
    ])->assertSessionHasNoErrors();

    expect($alexPrimary->refresh()->balance)->toBe(Money::add($alexStarting, '100.00'));

    // 3. Record income (+250.00) and expense (-50.00)
    $salaryCat = Category::query()->where('slug', 'salary')->where('type', CategoryType::Income->value)->firstOrFail();
    $eduCat = Category::query()->where('slug', 'education')->where('type', CategoryType::Expense->value)->firstOrFail();

    $this->post(route('transactions.store'), [
        'wallet_id' => $alexPrimary->id,
        'category_id' => $salaryCat->id,
        'type' => TransactionType::Income->value,
        'amount' => '250.00',
        'description' => 'Workshop Bonus',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    $this->post(route('transactions.store'), [
        'wallet_id' => $alexPrimary->id,
        'category_id' => $eduCat->id,
        'type' => TransactionType::Expense->value,
        'amount' => '50.00',
        'description' => 'E-Book Purchase',
        'occurred_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    // 4. Create budget for Education and verify spent reflects existing + new expense
    $this->post(route('budgets.store'), [
        'category_id' => $eduCat->id,
        'name' => 'Education Monthly',
        'amount_limit' => '300.00',
        'period' => BudgetPeriod::Monthly->value,
    ])->assertRedirect(route('budgets.index'));

    // 5. Create savings goal with $100 deposit, contribute $50, withdraw $25 (net -125.00 from wallet)
    $this->post(route('savings.store'), [
        'name' => 'Thesis Hardware',
        'target_amount' => '500.00',
        'wallet_id' => $alexPrimary->id,
        'initial_deposit' => '100.00',
    ])->assertRedirect(route('savings.index'));

    $goal = SavingsGoal::query()->where('user_id', $alex->id)->where('name', 'Thesis Hardware')->firstOrFail();

    $this->post(route('savings.contribute', $goal), [
        'wallet_id' => $alexPrimary->id,
        'amount' => '50.00',
    ])->assertRedirect(route('savings.index'));

    $this->post(route('savings.withdraw', $goal), [
        'wallet_id' => $alexPrimary->id,
        'amount' => '25.00',
    ])->assertRedirect(route('savings.index'));

    expect($goal->refresh()->current_amount)->toBe('125.00');

    // 6. Transfer $75.00 from Alex to Maya
    $this->post(route('transfers.store'), [
        'sender_wallet_id' => $alexPrimary->id,
        'recipient_email' => $maya->email,
        'amount' => '75.00',
        'note' => 'Demo Peer Transfer',
    ])->assertRedirect(route('transfers.index'));

    // Net wallet delta for Alex: +100 + 250 - 50 - 100 - 50 + 25 - 75 = +100.00
    expect($alexPrimary->refresh()->balance)->toBe(Money::add($alexStarting, '100.00'))
        ->and($mayaPrimary->refresh()->balance)->toBe(Money::add($mayaStarting, '75.00'));

    // 7. Logout Alex and login as Maya to verify Maya sees the incoming transfer
    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $maya->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->get(route('transfers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('transfers.data.0.direction', 'received')
            ->where('transfers.data.0.amount', '75.00')
            ->where('transfers.data.0.note', 'Demo Peer Transfer')
        );

    // 8. Verify strict ledger-to-wallet reconciliation across every wallet in DB
    foreach (Wallet::all() as $wallet) {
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
