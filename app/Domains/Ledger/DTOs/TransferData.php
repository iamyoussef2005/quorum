<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

readonly class TransferData
{
    public function __construct(
        public ?string $tenantId,
        public string $sourceAccountId,
        public string $destinationAccountId,
        public int $amount,
        public string $currency,
        public ?string $description = null,
        public ?string $idempotencyKey = null,
        public array $metadata = []
    ) {
        if ($this->amount <= 0) {
            throw new \InvalidArgumentException('Transfer amount must be strictly greater than zero.');
        }

        if ($this->sourceAccountId === $this->destinationAccountId) {
            throw new \InvalidArgumentException('Source and destination accounts cannot be identical.');
        }
    }
}
