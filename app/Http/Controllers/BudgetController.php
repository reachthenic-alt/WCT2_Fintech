<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Exceptions\WalletException;
use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Requests\Budget\UpdateBudgetRequest;
use App\Models\Budget;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\CategoryService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BudgetController extends Controller
{
    public function index(
        Request $request,
        BudgetService $budgetService,
        CategoryService $categoryService,
    ): Response {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $budgets = $budgetService->summarizeForUser($user);

        $totalLimit = '0.00';
        $totalSpent = '0.00';

        foreach ($budgets as $budget) {
            $totalLimit = Money::add($totalLimit, $budget['amount_limit']);
            $totalSpent = Money::add($totalSpent, $budget['spent_amount']);
        }

        return Inertia::render('Budgets/Index', [
            'budgets' => $budgets->all(),
            'overview' => [
                'totalLimit' => $totalLimit,
                'totalSpent' => $totalSpent,
                'totalRemaining' => Money::sub($totalLimit, $totalSpent),
                'exceededCount' => $budgets->where('is_exceeded', true)->count(),
            ],
            'expenseCategories' => $categoryService->listForUser($user, CategoryType::Expense)->map(fn ($c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'color' => $c->color,
                'icon' => $c->icon,
            ])->values()->all(),
        ]);
    }

    public function store(StoreBudgetRequest $request, BudgetService $budgetService): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{category_id: int, name?: string|null, amount_limit: string, period: string, starts_on?: string|null, ends_on?: string|null} $validated */
        $validated = $request->validated();

        try {
            $budgetService->create($user, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount_limit' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget created.']);

        return to_route('budgets.index');
    }

    public function update(UpdateBudgetRequest $request, Budget $budget, BudgetService $budgetService): RedirectResponse
    {
        Gate::authorize('update', $budget);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{category_id: int, name?: string|null, amount_limit: string, period: string, starts_on?: string|null, ends_on?: string|null} $validated */
        $validated = $request->validated();

        try {
            $budgetService->update($budget, $user, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount_limit' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget updated.']);

        return to_route('budgets.index');
    }

    public function destroy(Budget $budget): RedirectResponse
    {
        Gate::authorize('delete', $budget);

        $budget->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget deleted.']);

        return to_route('budgets.index');
    }
}
