<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\UnbalancedJournalException;

readonly class JournalData
{
    /**
     * @param  array<EntryData>  $entries
     */
    public function __construct(
        public ?string $tenantId,
        public JournalType $type,
        public string $currency,
        public array $entries,
        public ?string $description = null,
        public ?string $referenceId = null,
        public ?string $idempotencyKey = null,
        public array $metadata = []
    ) {
        $this->validateBalance();
    }

    private function validateBalance(): void
    {
        if (count($this->entries) < 2) {
            throw new \InvalidArgumentException('A journal requires at least two entries.');
        }
        $totalDebits = 0;
        $totalCredits = 0;

        foreach ($this->entries as $entry) {
            if ($entry->direction->isDebit()) {
                $totalDebits += $entry->amount;
            } else {
                $totalCredits += $entry->amount;
            }
        }

        if ($totalDebits !== $totalCredits) {
            throw new UnbalancedJournalException($totalDebits, $totalCredits);
        }
    }

    public function totalAmount(): int
    {
        $total = 0;
        foreach ($this->entries as $entry) {
            if ($entry->direction->isDebit()) {
                $total += $entry->amount;
            }
        }

        return $total;
    }
}
