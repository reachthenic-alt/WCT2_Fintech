<?php

namespace App\Exceptions;

class InsufficientBalanceException extends WalletException
{
    public function __construct(string $message = 'Insufficient wallet balance for this operation.')
    {
        parent::__construct($message);
    }
}
