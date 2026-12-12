<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use App\Exceptions\WalletException;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\TransactionService;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    public function index(
        Request $request,
        TransactionService $transactionService,
        CategoryService $categoryService,
        WalletService $walletService,
    ): Response {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $walletService->ensurePrimaryWallet($user);

        $filters = [
            'search' => $request->string('search')->toString(),
            'type' => $request->string('type')->toString(),
            'category_id' => $request->string('category_id')->toString(),
            'wallet_id' => $request->string('wallet_id')->toString(),
            'date_from' => $request->string('date_from')->toString(),
            'date_to' => $request->string('date_to')->toString(),
            'sort' => $request->string('sort')->toString() ?: 'occurred_at',
            'direction' => $request->string('direction')->toString() ?: 'desc',
        ];

        $query = $transactionService->filteredQuery($user, $filters);

        $totalsByType = (clone $query)
            ->reorder()
            ->selectRaw('type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $incomeSum = Money::add(
            Money::add(
                (string) ($totalsByType->get(TransactionType::Income->value) ?? '0.00'),
                (string) ($totalsByType->get(TransactionType::TransferIn->value) ?? '0.00'),
            ),
            (string) ($totalsByType->get(TransactionType::SavingsWithdrawal->value) ?? '0.00'),
        );

        $expenseSum = Money::add(
            Money::add(
                (string) ($totalsByType->get(TransactionType::Expense->value) ?? '0.00'),
                (string) ($totalsByType->get(TransactionType::TransferOut->value) ?? '0.00'),
            ),
            (string) ($totalsByType->get(TransactionType::SavingsDeposit->value) ?? '0.00'),
        );

        $paginator = $query->paginate(12)->withQueryString();

        $paginator->through(fn (Transaction $tx): array => [
            'id' => $tx->id,
            'wallet_id' => $tx->wallet_id,
            'category_id' => $tx->category_id,
            'transfer_id' => $tx->transfer_id,
            'type' => $tx->type->value,
            'type_label' => $tx->type->label(),
            'is_credit' => $tx->type->isCredit(),
            'is_editable' => $tx->transfer_id === null && $tx->type->isMutable(),
            'amount' => $tx->amount,
            'balance_after' => $tx->balance_after,
            'description' => $tx->description,
            'reference' => $tx->reference,
            'occurred_at' => $tx->occurred_at->format('Y-m-d\TH:i'),
            'occurred_date' => $tx->occurred_at->format('M d, Y'),
            'occurred_time' => $tx->occurred_at->format('H:i'),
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
        ]);

        return Inertia::render('Transactions/Index', [
            'transactions' => $paginator,
            'filters' => $filters,
            'filteredTotals' => [
                'income' => $incomeSum,
                'expenses' => $expenseSum,
                'net' => Money::sub($incomeSum, $expenseSum),
            ],
            'wallets' => $user->wallets()->orderByDesc('is_primary')->orderBy('id')->get(['id', 'name', 'currency', 'balance', 'status', 'is_primary'])->map(fn ($w): array => [
                'id' => $w->id,
                'name' => $w->name,
                'currency' => $w->currency,
                'balance' => $w->balance,
                'status' => $w->status->value,
                'is_primary' => $w->is_primary,
            ])->values()->all(),
            'categories' => $categoryService->listForUser($user)->map(fn ($c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type->value,
                'color' => $c->color,
                'icon' => $c->icon,
            ])->values()->all(),
        ]);
    }

    public function store(StoreTransactionRequest $request, TransactionService $transactionService): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{wallet_id: int, category_id: int, type: string, amount: string, description: string, occurred_at: string} $validated */
        $validated = $request->validated();

        try {
            $transactionService->record($user, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction recorded.']);

        return back();
    }

    public function update(
        UpdateTransactionRequest $request,
        Transaction $transaction,
        TransactionService $transactionService,
    ): RedirectResponse {
        Gate::authorize('update', $transaction);

        /** @var array{wallet_id: int, category_id: int, type: string, amount: string, description: string, occurred_at: string} $validated */
        $validated = $request->validated();

        try {
            $transactionService->update($transaction, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction updated.']);

        return back();
    }

    public function destroy(Transaction $transaction, TransactionService $transactionService): RedirectResponse
    {
        Gate::authorize('delete', $transaction);

        try {
            $transactionService->delete($transaction);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['transaction' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction removed and wallet balance adjusted.']);

        return back();
    }
}
