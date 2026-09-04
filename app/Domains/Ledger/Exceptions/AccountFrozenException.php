<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use RuntimeException;

class AccountFrozenException extends RuntimeException
{
    public function __construct(string $accountId, string $status)
    {
        parent::__construct(
            sprintf('Account [%s] cannot perform transactions because its status is [%s].', $accountId, $status)
        );
    }
}
