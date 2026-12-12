<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Enums\TransferStatus;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\WalletException;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransferService
{
    public function execute(
        User $sender,
        Wallet $senderWallet,
        User $receiver,
        string|int|float $amount,
        ?string $note = null,
    ): Transfer {
        if ($sender->id === $receiver->id) {
            throw new WalletException('You cannot transfer funds to yourself.');
        }

        if ($senderWallet->user_id !== $sender->id) {
            throw new WalletException('You are not authorized to transfer from this wallet.');
        }

        $normalizedAmount = Money::normalize($amount);

        if (! Money::isPositive($normalizedAmount)) {
            throw new WalletException('Transfer amount must be greater than zero.');
        }

        return DB::transaction(function () use ($sender, $senderWallet, $receiver, $normalizedAmount, $note): Transfer {
            $receiverWalletId = $receiver->wallets()
                ->active()
                ->where('currency', $senderWallet->currency)
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->value('id');

            if ($receiverWalletId === null) {
                throw new WalletException("Recipient does not have an active {$senderWallet->currency} wallet to receive funds.");
            }

            if ($senderWallet->id === $receiverWalletId) {
                throw new WalletException('Cannot transfer between the same wallet.');
            }

            // Lock wallets in deterministic ID order to avoid deadlocks under concurrent transfers.
            $ids = [$senderWallet->id, (int) $receiverWalletId];
            sort($ids);

            $lockedWallets = Wallet::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Wallet|null $lockedSenderWallet */
            $lockedSenderWallet = $lockedWallets->get($senderWallet->id);
            /** @var Wallet|null $lockedReceiverWallet */
            $lockedReceiverWallet = $lockedWallets->get((int) $receiverWalletId);

            if ($lockedSenderWallet === null || $lockedReceiverWallet === null) {
                throw new WalletException('Unable to locate wallets for transfer.');
            }

            if ($lockedSenderWallet->user_id !== $sender->id || $lockedReceiverWallet->user_id !== $receiver->id) {
                throw new WalletException('Wallet ownership verification failed.');
            }

            if (! $lockedSenderWallet->isActive()) {
                throw new WalletException('Your source wallet is not active.');
            }

            if (! $lockedReceiverWallet->isActive()) {
                throw new WalletException('Recipient wallet is not active.');
            }

            if ($lockedSenderWallet->currency !== $lockedReceiverWallet->currency) {
                throw new WalletException('Cross-currency transfers are not supported.');
            }

            if (Money::compare($lockedSenderWallet->balance, $normalizedAmount) < 0) {
                throw new InsufficientBalanceException('Insufficient balance to complete this transfer.');
            }

            $senderNewBalance = Money::sub($lockedSenderWallet->balance, $normalizedAmount);
            $receiverNewBalance = Money::add($lockedReceiverWallet->balance, $normalizedAmount);

            $lockedSenderWallet->update(['balance' => $senderNewBalance]);
            $lockedReceiverWallet->update(['balance' => $receiverNewBalance]);

            $executedAt = now();
            $reference = 'TRF-'.$executedAt->format('Ymd').'-'.Str::upper(Str::random(8));
            $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;

            $transfer = Transfer::query()->create([
                'sender_user_id' => $sender->id,
                'receiver_user_id' => $receiver->id,
                'sender_wallet_id' => $lockedSenderWallet->id,
                'receiver_wallet_id' => $lockedReceiverWallet->id,
                'amount' => $normalizedAmount,
                'reference' => $reference,
                'note' => $cleanNote,
                'status' => TransferStatus::Completed,
                'executed_at' => $executedAt,
            ]);

            Transaction::query()->create([
                'user_id' => $sender->id,
                'wallet_id' => $lockedSenderWallet->id,
                'category_id' => null,
                'transfer_id' => $transfer->id,
                'type' => TransactionType::TransferOut,
                'amount' => $normalizedAmount,
                'balance_after' => $senderNewBalance,
                'description' => "Transfer to {$receiver->name}".($cleanNote !== null ? " — {$cleanNote}" : ''),
                'occurred_at' => $executedAt,
                'reference' => $reference.'-OUT',
                'metadata' => [
                    'counterparty_user_id' => $receiver->id,
                    'counterparty_name' => $receiver->name,
                    'counterparty_email' => $receiver->email,
                    'transfer_reference' => $reference,
                ],
            ]);

            Transaction::query()->create([
                'user_id' => $receiver->id,
                'wallet_id' => $lockedReceiverWallet->id,
                'category_id' => null,
                'transfer_id' => $transfer->id,
                'type' => TransactionType::TransferIn,
                'amount' => $normalizedAmount,
                'balance_after' => $receiverNewBalance,
                'description' => "Transfer from {$sender->name}".($cleanNote !== null ? " — {$cleanNote}" : ''),
                'occurred_at' => $executedAt,
                'reference' => $reference.'-IN',
                'metadata' => [
                    'counterparty_user_id' => $sender->id,
                    'counterparty_name' => $sender->name,
                    'counterparty_email' => $sender->email,
                    'transfer_reference' => $reference,
                ],
            ]);

            return $transfer->load(['sender:id,name,email', 'receiver:id,name,email', 'senderWallet:id,name,currency', 'receiverWallet:id,name,currency']);
        });
    }
}
