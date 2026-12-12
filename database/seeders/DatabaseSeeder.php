<?php

namespace Database\Seeders;

use App\Enums\BudgetPeriod;
use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\CategoryService;
use App\Services\SavingsGoalService;
use App\Services\TransactionService;
use App\Services\TransferService;
use App\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(
        CategoryService $categoryService,
        WalletService $walletService,
        TransactionService $transactionService,
        TransferService $transferService,
        BudgetService $budgetService,
        SavingsGoalService $savingsGoalService,
    ): void {
        $categoryService->ensureSystemCategories();

        $alex = User::query()->firstOrCreate(
            ['email' => 'alex@fintech.demo'],
            [
                'name' => 'Alex Morgan',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $maya = User::query()->firstOrCreate(
            ['email' => 'maya@fintech.demo'],
            [
                'name' => 'Maya Lin',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $liam = User::query()->firstOrCreate(
            ['email' => 'liam@fintech.demo'],
            [
                'name' => 'Liam Patel',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $alexWallet = $walletService->ensurePrimaryWallet($alex);
        $mayaWallet = $walletService->ensurePrimaryWallet($maya);
        $liamWallet = $walletService->ensurePrimaryWallet($liam);

        if ($alexWallet->transactions()->exists()) {
            return;
        }

        $alexTravelWallet = $walletService->createWallet($alex, [
            'name' => 'Travel Vault',
            'currency' => 'USD',
            'is_primary' => false,
            'initial_deposit' => '650.00',
        ]);

        $salaryCat = $categoryService->getSystemCategory('salary', CategoryType::Income);
        $freelanceCat = $categoryService->getSystemCategory('freelance', CategoryType::Income);
        $foodCat = $categoryService->getSystemCategory('food', CategoryType::Expense);
        $transportCat = $categoryService->getSystemCategory('transport', CategoryType::Expense);
        $shoppingCat = $categoryService->getSystemCategory('shopping', CategoryType::Expense);
        $educationCat = $categoryService->getSystemCategory('education', CategoryType::Expense);
        $billsCat = $categoryService->getSystemCategory('bills', CategoryType::Expense);
        $entertainmentCat = $categoryService->getSystemCategory('entertainment', CategoryType::Expense);
        $healthCat = $categoryService->getSystemCategory('healthcare', CategoryType::Expense);

        $coffeeCat = $categoryService->createForUser($alex, [
            'name' => 'Campus Coffee',
            'type' => CategoryType::Expense->value,
            'icon' => 'coffee',
            'color' => '#B45309',
        ]);

        $now = CarbonImmutable::now();

        // Previous months income & expenses for cashflow chart
        $historicalEntries = [
            [$alexWallet->id, $salaryCat->id, TransactionType::Income, '3200.00', 'Monthly Salary Deposit', $now->subMonths(3)->startOfMonth()->addDays(1)],
            [$alexWallet->id, $billsCat->id, TransactionType::Expense, '780.00', 'Apartment Rent & Utilities', $now->subMonths(3)->startOfMonth()->addDays(4)],
            [$alexWallet->id, $foodCat->id, TransactionType::Expense, '410.00', 'Monthly Groceries & Dining', $now->subMonths(3)->startOfMonth()->addDays(12)],
            [$alexWallet->id, $transportCat->id, TransactionType::Expense, '125.00', 'Transit Pass & Rides', $now->subMonths(3)->startOfMonth()->addDays(18)],

            [$alexWallet->id, $salaryCat->id, TransactionType::Income, '3200.00', 'Monthly Salary Deposit', $now->subMonths(2)->startOfMonth()->addDays(1)],
            [$alexWallet->id, $freelanceCat->id, TransactionType::Income, '640.00', 'UI Design Sprint Contract', $now->subMonths(2)->startOfMonth()->addDays(10)],
            [$alexWallet->id, $billsCat->id, TransactionType::Expense, '795.00', 'Rent, Fiber Internet & Electric', $now->subMonths(2)->startOfMonth()->addDays(4)],
            [$alexWallet->id, $foodCat->id, TransactionType::Expense, '460.00', 'Fresh Market & Takeout', $now->subMonths(2)->startOfMonth()->addDays(14)],
            [$alexWallet->id, $educationCat->id, TransactionType::Expense, '220.00', 'University Textbooks & Labs', $now->subMonths(2)->startOfMonth()->addDays(20)],

            [$alexWallet->id, $salaryCat->id, TransactionType::Income, '3350.00', 'Monthly Salary Deposit', $now->subMonth()->startOfMonth()->addDays(1)],
            [$alexWallet->id, $freelanceCat->id, TransactionType::Income, '480.00', 'API Integration Consulting', $now->subMonth()->startOfMonth()->addDays(15)],
            [$alexWallet->id, $billsCat->id, TransactionType::Expense, '810.00', 'Rent & Utility Bills', $now->subMonth()->startOfMonth()->addDays(3)],
            [$alexWallet->id, $foodCat->id, TransactionType::Expense, '390.00', 'Groceries & Meal Prep', $now->subMonth()->startOfMonth()->addDays(9)],
            [$alexWallet->id, $shoppingCat->id, TransactionType::Expense, '275.00', 'Desk Ergonomics & Accessories', $now->subMonth()->startOfMonth()->addDays(17)],
            [$alexWallet->id, $entertainmentCat->id, TransactionType::Expense, '94.00', 'Streaming & Cinema Night', $now->subMonth()->startOfMonth()->addDays(22)],
        ];

        foreach ($historicalEntries as [$walletId, $categoryId, $type, $amount, $description, $date]) {
            $transactionService->record($alex, [
                'wallet_id' => $walletId,
                'category_id' => $categoryId,
                'type' => $type->value,
                'amount' => $amount,
                'description' => $description,
                'occurred_at' => $date,
            ]);
        }

        // Current month transactions (feeds dashboard KPIs, category breakdown, and budgets)
        $currentMonthStart = $now->startOfMonth();
        $currentEntries = [
            [$alexWallet->id, $salaryCat->id, TransactionType::Income, '3450.00', 'December Payroll Direct Deposit', $currentMonthStart->addDays(1)],
            [$alexWallet->id, $freelanceCat->id, TransactionType::Income, '720.00', 'Frontend Dashboard Prototype', $currentMonthStart->addDays(5)],
            [$alexWallet->id, $billsCat->id, TransactionType::Expense, '825.00', 'Apartment Rent & Utilities', $currentMonthStart->addDays(2)],
            [$alexWallet->id, $foodCat->id, TransactionType::Expense, '185.40', 'Whole Foods Weekly Groceries', $currentMonthStart->addDays(3)],
            [$alexWallet->id, $foodCat->id, TransactionType::Expense, '142.80', 'Bistro Dinner & Groceries', $currentMonthStart->addDays(7)],
            [$alexWallet->id, $coffeeCat->id, TransactionType::Expense, '38.50', 'Study Week Espresso & Matcha', $currentMonthStart->addDays(8)],
            [$alexWallet->id, $transportCat->id, TransactionType::Expense, '68.00', 'Monthly Metro & Fuel Pass', $currentMonthStart->addDays(4)],
            [$alexWallet->id, $shoppingCat->id, TransactionType::Expense, '340.00', 'Winter Jacket & Footwear', $currentMonthStart->addDays(6)],
            [$alexWallet->id, $educationCat->id, TransactionType::Expense, '149.00', 'Cloud Certification Exam Voucher', $currentMonthStart->addDays(9)],
            [$alexWallet->id, $entertainmentCat->id, TransactionType::Expense, '64.99', 'Concert Tickets & Music Plan', $currentMonthStart->addDays(10)],
            [$alexWallet->id, $healthCat->id, TransactionType::Expense, '55.00', 'Dental Checkup Copay', $currentMonthStart->addDays(10)],
        ];

        foreach ($currentEntries as [$walletId, $categoryId, $type, $amount, $description, $date]) {
            $transactionService->record($alex, [
                'wallet_id' => $walletId,
                'category_id' => $categoryId,
                'type' => $type->value,
                'amount' => $amount,
                'description' => $description,
                'occurred_at' => $date->isFuture() ? $now : $date,
            ]);
        }

        // Seed Maya & Liam starting funds + P2P transfers
        $transactionService->record($maya, [
            'wallet_id' => $mayaWallet->id,
            'category_id' => $salaryCat->id,
            'type' => TransactionType::Income->value,
            'amount' => '2600.00',
            'description' => 'Monthly Stipend & Salary',
            'occurred_at' => $currentMonthStart->addDays(1),
        ]);

        $transactionService->record($liam, [
            'wallet_id' => $liamWallet->id,
            'category_id' => $freelanceCat->id,
            'type' => TransactionType::Income->value,
            'amount' => '1850.00',
            'description' => 'Software QA Consulting',
            'occurred_at' => $currentMonthStart->addDays(2),
        ]);

        $transferService->execute($alex, $alexWallet, $maya, '125.00', 'Split dinner & group project printing');
        $transferService->execute($maya, $mayaWallet, $alex, '60.00', 'Reimbursement for shared hosting');
        $transferService->execute($alex, $alexWallet, $liam, '85.00', 'Concert ticket split');

        // Budgets for Alex (one exceeded, one near limit, two healthy)
        $budgetService->create($alex, [
            'category_id' => $foodCat->id,
            'name' => 'Food & Dining',
            'amount_limit' => '400.00',
            'period' => BudgetPeriod::Monthly->value,
        ]);

        $budgetService->create($alex, [
            'category_id' => $shoppingCat->id,
            'name' => 'Shopping & Gear',
            'amount_limit' => '300.00',
            'period' => BudgetPeriod::Monthly->value,
        ]);

        $budgetService->create($alex, [
            'category_id' => $billsCat->id,
            'name' => 'Housing & Bills',
            'amount_limit' => '900.00',
            'period' => BudgetPeriod::Monthly->value,
        ]);

        $budgetService->create($alex, [
            'category_id' => $transportCat->id,
            'name' => 'Transport',
            'amount_limit' => '150.00',
            'period' => BudgetPeriod::Monthly->value,
        ]);

        // Savings Goals for Alex
        $laptopGoal = $savingsGoalService->create($alex, [
            'name' => 'New Laptop',
            'target_amount' => '1000.00',
            'wallet_id' => $alexWallet->id,
            'target_date' => $now->addMonths(4)->toDateString(),
            'color' => '#0F766E',
            'initial_deposit' => '350.00',
        ]);

        $savingsGoalService->create($alex, [
            'name' => 'Emergency Fund',
            'target_amount' => '5000.00',
            'wallet_id' => $alexWallet->id,
            'target_date' => $now->addMonths(10)->toDateString(),
            'color' => '#0284C7',
            'initial_deposit' => '1200.00',
        ]);

        $savingsGoalService->create($alex, [
            'name' => 'Graduation Trip',
            'target_amount' => '1500.00',
            'wallet_id' => $alexTravelWallet->id,
            'target_date' => $now->addMonths(7)->toDateString(),
            'color' => '#7C3AED',
            'initial_deposit' => '450.00',
        ]);

        // Ensure $laptopGoal variable is used cleanly
        unset($laptopGoal);
    }
}
