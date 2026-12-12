<?php

namespace App\Http\Controllers;

use App\Enums\SavingsGoalStatus;
use App\Exceptions\WalletException;
use App\Http\Requests\SavingsGoal\SavingsGoalMovementRequest;
use App\Http\Requests\SavingsGoal\StoreSavingsGoalRequest;
use App\Http\Requests\SavingsGoal\UpdateSavingsGoalRequest;
use App\Models\SavingsGoal;
use App\Models\User;
use App\Models\Wallet;
use App\Services\SavingsGoalService;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SavingsGoalController extends Controller
{
    public function index(Request $request, WalletService $walletService): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $walletService->ensurePrimaryWallet($user);

        $goals = SavingsGoal::query()
            ->where('user_id', $user->id)
            ->with('wallet:id,name,currency')
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'paused' THEN 1 ELSE 2 END")
            ->orderBy('target_date')
            ->orderBy('id')
            ->get();

        $totalTarget = '0.00';
        $totalSaved = '0.00';

        foreach ($goals as $goal) {
            $totalTarget = Money::add($totalTarget, $goal->target_amount);
            $totalSaved = Money::add($totalSaved, $goal->current_amount);
        }

        return Inertia::render('Savings/Index', [
            'goals' => $goals->map(fn (SavingsGoal $g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'wallet_id' => $g->wallet_id,
                'wallet_name' => $g->wallet?->name,
                'target_amount' => $g->target_amount,
                'current_amount' => $g->current_amount,
                'remaining_amount' => max(0, (float) Money::sub($g->target_amount, $g->current_amount)),
                'percentage' => min(100.0, Money::percentage($g->current_amount, $g->target_amount)),
                'target_date' => $g->target_date?->toDateString(),
                'target_date_formatted' => $g->target_date?->format('M d, Y'),
                'status' => $g->status->value,
                'status_label' => $g->status->label(),
                'color' => $g->color,
            ])->values()->all(),
            'overview' => [
                'totalTarget' => $totalTarget,
                'totalSaved' => $totalSaved,
                'overallPercentage' => min(100.0, Money::percentage($totalSaved, $totalTarget)),
                'completedCount' => $goals->filter(fn (SavingsGoal $g): bool => $g->status === SavingsGoalStatus::Completed)->count(),
            ],
            'wallets' => $user->wallets()->active()->orderByDesc('is_primary')->orderBy('id')->get(['id', 'name', 'currency', 'balance', 'is_primary'])->map(fn (Wallet $w): array => [
                'id' => $w->id,
                'name' => $w->name,
                'currency' => $w->currency,
                'balance' => $w->balance,
                'is_primary' => $w->is_primary,
            ])->values()->all(),
        ]);
    }

    public function store(StoreSavingsGoalRequest $request, SavingsGoalService $savingsGoalService): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{name: string, target_amount: string, wallet_id?: int|null, target_date?: string|null, color?: string|null, initial_deposit?: string|null} $validated */
        $validated = $request->validated();

        try {
            $savingsGoalService->create($user, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['initial_deposit' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Savings goal created.']);

        return to_route('savings.index');
    }

    public function update(
        UpdateSavingsGoalRequest $request,
        SavingsGoal $savingsGoal,
        SavingsGoalService $savingsGoalService,
    ): RedirectResponse {
        Gate::authorize('update', $savingsGoal);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{name: string, target_amount: string, wallet_id?: int|null, target_date?: string|null, status?: string|null, color?: string|null} $validated */
        $validated = $request->validated();

        try {
            $savingsGoalService->update($savingsGoal, $user, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['target_amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Savings goal updated.']);

        return to_route('savings.index');
    }

    public function contribute(
        SavingsGoalMovementRequest $request,
        SavingsGoal $savingsGoal,
        SavingsGoalService $savingsGoalService,
    ): RedirectResponse {
        Gate::authorize('update', $savingsGoal);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{wallet_id: int, amount: string} $validated */
        $validated = $request->validated();
        $wallet = Wallet::query()->findOrFail($validated['wallet_id']);
        Gate::authorize('update', $wallet);

        try {
            $savingsGoalService->contribute($user, $savingsGoal, $wallet, $validated['amount']);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contribution added to savings goal.']);

        return to_route('savings.index');
    }

    public function withdraw(
        SavingsGoalMovementRequest $request,
        SavingsGoal $savingsGoal,
        SavingsGoalService $savingsGoalService,
    ): RedirectResponse {
        Gate::authorize('update', $savingsGoal);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{wallet_id: int, amount: string} $validated */
        $validated = $request->validated();
        $wallet = Wallet::query()->findOrFail($validated['wallet_id']);
        Gate::authorize('update', $wallet);

        try {
            $savingsGoalService->withdraw($user, $savingsGoal, $wallet, $validated['amount']);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Funds returned to your wallet.']);

        return to_route('savings.index');
    }

    public function destroy(Request $request, SavingsGoal $savingsGoal, SavingsGoalService $savingsGoalService): RedirectResponse
    {
        Gate::authorize('delete', $savingsGoal);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $savingsGoalService->delete($user, $savingsGoal);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['goal' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Savings goal deleted and any saved funds returned to your wallet.']);

        return to_route('savings.index');
    }
}
