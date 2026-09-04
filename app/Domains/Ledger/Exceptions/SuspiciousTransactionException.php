<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use RuntimeException;

class SuspiciousTransactionException extends RuntimeException
{
    public function __construct(
        public string $ruleViolated,
        public string $reason,
        public array $details = []
    ) {
        parent::__construct("Security Alert [{$ruleViolated}]: {$reason}");
    }
}
