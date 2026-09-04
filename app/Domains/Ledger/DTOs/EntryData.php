<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

use App\Domains\Ledger\Enums\EntryDirection;

readonly class EntryData
{
    public function __construct(
        public string $accountId,
        public int $amount,
        public EntryDirection $direction,
        public array $metadata = []
    ) {
        if ($this->amount <= 0) {
            throw new \InvalidArgumentException('Entry amount must be strictly greater than zero.');
        }
    }

    public static function debit(string $accountId, int $amount, array $metadata = []): self
    {
        return new self($accountId, $amount, EntryDirection::DEBIT, $metadata);
    }

    public static function credit(string $accountId, int $amount, array $metadata = []): self
    {
        return new self($accountId, $amount, EntryDirection::CREDIT, $metadata);
    }
}
