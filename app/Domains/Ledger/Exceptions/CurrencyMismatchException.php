<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use RuntimeException;

class CurrencyMismatchException extends RuntimeException
{
    public function __construct(string $expectedCurrency, string $givenCurrency, string $accountId)
    {
        parent::__construct(
            sprintf('Currency mismatch for account [%s]. Expected [%s], received [%s].', $accountId, $expectedCurrency, $givenCurrency)
        );
    }
}
