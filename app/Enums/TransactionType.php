<?php

namespace App\Enums;

enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case SavingsDeposit = 'savings_deposit';
    case SavingsWithdrawal = 'savings_withdrawal';

    public function label(): string
    {
        return match ($this) {
            self::Income => 'Income',
            self::Expense => 'Expense',
            self::TransferIn => 'Transfer In',
            self::TransferOut => 'Transfer Out',
            self::SavingsDeposit => 'Savings Deposit',
            self::SavingsWithdrawal => 'Savings Withdrawal',
        };
    }

    public function isCredit(): bool
    {
        return $this === self::Income
            || $this === self::TransferIn
            || $this === self::SavingsWithdrawal;
    }

    public function isDebit(): bool
    {
        return $this === self::Expense
            || $this === self::TransferOut
            || $this === self::SavingsDeposit;
    }

    public function isMutable(): bool
    {
        return $this === self::Income || $this === self::Expense;
    }
}
