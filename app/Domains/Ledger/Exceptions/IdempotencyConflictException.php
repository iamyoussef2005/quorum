<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use RuntimeException;

class IdempotencyConflictException extends RuntimeException
{
    public function __construct(string $key)
    {
        parent::__construct(
            sprintf('A request with idempotency key [%s] is currently in progress or has already conflicting payload.', $key)
        );
    }
}
