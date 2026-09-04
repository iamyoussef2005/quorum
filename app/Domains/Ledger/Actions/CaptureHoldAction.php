<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use Illuminate\Support\Facades\DB;

class CaptureHoldAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction
    ) {}

    public function execute(Hold $hold, Account $destinationAccount, ?int $captureAmount = null): Hold
    {
        return DB::transaction(function () use ($hold, $destinationAccount, $captureAmount) {
            $lockedHold = Hold::where('id', $hold->id)->lockForUpdate()->firstOrFail();

            if (! $lockedHold->isActive()) {
                throw new \IllegalStateException("Hold [{$lockedHold->id}] cannot be captured because it is {$lockedHold->status}.");
            }

            $amountToCapture = $captureAmount ?? $lockedHold->amount;

            if ($amountToCapture > $lockedHold->amount) {
                throw new \InvalidArgumentException("Capture amount ({$amountToCapture}) exceeds held amount ({$lockedHold->amount}).");
            }

            $escrow = $lockedHold->escrowAccount;

            // Capture: Escrow is Credited, Destination is Debited
            $journalData = new JournalData(
                tenantId: $lockedHold->tenant_id,
                type: JournalType::SETTLEMENT,
                currency: $lockedHold->currency,
                entries: [
                    new EntryData($escrow->id, $amountToCapture, EntryDirection::CREDIT, ['role' => 'capture_from_escrow']),
                    new EntryData($destinationAccount->id, $amountToCapture, EntryDirection::DEBIT, ['role' => 'capture_to_merchant']),
                ],
                description: "Captured hold [{$lockedHold->id}] to {$destinationAccount->account_number}"
            );

            $journal = $this->createJournalAction->execute($journalData);

            // If captured partially, return the remainder to the original customer account!
            if ($amountToCapture < $lockedHold->amount) {
                $remainder = $lockedHold->amount - $amountToCapture;
                $customerAccount = $lockedHold->account;

                $remJournalData = new JournalData(
                    tenantId: $lockedHold->tenant_id,
                    type: JournalType::REFUND,
                    currency: $lockedHold->currency,
                    entries: [
                        new EntryData($escrow->id, $remainder, EntryDirection::CREDIT, ['role' => 'remainder_escrow']),
                        new EntryData($customerAccount->id, $remainder, EntryDirection::DEBIT, ['role' => 'remainder_refund']),
                    ],
                    description: "Partial capture remainder release for hold [{$lockedHold->id}]"
                );

                $this->createJournalAction->execute($remJournalData);
            }

            $lockedHold->update([
                'status' => 'captured',
                'captured_at' => now(),
                'capture_journal_id' => $journal->id,
            ]);

            return $lockedHold;
        });
    }
}
