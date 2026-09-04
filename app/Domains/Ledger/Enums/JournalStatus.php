<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum JournalStatus: string
{
    case PENDING = 'pending';
    case COMMITTED = 'committed';
    case REVERSED = 'reversed';
    case FAILED = 'failed';
}
