<?php

namespace App\Services;

use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\WalletException;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionService
{
    /**
     * @param  array{
     *     wallet_id: int,
     *     category_id: int,
     *     type: string,
     *     amount: string|int|float,
     *     description: string,
     *     occurred_at: CarbonInterface|string,
     *     metadata?: array<string, mixed>|null
     * }  $data
     */
    public function record(User $user, array $data): Transaction
    {
        $type = TransactionType::from($data['type']);

        if ($type !== TransactionType::Income && $type !== TransactionType::Expense) {
            throw new WalletException('Only income or expense transactions can be recorded directly.');
        }

        $amount = Money::normalize($data['amount']);

        if (! Money::isPositive($amount)) {
            throw new WalletException('Transaction amount must be greater than zero.');
        }

        return DB::transaction(function () use ($user, $data, $type, $amount): Transaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->whereKey($data['wallet_id'])->lockForUpdate()->firstOrFail();

            $this->assertWalletUsable($wallet, $user);

            /** @var Category $category */
            $category = Category::query()->findOrFail($data['category_id']);
            $this->assertCategoryValidForTransaction($category, $user, $type);

            if ($type === TransactionType::Expense && Money::compare($wallet->balance, $amount) < 0) {
                throw new InsufficientBalanceException('Insufficient wallet balance to record this expense.');
            }

            $newBalance = $type === TransactionType::Income
                ? Money::add($wallet->balance, $amount)
                : Money::sub($wallet->balance, $amount);

            $wallet->update(['balance' => $newBalance]);

            return Transaction::query()->create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'category_id' => $category->id,
                'transfer_id' => null,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'description' => trim($data['description']),
                'occurred_at' => $data['occurred_at'],
                'reference' => $this->generateReference(),
                'metadata' => $data['metadata'] ?? null,
            ]);
        });
    }

    /**
     * @param  array{
     *     wallet_id: int,
     *     category_id: int,
     *     type: string,
     *     amount: string|int|float,
     *     description: string,
     *     occurred_at: CarbonInterface|string
     * }  $data
     */
    public function update(Transaction $transaction, array $data): Transaction
    {
        if ($transaction->transfer_id !== null || ! $transaction->type->isMutable()) {
            throw new WalletException('Transfer and savings ledger entries cannot be modified directly.');
        }

        $nextType = TransactionType::from($data['type']);

        if ($nextType !== TransactionType::Income && $nextType !== TransactionType::Expense) {
            throw new WalletException('Only income or expense transactions can be updated directly.');
        }

        $nextAmount = Money::normalize($data['amount']);

        if (! Money::isPositive($nextAmount)) {
            throw new WalletException('Transaction amount must be greater than zero.');
        }

        return DB::transaction(function () use ($transaction, $data, $nextType, $nextAmount): Transaction {
            /** @var Transaction $lockedTx */
            $lockedTx = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            /** @var User $owner */
            $owner = User::query()->findOrFail($lockedTx->user_id);

            $walletIds = array_values(array_unique([$lockedTx->wallet_id, (int) $data['wallet_id']]));
            sort($walletIds);

            $wallets = Wallet::query()
                ->whereIn('id', $walletIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Wallet $oldWallet */
            $oldWallet = $wallets->get($lockedTx->wallet_id) ?? throw new WalletException('Source wallet not found.');
            /** @var Wallet $newWallet */
            $newWallet = $wallets->get((int) $data['wallet_id']) ?? throw new WalletException('Target wallet not found.');

            $this->assertWalletUsable($oldWallet, $owner);
            $this->assertWalletUsable($newWallet, $owner);

            /** @var Category $category */
            $category = Category::query()->findOrFail($data['category_id']);
            $this->assertCategoryValidForTransaction($category, $owner, $nextType);

            // Reverse the previous transaction on the original wallet.
            $revertedOldBalance = $lockedTx->type->isCredit()
                ? Money::sub($oldWallet->balance, $lockedTx->amount)
                : Money::add($oldWallet->balance, $lockedTx->amount);

            if (Money::compare($revertedOldBalance, '0.00') < 0) {
                throw new InsufficientBalanceException('Cannot reverse original income because wallet balance is too low.');
            }

            $oldWallet->balance = $revertedOldBalance;

            // Apply the updated transaction on the target wallet.
            $targetStartingBalance = $oldWallet->id === $newWallet->id
                ? $revertedOldBalance
                : $newWallet->balance;

            $finalNewBalance = $nextType === TransactionType::Income
                ? Money::add($targetStartingBalance, $nextAmount)
                : Money::sub($targetStartingBalance, $nextAmount);

            if (Money::compare($finalNewBalance, '0.00') < 0) {
                throw new InsufficientBalanceException('Insufficient wallet balance for the updated expense.');
            }

            if ($oldWallet->id === $newWallet->id) {
                $oldWallet->balance = $finalNewBalance;
                $oldWallet->save();
            } else {
                $oldWallet->save();
                $newWallet->balance = $finalNewBalance;
                $newWallet->save();
            }

            $lockedTx->update([
                'wallet_id' => $newWallet->id,
                'category_id' => $category->id,
                'type' => $nextType,
                'amount' => $nextAmount,
                'balance_after' => $finalNewBalance,
                'description' => trim($data['description']),
                'occurred_at' => $data['occurred_at'],
            ]);

            return $lockedTx->refresh();
        });
    }

    public function delete(Transaction $transaction): void
    {
        if ($transaction->transfer_id !== null || ! $transaction->type->isMutable()) {
            throw new WalletException('Transfer and savings ledger entries cannot be deleted directly.');
        }

        DB::transaction(function () use ($transaction): void {
            /** @var Transaction $lockedTx */
            $lockedTx = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            /** @var Wallet $wallet */
            $wallet = Wallet::query()->whereKey($lockedTx->wallet_id)->lockForUpdate()->firstOrFail();

            if (! $wallet->isActive()) {
                throw new WalletException('Cannot delete a transaction from an inactive wallet.');
            }

            $revertedBalance = $lockedTx->type->isCredit()
                ? Money::sub($wallet->balance, $lockedTx->amount)
                : Money::add($wallet->balance, $lockedTx->amount);

            if (Money::compare($revertedBalance, '0.00') < 0) {
                throw new InsufficientBalanceException('Cannot delete this income transaction because the funds have already been spent.');
            }

            $wallet->update(['balance' => $revertedBalance]);
            $lockedTx->delete();
        });
    }

    /**
     * Build a filtered, sorted transaction query scoped to the given user.
     *
     * @param  array{
     *     search?: string|null,
     *     type?: string|null,
     *     category_id?: int|string|null,
     *     wallet_id?: int|string|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     sort?: string|null,
     *     direction?: string|null
     * }  $filters
     * @return Builder<Transaction>
     */
    public function filteredQuery(User $user, array $filters): Builder
    {
        $sortColumn = match ($filters['sort'] ?? 'occurred_at') {
            'amount' => 'amount',
            'created_at' => 'created_at',
            default => 'occurred_at',
        };

        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $search = $filters['search'] ?? null;
        $type = $filters['type'] ?? null;
        $categoryId = $filters['category_id'] ?? null;
        $walletId = $filters['wallet_id'] ?? null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

        return Transaction::query()
            ->where('user_id', $user->id)
            ->with(['category:id,name,slug,type,icon,color', 'wallet:id,name,currency', 'transfer.sender:id,name,email', 'transfer.receiver:id,name,email'])
            ->when(is_string($search) && trim($search) !== '', function (Builder $query) use ($search): void {
                $term = '%'.Str::lower(trim($search)).'%';
                $query->where(function (Builder $sub) use ($term): void {
                    $sub->whereRaw('LOWER(description) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(reference) LIKE ?', [$term]);
                });
            })
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', (string) $type))
            ->when($categoryId !== null && $categoryId !== '', fn (Builder $query) => $query->where('category_id', (int) $categoryId))
            ->when($walletId !== null && $walletId !== '', fn (Builder $query) => $query->where('wallet_id', (int) $walletId))
            ->when($dateFrom !== null && $dateFrom !== '', fn (Builder $query) => $query->whereDate('occurred_at', '>=', (string) $dateFrom))
            ->when($dateTo !== null && $dateTo !== '', fn (Builder $query) => $query->whereDate('occurred_at', '<=', (string) $dateTo))
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction);
    }

    private function assertWalletUsable(Wallet $wallet, User $user): void
    {
        if ($wallet->user_id !== $user->id) {
            throw new WalletException('You do not own this wallet.');
        }

        if (! $wallet->isActive()) {
            throw new WalletException("Wallet [{$wallet->name}] is not active.");
        }
    }

    private function assertCategoryValidForTransaction(Category $category, User $user, TransactionType $type): void
    {
        if ($category->user_id !== null && $category->user_id !== $user->id) {
            throw new WalletException('You do not have access to the selected category.');
        }

        $expectedCategoryType = $type === TransactionType::Income ? CategoryType::Income : CategoryType::Expense;

        if ($category->type !== $expectedCategoryType) {
            throw new WalletException('Selected category type does not match the transaction type.');
        }
    }

    private function generateReference(): string
    {
        return 'TXN-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
    }
}
