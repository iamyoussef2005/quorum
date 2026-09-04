<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum AccountStatus: string
{
    case ACTIVE = 'active';
    case FROZEN = 'frozen';
    case CLOSED = 'closed';

    public function canTransact(): bool
    {
        return $this === self::ACTIVE;
    }
}
