<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Events;

use App\Domains\Ledger\Models\Journal;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class JournalCommittedEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Journal $journal
    ) {}
}
