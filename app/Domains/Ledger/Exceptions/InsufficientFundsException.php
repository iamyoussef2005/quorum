<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use RuntimeException;

class InsufficientFundsException extends RuntimeException
{
    public function __construct(string $accountId, int $currentBalance, int $attemptedAmount, int $overdraftLimit = 0)
    {
        parent::__construct(
            sprintf(
                'Insufficient funds in account [%s]. Available balance: %d (Overdraft limit: %d), attempted debit: %d.',
                $accountId,
                $currentBalance,
                $overdraftLimit,
                $attemptedAmount
            )
        );
    }
}
