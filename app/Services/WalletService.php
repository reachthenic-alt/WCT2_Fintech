<?php

namespace App\Services;

use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Enums\WalletStatus;
use App\Exceptions\WalletException;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function __construct(
        private CategoryService $categoryService,
        private TransactionService $transactionService,
    ) {}

    public function ensurePrimaryWallet(User $user): Wallet
    {
        $existing = $user->wallets()->orderByDesc('is_primary')->orderBy('id')->first();

        if ($existing !== null) {
            if (! $existing->is_primary) {
                $existing->update(['is_primary' => true]);
            }

            return $existing;
        }

        return Wallet::query()->create([
            'user_id' => $user->id,
            'name' => 'Main Wallet',
            'currency' => 'USD',
            'balance' => '0.00',
            'status' => WalletStatus::Active,
            'is_primary' => true,
        ]);
    }

    /**
     * @param  array{name: string, currency?: string, is_primary?: bool, initial_deposit?: string|int|float|null}  $data
     */
    public function createWallet(User $user, array $data): Wallet
    {
        return DB::transaction(function () use ($user, $data): Wallet {
            $hasWallets = $user->wallets()->exists();
            $makePrimary = ! $hasWallets || (bool) ($data['is_primary'] ?? false);

            if ($makePrimary && $hasWallets) {
                $user->wallets()->where('is_primary', true)->update(['is_primary' => false]);
            }

            $wallet = Wallet::query()->create([
                'user_id' => $user->id,
                'name' => trim($data['name']),
                'currency' => strtoupper($data['currency'] ?? 'USD'),
                'balance' => '0.00',
                'status' => WalletStatus::Active,
                'is_primary' => $makePrimary,
            ]);

            $initialDeposit = $data['initial_deposit'] ?? null;

            if ($initialDeposit !== null && Money::isPositive($initialDeposit)) {
                $this->topUp($user, $wallet, $initialDeposit, 'Initial wallet deposit');
                $wallet->refresh();
            }

            return $wallet;
        });
    }

    /**
     * @param  array{name?: string, status?: string, is_primary?: bool}  $data
     */
    public function updateWallet(Wallet $wallet, array $data): Wallet
    {
        return DB::transaction(function () use ($wallet, $data): Wallet {
            /** @var Wallet $locked */
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $makePrimary = (bool) ($data['is_primary'] ?? $locked->is_primary);
            $nextStatus = isset($data['status']) ? WalletStatus::from($data['status']) : $locked->status;

            if ($locked->is_primary && ! $makePrimary) {
                throw new WalletException('Promote another wallet to primary before unsetting the primary wallet.');
            }

            if ($locked->is_primary && $nextStatus !== WalletStatus::Active) {
                throw new WalletException('Your primary wallet must remain active.');
            }

            if ($makePrimary && ! $locked->is_primary) {
                Wallet::query()
                    ->where('user_id', $locked->user_id)
                    ->where('is_primary', true)
                    ->whereKeyNot($locked->id)
                    ->update(['is_primary' => false]);
            }

            $locked->update([
                'name' => isset($data['name']) ? trim($data['name']) : $locked->name,
                'status' => $nextStatus,
                'is_primary' => $makePrimary,
            ]);

            return $locked->refresh();
        });
    }

    public function topUp(User $user, Wallet $wallet, string|int|float $amount, ?string $description = null): Transaction
    {
        $category = $this->categoryService->getSystemCategory('other-income', CategoryType::Income);

        return $this->transactionService->record($user, [
            'wallet_id' => $wallet->id,
            'category_id' => $category->id,
            'type' => TransactionType::Income->value,
            'amount' => $amount,
            'description' => $description !== null && trim($description) !== '' ? trim($description) : 'Wallet Top-Up',
            'occurred_at' => now(),
            'metadata' => ['source' => 'wallet_top_up'],
        ]);
    }
}
