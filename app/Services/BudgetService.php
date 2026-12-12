<?php

namespace App\Services;

use App\Enums\BudgetPeriod;
use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Exceptions\WalletException;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BudgetService
{
    /**
     * @param  array{
     *     category_id: int,
     *     name?: string|null,
     *     amount_limit: string|int|float,
     *     period: string,
     *     starts_on?: string|null,
     *     ends_on?: string|null
     * }  $data
     */
    public function create(User $user, array $data): Budget
    {
        $category = Category::query()->findOrFail($data['category_id']);
        $this->assertExpenseCategoryAccessible($category, $user);

        $period = BudgetPeriod::from($data['period']);
        [$startsOn, $endsOn] = $this->resolvePeriodDates($period, $data['starts_on'] ?? null, $data['ends_on'] ?? null);

        $amountLimit = Money::normalize($data['amount_limit']);

        if (! Money::isPositive($amountLimit)) {
            throw new WalletException('Budget limit must be greater than zero.');
        }

        return Budget::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'name' => isset($data['name']) && trim($data['name']) !== '' ? trim($data['name']) : "{$category->name} {$period->label()} Budget",
            'amount_limit' => $amountLimit,
            'period' => $period,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
        ]);
    }

    /**
     * @param  array{
     *     category_id: int,
     *     name?: string|null,
     *     amount_limit: string|int|float,
     *     period: string,
     *     starts_on?: string|null,
     *     ends_on?: string|null
     * }  $data
     */
    public function update(Budget $budget, User $user, array $data): Budget
    {
        $category = Category::query()->findOrFail($data['category_id']);
        $this->assertExpenseCategoryAccessible($category, $user);

        $period = BudgetPeriod::from($data['period']);
        [$startsOn, $endsOn] = $this->resolvePeriodDates($period, $data['starts_on'] ?? null, $data['ends_on'] ?? null);

        $amountLimit = Money::normalize($data['amount_limit']);

        if (! Money::isPositive($amountLimit)) {
            throw new WalletException('Budget limit must be greater than zero.');
        }

        $budget->update([
            'category_id' => $category->id,
            'name' => isset($data['name']) && trim($data['name']) !== '' ? trim($data['name']) : "{$category->name} {$period->label()} Budget",
            'amount_limit' => $amountLimit,
            'period' => $period,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
        ]);

        return $budget->refresh();
    }

    /**
     * Compute spending progress for all of a user's budgets without N+1 queries.
     *
     * @return Collection<int, array{
     *     id: int,
     *     name: string,
     *     category_id: int,
     *     category: array{id: int, name: string, color: string, icon: string|null},
     *     period: string,
     *     period_label: string,
     *     starts_on: string,
     *     ends_on: string,
     *     amount_limit: string,
     *     spent_amount: string,
     *     remaining_amount: string,
     *     percentage_used: float,
     *     is_exceeded: bool,
     *     is_near_limit: bool
     * }>
     */
    public function summarizeForUser(User $user): Collection
    {
        $budgets = Budget::query()
            ->where('user_id', $user->id)
            ->with('category:id,name,color,icon')
            ->orderByDesc('starts_on')
            ->orderBy('id')
            ->get();

        if ($budgets->isEmpty()) {
            return collect();
        }

        $minDate = $budgets->min(fn (Budget $b): string => $b->starts_on->toDateString());
        $maxDate = $budgets->max(fn (Budget $b): string => $b->ends_on->toDateString());
        $categoryIds = $budgets->pluck('category_id')->unique()->values()->all();

        $expenses = Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', TransactionType::Expense->value)
            ->whereIn('category_id', $categoryIds)
            ->whereBetween('occurred_at', [
                CarbonImmutable::parse((string) $minDate)->startOfDay(),
                CarbonImmutable::parse((string) $maxDate)->endOfDay(),
            ])
            ->get(['category_id', 'amount', 'occurred_at']);

        return $budgets->map(function (Budget $budget) use ($expenses): array {
            $start = $budget->starts_on->startOfDay();
            $end = $budget->ends_on->endOfDay();

            $spent = '0.00';

            foreach ($expenses as $expense) {
                if (
                    $expense->category_id === $budget->category_id
                    && $expense->occurred_at->betweenIncluded($start, $end)
                ) {
                    $spent = Money::add($spent, $expense->amount);
                }
            }

            $remaining = Money::sub($budget->amount_limit, $spent);
            $percentage = Money::percentage($spent, $budget->amount_limit);
            $isExceeded = Money::compare($spent, $budget->amount_limit) > 0;
            $isNearLimit = ! $isExceeded && $percentage >= 80.0;

            return [
                'id' => $budget->id,
                'name' => $budget->name ?? ($budget->category->name.' Budget'),
                'category_id' => $budget->category_id,
                'category' => [
                    'id' => $budget->category->id,
                    'name' => $budget->category->name,
                    'color' => $budget->category->color,
                    'icon' => $budget->category->icon,
                ],
                'period' => $budget->period->value,
                'period_label' => $budget->period->label(),
                'starts_on' => $budget->starts_on->toDateString(),
                'ends_on' => $budget->ends_on->toDateString(),
                'amount_limit' => Money::normalize($budget->amount_limit),
                'spent_amount' => $spent,
                'remaining_amount' => $remaining,
                'percentage_used' => $percentage,
                'is_exceeded' => $isExceeded,
                'is_near_limit' => $isNearLimit,
            ];
        })->values();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolvePeriodDates(BudgetPeriod $period, ?string $startsOn, ?string $endsOn): array
    {
        if ($startsOn !== null && $endsOn !== null) {
            $start = CarbonImmutable::parse($startsOn)->startOfDay();
            $end = CarbonImmutable::parse($endsOn)->startOfDay();

            if ($end->lt($start)) {
                throw new WalletException('Budget end date must be on or after the start date.');
            }

            return [$start, $end];
        }

        $today = CarbonImmutable::today();

        return match ($period) {
            BudgetPeriod::Weekly => [$today->startOfWeek(), $today->endOfWeek()],
            BudgetPeriod::Monthly => [$today->startOfMonth(), $today->endOfMonth()],
            BudgetPeriod::Yearly => [$today->startOfYear(), $today->endOfYear()],
        };
    }

    private function assertExpenseCategoryAccessible(Category $category, User $user): void
    {
        if ($category->user_id !== null && $category->user_id !== $user->id) {
            throw new WalletException('You do not have access to the selected category.');
        }

        if ($category->type !== CategoryType::Expense) {
            throw new WalletException('Budgets can only track expense categories.');
        }
    }
}
