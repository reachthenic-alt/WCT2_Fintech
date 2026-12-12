<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Carbon\CarbonImmutable;

class DashboardService
{
    public function __construct(
        private BudgetService $budgetService,
    ) {}

    /**
     * Build the full financial summary for a user's dashboard.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $wallets = Wallet::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $totalBalance = '0.00';

        foreach ($wallets as $wallet) {
            $totalBalance = Money::add($totalBalance, $wallet->balance);
        }

        $now = CarbonImmutable::now();
        $monthStart = $now->startOfMonth();
        $monthEnd = $now->endOfMonth();

        $monthlyTotals = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('occurred_at', [$monthStart, $monthEnd])
            ->selectRaw('type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $monthlyIncome = Money::normalize((string) ($monthlyTotals->get(TransactionType::Income->value) ?? '0.00'));
        $monthlyExpenses = Money::normalize((string) ($monthlyTotals->get(TransactionType::Expense->value) ?? '0.00'));
        $monthlyTransfersIn = Money::normalize((string) ($monthlyTotals->get(TransactionType::TransferIn->value) ?? '0.00'));
        $monthlyTransfersOut = Money::normalize((string) ($monthlyTotals->get(TransactionType::TransferOut->value) ?? '0.00'));

        $totalInflow = Money::add($monthlyIncome, $monthlyTransfersIn);
        $totalOutflow = Money::add($monthlyExpenses, $monthlyTransfersOut);
        $netChange = Money::sub($totalInflow, $totalOutflow);

        $spendingByCategoryRows = Transaction::query()
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', TransactionType::Expense->value)
            ->whereBetween('transactions.occurred_at', [$monthStart, $monthEnd])
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw("COALESCE(categories.name, 'Uncategorized') as category_name, COALESCE(categories.color, '#64748B') as color, COALESCE(SUM(transactions.amount), 0) as total")
            ->groupBy('categories.name', 'categories.color')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $spendingByCategory = $spendingByCategoryRows->map(function (object $row) use ($monthlyExpenses): array {
            /** @var string $categoryName */
            $categoryName = $row->category_name ?? 'Uncategorized';
            /** @var string $color */
            $color = $row->color ?? '#64748B';
            $total = Money::normalize((string) ($row->total ?? '0.00'));

            return [
                'name' => $categoryName,
                'color' => $color,
                'total' => $total,
                'percentage' => Money::percentage($total, $monthlyExpenses),
            ];
        })->values()->all();

        $cashflowTrend = $this->buildMonthlyCashflow($user, $now);

        $recentTransactions = Transaction::query()
            ->where('user_id', $user->id)
            ->with(['category:id,name,color,icon', 'wallet:id,name,currency'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (Transaction $tx): array => [
                'id' => $tx->id,
                'type' => $tx->type->value,
                'type_label' => $tx->type->label(),
                'amount' => $tx->amount,
                'balance_after' => $tx->balance_after,
                'description' => $tx->description,
                'reference' => $tx->reference,
                'occurred_at' => $tx->occurred_at->toIso8601String(),
                'occurred_date' => $tx->occurred_at->format('M d, Y'),
                'category' => $tx->category !== null ? [
                    'id' => $tx->category->id,
                    'name' => $tx->category->name,
                    'color' => $tx->category->color,
                    'icon' => $tx->category->icon,
                ] : null,
                'wallet' => [
                    'id' => $tx->wallet->id,
                    'name' => $tx->wallet->name,
                    'currency' => $tx->wallet->currency,
                ],
            ])
            ->values()
            ->all();

        $budgets = $this->budgetService->summarizeForUser($user)->take(4)->values()->all();

        $savingsGoals = SavingsGoal::query()
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'paused' THEN 1 ELSE 2 END")
            ->orderBy('target_date')
            ->orderBy('id')
            ->limit(4)
            ->get()
            ->map(fn (SavingsGoal $goal): array => [
                'id' => $goal->id,
                'name' => $goal->name,
                'target_amount' => $goal->target_amount,
                'current_amount' => $goal->current_amount,
                'target_date' => $goal->target_date?->toDateString(),
                'status' => $goal->status->value,
                'color' => $goal->color,
                'percentage' => min(100.0, Money::percentage($goal->current_amount, $goal->target_amount)),
            ])
            ->values()
            ->all();

        return [
            'periodLabel' => $now->format('F Y'),
            'kpis' => [
                'totalBalance' => $totalBalance,
                'monthlyIncome' => $totalInflow,
                'monthlyExpenses' => $totalOutflow,
                'netChange' => $netChange,
                'directIncome' => $monthlyIncome,
                'directExpenses' => $monthlyExpenses,
                'transfersIn' => $monthlyTransfersIn,
                'transfersOut' => $monthlyTransfersOut,
                'walletCount' => $wallets->count(),
            ],
            'wallets' => $wallets->map(fn (Wallet $w): array => [
                'id' => $w->id,
                'name' => $w->name,
                'currency' => $w->currency,
                'balance' => $w->balance,
                'status' => $w->status->value,
                'is_primary' => $w->is_primary,
            ])->values()->all(),
            'spendingByCategory' => $spendingByCategory,
            'cashflowTrend' => $cashflowTrend,
            'recentTransactions' => $recentTransactions,
            'budgets' => $budgets,
            'savingsGoals' => $savingsGoals,
        ];
    }

    /**
     * @return list<array{month: string, income: float, expenses: float}>
     */
    private function buildMonthlyCashflow(User $user, CarbonImmutable $now): array
    {
        $start = $now->subMonths(5)->startOfMonth();
        $end = $now->endOfMonth();

        $rows = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('occurred_at', [$start, $end])
            ->get(['type', 'amount', 'occurred_at']);

        $buckets = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = $now->subMonths($i);
            $key = $month->format('Y-m');
            $buckets[$key] = [
                'month' => $month->format('M'),
                'income' => '0.00',
                'expenses' => '0.00',
            ];
        }

        foreach ($rows as $row) {
            $key = $row->occurred_at->format('Y-m');

            if (! isset($buckets[$key])) {
                continue;
            }

            if ($row->type === TransactionType::Income || $row->type === TransactionType::TransferIn) {
                $buckets[$key]['income'] = Money::add($buckets[$key]['income'], $row->amount);
            } elseif ($row->type === TransactionType::Expense || $row->type === TransactionType::TransferOut) {
                $buckets[$key]['expenses'] = Money::add($buckets[$key]['expenses'], $row->amount);
            }
        }

        return array_values(array_map(fn (array $item): array => [
            'month' => $item['month'],
            'income' => (float) $item['income'],
            'expenses' => (float) $item['expenses'],
        ], $buckets));
    }
}
