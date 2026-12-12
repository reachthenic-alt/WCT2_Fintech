<?php

namespace App\Http\Controllers;

use App\Exceptions\WalletException;
use App\Http\Requests\Wallet\StoreWalletRequest;
use App\Http\Requests\Wallet\TopUpWalletRequest;
use App\Http\Requests\Wallet\UpdateWalletRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function index(Request $request, WalletService $walletService): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $walletService->ensurePrimaryWallet($user);

        $wallets = Wallet::query()
            ->where('user_id', $user->id)
            ->withCount('transactions')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $totalBalance = '0.00';

        foreach ($wallets as $wallet) {
            $totalBalance = Money::add($totalBalance, $wallet->balance);
        }

        $recentTransactions = Transaction::query()
            ->where('user_id', $user->id)
            ->with(['category:id,name,color,icon', 'wallet:id,name,currency'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(15)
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
                'occurred_date' => $tx->occurred_at->format('M d, Y H:i'),
                'wallet' => [
                    'id' => $tx->wallet->id,
                    'name' => $tx->wallet->name,
                    'currency' => $tx->wallet->currency,
                ],
                'category' => $tx->category !== null ? [
                    'id' => $tx->category->id,
                    'name' => $tx->category->name,
                    'color' => $tx->category->color,
                ] : null,
            ])
            ->values()
            ->all();

        return Inertia::render('Wallets/Index', [
            'totalBalance' => $totalBalance,
            'wallets' => $wallets->map(fn (Wallet $w): array => [
                'id' => $w->id,
                'name' => $w->name,
                'currency' => $w->currency,
                'balance' => $w->balance,
                'status' => $w->status->value,
                'status_label' => $w->status->label(),
                'is_primary' => $w->is_primary,
                'transactions_count' => $w->transactions_count,
                'created_at' => $w->created_at?->format('M d, Y'),
            ])->values()->all(),
            'recentTransactions' => $recentTransactions,
        ]);
    }

    public function store(StoreWalletRequest $request, WalletService $walletService): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $walletService->createWallet($user, [
                'name' => $request->string('name')->toString(),
                'currency' => $request->string('currency', 'USD')->toString(),
                'is_primary' => $request->boolean('is_primary'),
                'initial_deposit' => $request->filled('initial_deposit')
                    ? $request->string('initial_deposit')->toString()
                    : null,
            ]);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['name' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Wallet created successfully.']);

        return to_route('wallets.index');
    }

    public function update(UpdateWalletRequest $request, Wallet $wallet, WalletService $walletService): RedirectResponse
    {
        Gate::authorize('update', $wallet);

        $payload = [];

        if ($request->has('name')) {
            $payload['name'] = $request->string('name')->toString();
        }

        if ($request->has('status')) {
            $payload['status'] = $request->string('status')->toString();
        }

        if ($request->has('is_primary')) {
            $payload['is_primary'] = $request->boolean('is_primary');
        }

        try {
            $walletService->updateWallet($wallet, $payload);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['status' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Wallet updated successfully.']);

        return to_route('wallets.index');
    }

    public function topUp(TopUpWalletRequest $request, Wallet $wallet, WalletService $walletService): RedirectResponse
    {
        Gate::authorize('update', $wallet);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{amount: string, description?: string|null} $validated */
        $validated = $request->validated();

        try {
            $walletService->topUp(
                $user,
                $wallet,
                $validated['amount'],
                $validated['description'] ?? null,
            );
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Funds added to your wallet.']);

        return back();
    }
}
