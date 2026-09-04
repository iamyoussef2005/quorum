<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Hold extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id',
        'account_id',
        'escrow_account_id',
        'journal_id',
        'amount',
        'currency',
        'status',
        'capture_journal_id',
        'void_journal_id',
        'expires_at',
        'captured_at',
        'voided_at',
        'description',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'integer',
        'metadata' => 'array',
        'expires_at' => 'datetime',
        'captured_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function escrowAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'escrow_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function captureJournal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'capture_journal_id');
    }

    public function voidJournal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'void_journal_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
