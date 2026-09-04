<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum JournalType: string
{
    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';
    case TRANSFER = 'transfer';
    case FEE = 'fee';
    case SETTLEMENT = 'settlement';
    case REFUND = 'refund';
    case ADJUSTMENT = 'adjustment';
}
