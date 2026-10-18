<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\InvalidHoldStateException;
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
                throw new InvalidHoldStateException('Hold is no longer active.');
            }

            $amountToCapture = $captureAmount ?? $lockedHold->amount;

            if ($amountToCapture <= 0 || $amountToCapture > $lockedHold->amount) {
                throw new \InvalidArgumentException("Capture amount ({$amountToCapture}) exceeds held amount ({$lockedHold->amount}).");
            }

            $escrow = $lockedHold->escrowAccount;
            if ($destinationAccount->id === $escrow->id || ! $destinationAccount->type->increasesWithDebit()) {
                throw new \InvalidArgumentException('Capture requires a distinct debit-normal destination account.');
            }

            // Lock the entire settlement set before either journal writes balances.
            Account::whereIn('id', [$escrow->id, $destinationAccount->id, $lockedHold->account_id])
                ->orderBy('id')->lockForUpdate()->get();

            // Capture: Escrow is Credited, Destination is Debited
            $journalData = new JournalData(
                tenantId: $lockedHold->tenant_id,
                type: JournalType::SETTLEMENT,
                currency: $lockedHold->currency,
                entries: [
                    new EntryData($escrow->id, $amountToCapture, EntryDirection::CREDIT, ['role' => 'capture_from_escrow']),
                    new EntryData($destinationAccount->id, $amountToCapture, EntryDirection::DEBIT, ['role' => 'capture_to_merchant']),
                ],
                description: 'Reservation captured · '.$destinationAccount->name,
                metadata: ['hold_id' => $lockedHold->id]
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
                    description: 'Uncaptured reservation · refund to customer',
                    metadata: ['hold_id' => $lockedHold->id]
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
