<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum EntryDirection: string
{
    case DEBIT = 'debit';
    case CREDIT = 'credit';

    public function isDebit(): bool
    {
        return $this === self::DEBIT;
    }

    public function isCredit(): bool
    {
        return $this === self::CREDIT;
    }
}
