<?php

namespace App\Services;

use App\Enums\SavingsGoalStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\WalletException;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SavingsGoalService
{
    /**
     * @param  array{
     *     name: string,
     *     target_amount: string|int|float,
     *     wallet_id?: int|null,
     *     target_date?: string|null,
     *     color?: string|null,
     *     initial_deposit?: string|int|float|null
     * }  $data
     */
    public function create(User $user, array $data): SavingsGoal
    {
        $targetAmount = Money::normalize($data['target_amount']);

        if (! Money::isPositive($targetAmount)) {
            throw new WalletException('Target amount must be greater than zero.');
        }

        $walletId = isset($data['wallet_id']) ? (int) $data['wallet_id'] : null;

        if ($walletId !== null) {
            $wallet = Wallet::query()->findOrFail($walletId);

            if ($wallet->user_id !== $user->id) {
                throw new WalletException('You do not own the selected wallet.');
            }
        }

        return DB::transaction(function () use ($user, $data, $targetAmount, $walletId): SavingsGoal {
            $goal = SavingsGoal::query()->create([
                'user_id' => $user->id,
                'wallet_id' => $walletId,
                'name' => trim($data['name']),
                'target_amount' => $targetAmount,
                'current_amount' => '0.00',
                'target_date' => $data['target_date'] ?? null,
                'status' => SavingsGoalStatus::Active,
                'color' => $data['color'] ?? '#0F766E',
            ]);

            $initialDeposit = $data['initial_deposit'] ?? null;

            if ($initialDeposit !== null && Money::isPositive($initialDeposit)) {
                $targetWallet = $walletId !== null
                    ? Wallet::query()->findOrFail($walletId)
                    : $user->wallets()->active()->orderByDesc('is_primary')->orderBy('id')->first();

                if ($targetWallet === null) {
                    throw new WalletException('An active wallet is required to make an initial savings deposit.');
                }

                $goal = $this->contribute($user, $goal, $targetWallet, $initialDeposit);
            }

            return $goal;
        });
    }

    /**
     * @param  array{
     *     name: string,
     *     target_amount: string|int|float,
     *     wallet_id?: int|null,
     *     target_date?: string|null,
     *     status?: string|null,
     *     color?: string|null
     * }  $data
     */
    public function update(SavingsGoal $goal, User $user, array $data): SavingsGoal
    {
        $targetAmount = Money::normalize($data['target_amount']);

        if (! Money::isPositive($targetAmount)) {
            throw new WalletException('Target amount must be greater than zero.');
        }

        $walletId = isset($data['wallet_id']) ? (int) $data['wallet_id'] : null;

        if ($walletId !== null) {
            $wallet = Wallet::query()->findOrFail($walletId);

            if ($wallet->user_id !== $user->id) {
                throw new WalletException('You do not own the selected wallet.');
            }
        }

        $status = isset($data['status']) ? SavingsGoalStatus::from($data['status']) : $goal->status;

        if (Money::compare($goal->current_amount, $targetAmount) >= 0) {
            $status = SavingsGoalStatus::Completed;
        } elseif ($status === SavingsGoalStatus::Completed) {
            $status = SavingsGoalStatus::Active;
        }

        $goal->update([
            'name' => trim($data['name']),
            'target_amount' => $targetAmount,
            'wallet_id' => $walletId,
            'target_date' => $data['target_date'] ?? null,
            'status' => $status,
            'color' => $data['color'] ?? $goal->color,
        ]);

        return $goal->refresh();
    }

    public function contribute(User $user, SavingsGoal $goal, Wallet $wallet, string|int|float $amount): SavingsGoal
    {
        $normalizedAmount = Money::normalize($amount);

        if (! Money::isPositive($normalizedAmount)) {
            throw new WalletException('Contribution amount must be greater than zero.');
        }

        return DB::transaction(function () use ($user, $goal, $wallet, $normalizedAmount): SavingsGoal {
            /** @var Wallet $lockedWallet */
            $lockedWallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            /** @var SavingsGoal $lockedGoal */
            $lockedGoal = SavingsGoal::query()->whereKey($goal->id)->lockForUpdate()->firstOrFail();

            if ($lockedWallet->user_id !== $user->id || $lockedGoal->user_id !== $user->id) {
                throw new WalletException('Unauthorized savings goal or wallet access.');
            }

            if (! $lockedWallet->isActive()) {
                throw new WalletException('Source wallet must be active.');
            }

            if (Money::compare($lockedWallet->balance, $normalizedAmount) < 0) {
                throw new InsufficientBalanceException('Insufficient wallet balance for this savings contribution.');
            }

            $newWalletBalance = Money::sub($lockedWallet->balance, $normalizedAmount);
            $newGoalAmount = Money::add($lockedGoal->current_amount, $normalizedAmount);
            $nextStatus = Money::compare($newGoalAmount, $lockedGoal->target_amount) >= 0
                ? SavingsGoalStatus::Completed
                : SavingsGoalStatus::Active;

            $lockedWallet->update(['balance' => $newWalletBalance]);

            Transaction::query()->create([
                'user_id' => $user->id,
                'wallet_id' => $lockedWallet->id,
                'category_id' => null,
                'transfer_id' => null,
                'type' => TransactionType::SavingsDeposit,
                'amount' => $normalizedAmount,
                'balance_after' => $newWalletBalance,
                'description' => "Savings deposit: {$lockedGoal->name}",
                'occurred_at' => now(),
                'reference' => 'TXN-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'metadata' => [
                    'savings_goal_id' => $lockedGoal->id,
                    'savings_action' => 'contribute',
                ],
            ]);

            $lockedGoal->update([
                'current_amount' => $newGoalAmount,
                'status' => $nextStatus,
            ]);

            return $lockedGoal->refresh();
        });
    }

    public function withdraw(User $user, SavingsGoal $goal, Wallet $wallet, string|int|float $amount): SavingsGoal
    {
        $normalizedAmount = Money::normalize($amount);

        if (! Money::isPositive($normalizedAmount)) {
            throw new WalletException('Withdrawal amount must be greater than zero.');
        }

        return DB::transaction(function () use ($user, $goal, $wallet, $normalizedAmount): SavingsGoal {
            /** @var Wallet $lockedWallet */
            $lockedWallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            /** @var SavingsGoal $lockedGoal */
            $lockedGoal = SavingsGoal::query()->whereKey($goal->id)->lockForUpdate()->firstOrFail();

            if ($lockedWallet->user_id !== $user->id || $lockedGoal->user_id !== $user->id) {
                throw new WalletException('Unauthorized savings goal or wallet access.');
            }

            if (! $lockedWallet->isActive()) {
                throw new WalletException('Destination wallet must be active.');
            }

            if (Money::compare($lockedGoal->current_amount, $normalizedAmount) < 0) {
                throw new InsufficientBalanceException('Withdrawal exceeds the saved amount in this goal.');
            }

            $newWalletBalance = Money::add($lockedWallet->balance, $normalizedAmount);
            $newGoalAmount = Money::sub($lockedGoal->current_amount, $normalizedAmount);
            $nextStatus = Money::compare($newGoalAmount, $lockedGoal->target_amount) >= 0
                ? SavingsGoalStatus::Completed
                : SavingsGoalStatus::Active;

            $lockedWallet->update(['balance' => $newWalletBalance]);

            Transaction::query()->create([
                'user_id' => $user->id,
                'wallet_id' => $lockedWallet->id,
                'category_id' => null,
                'transfer_id' => null,
                'type' => TransactionType::SavingsWithdrawal,
                'amount' => $normalizedAmount,
                'balance_after' => $newWalletBalance,
                'description' => "Savings withdrawal: {$lockedGoal->name}",
                'occurred_at' => now(),
                'reference' => 'TXN-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'metadata' => [
                    'savings_goal_id' => $lockedGoal->id,
                    'savings_action' => 'withdraw',
                ],
            ]);

            $lockedGoal->update([
                'current_amount' => $newGoalAmount,
                'status' => $nextStatus,
            ]);

            return $lockedGoal->refresh();
        });
    }

    public function delete(User $user, SavingsGoal $goal): void
    {
        DB::transaction(function () use ($user, $goal): void {
            /** @var SavingsGoal $lockedGoal */
            $lockedGoal = SavingsGoal::query()->whereKey($goal->id)->lockForUpdate()->firstOrFail();

            if ($lockedGoal->user_id !== $user->id) {
                throw new WalletException('Unauthorized savings goal access.');
            }

            if (Money::isPositive($lockedGoal->current_amount)) {
                $returnWallet = $lockedGoal->wallet_id !== null
                    ? Wallet::query()->whereKey($lockedGoal->wallet_id)->where('user_id', $user->id)->active()->first()
                    : null;

                $returnWallet ??= $user->wallets()->active()->orderByDesc('is_primary')->orderBy('id')->first();

                if ($returnWallet === null) {
                    throw new WalletException('An active wallet is required to return saved funds before deleting this goal.');
                }

                $this->withdraw($user, $lockedGoal, $returnWallet, $lockedGoal->current_amount);
            }

            $lockedGoal->delete();
        });
    }
}
