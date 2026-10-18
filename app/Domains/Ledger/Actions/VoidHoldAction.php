<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\InvalidHoldStateException;
use App\Domains\Ledger\Models\Hold;
use Illuminate\Support\Facades\DB;

class VoidHoldAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction
    ) {}

    public function execute(Hold $hold, ?string $reason = null): Hold
    {
        return DB::transaction(function () use ($hold, $reason) {
            $lockedHold = Hold::where('id', $hold->id)->lockForUpdate()->firstOrFail();

            if ($lockedHold->status !== 'active') {
                throw new InvalidHoldStateException('Hold has already been captured or released.');
            }

            $escrow = $lockedHold->escrowAccount;
            $customer = $lockedHold->account;

            $journalData = new JournalData(
                tenantId: $lockedHold->tenant_id,
                type: JournalType::REFUND,
                currency: $lockedHold->currency,
                entries: [
                    new EntryData($escrow->id, $lockedHold->amount, EntryDirection::CREDIT, ['role' => 'void_escrow']),
                    new EntryData($customer->id, $lockedHold->amount, EntryDirection::DEBIT, ['role' => 'void_return_customer']),
                ],
                description: 'Reservation released · '.($reason ?? 'Customer cancellation'),
                metadata: ['hold_id' => $lockedHold->id]
            );

            $journal = $this->createJournalAction->execute($journalData);

            $lockedHold->update([
                'status' => $lockedHold->expires_at?->isPast() ? 'expired' : 'voided',
                'voided_at' => now(),
                'void_journal_id' => $journal->id,
            ]);

            return $lockedHold;
        });
    }
}
