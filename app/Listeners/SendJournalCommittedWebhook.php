<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domains\Ledger\Events\JournalCommittedEvent;
use App\Jobs\DispatchTenantWebhookJob;

class SendJournalCommittedWebhook
{
    public function handle(JournalCommittedEvent $event): void
    {
        $journal = $event->journal;

        if (! $journal->tenant_id || ! $journal->tenant?->webhook_url) {
            return;
        }

        DispatchTenantWebhookJob::dispatch(
            tenantId: $journal->tenant_id,
            event: 'journal.committed',
            payload: [
                'id' => $journal->id,
                'reference_id' => $journal->reference_id,
                'type' => $journal->type->value,
                'status' => $journal->status->value,
                'currency' => $journal->currency,
                'amount' => $journal->amount,
                'description' => $journal->description,
                'entries_count' => $journal->entries()->count(),
                'committed_at' => $journal->created_at->toIso8601String(),
            ]
        );
    }
}
