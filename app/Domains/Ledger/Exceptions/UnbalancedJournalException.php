<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use RuntimeException;

class UnbalancedJournalException extends RuntimeException
{
    public function __construct(int $totalDebits, int $totalCredits)
    {
        parent::__construct(
            sprintf(
                'Journal entries are unbalanced. Total Debits (%d) must exactly equal Total Credits (%d). Delta: %d',
                $totalDebits,
                $totalCredits,
                abs($totalDebits - $totalCredits)
            )
        );
    }
}
