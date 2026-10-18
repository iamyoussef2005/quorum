<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Ledger\Exceptions\SuspiciousTransactionException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\LedgerEntry;

class FraudDetector
{
    public const MAX_TRANSFERS_PER_MINUTE = 5;

    public const MAX_SINGLE_TRANSFER_AMOUNT = 50_000_000; // $500,000.00 (in cents)

    /**
     * Inspects a requested transfer against real-time heuristic rules.
     * Throws SuspiciousTransactionException if a rule is violated.
     */
    public function inspect(string $sourceAccountId, string $destinationAccountId, int $amount, array $metadata = []): void
    {
        // Rule 1: Self Transfer
        if ($sourceAccountId === $destinationAccountId) {
            throw new SuspiciousTransactionException(
                'CIRCULAR_FLOW',
                'Source and destination account cannot be identical.',
                ['source_id' => $sourceAccountId]
            );
        }

        // Rule 2: Single Transaction Threshold
        if ($amount > self::MAX_SINGLE_TRANSFER_AMOUNT) {
            throw new SuspiciousTransactionException(
                'AMOUNT_THRESHOLD_BREACH',
                'Transaction exceeds maximum unverified threshold ($500,000.00). Requires Tier-2 AML verification.',
                ['amount' => $amount, 'max_allowed' => self::MAX_SINGLE_TRANSFER_AMOUNT]
            );
        }

        // Rule 3: Velocity Limit (Rapid repetitive transactions)
        $source = Account::findOrFail($sourceAccountId);
        $recentCount = LedgerEntry::query()
            ->where('account_id', $sourceAccountId)
            ->where('direction', $source->type->increasesWithDebit() ? 'credit' : 'debit')
            ->whereHas('journal', fn ($query) => $query->where('type', 'transfer'))
            ->where('created_at', '>=', now()->subMinute())
            ->count();

        if ($recentCount >= self::MAX_TRANSFERS_PER_MINUTE) {
            throw new SuspiciousTransactionException(
                'VELOCITY_LIMIT_EXCEEDED',
                'Rate limit exceeded: Account attempted more than '.self::MAX_TRANSFERS_PER_MINUTE.' transfers within 60 seconds.',
                ['transfers_in_last_minute' => $recentCount]
            );
        }

        // Rule 4: Account Risk Profile
        if (isset($source->metadata['risk_score']) && $source->metadata['risk_score'] > 80) {
            throw new SuspiciousTransactionException(
                'HIGH_RISK_ACCOUNT',
                'Account is flagged with high risk profile and requires manual review.',
                ['risk_score' => $source->metadata['risk_score']]
            );
        }
    }
}
