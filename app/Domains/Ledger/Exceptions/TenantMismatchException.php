<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

class TenantMismatchException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('All accounts must belong to the journal tenant.');
    }
}
