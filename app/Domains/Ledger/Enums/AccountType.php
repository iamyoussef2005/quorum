<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum AccountType: string
{
    case ASSET = 'asset';
    case LIABILITY = 'liability';
    case EQUITY = 'equity';
    case REVENUE = 'revenue';
    case EXPENSE = 'expense';

    /**
     * Determines whether debits increase or decrease the balance.
     * In standard accounting:
     * - Assets and Expenses increase with Debits.
     * - Liabilities, Equity, and Revenue increase with Credits.
     */
    public function increasesWithDebit(): bool
    {
        return match ($this) {
            self::ASSET, self::EXPENSE => true,
            self::LIABILITY, self::EQUITY, self::REVENUE => false,
        };
    }
}
