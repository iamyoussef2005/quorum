<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Events;

use App\Domains\Ledger\Models\Account;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AccountBalanceUpdatedEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Account $account,
        public int $oldBalance,
        public int $newBalance,
        public string $reason
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('tenant.'.$this->account->tenant_id.'.account.'.$this->account->id),
        ];
    }

    public function broadcastWhen(): bool
    {
        // The isolated playground updates from HTTP results and has no socket subscribers.
        return data_get($this->account->tenant?->settings, 'sandbox') !== true;
    }

    public function broadcastAs(): string
    {
        return 'balance.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'account_id' => $this->account->id,
            'account_number' => $this->account->account_number,
            'currency' => $this->account->currency,
            'old_balance' => $this->oldBalance,
            'new_balance' => $this->newBalance,
            'reason' => $this->reason,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
