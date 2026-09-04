<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use App\Domains\Ledger\Enums\JournalStatus;
use App\Domains\Ledger\Enums\JournalType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Journal extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id',
        'reference_id',
        'idempotency_key',
        'type',
        'status',
        'currency',
        'amount',
        'description',
        'metadata',
    ];

    protected $casts = [
        'type' => JournalType::class,
        'status' => JournalStatus::class,
        'amount' => 'integer',
        'metadata' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function isBalanced(): bool
    {
        $debits = (int) $this->entries()->where('direction', 'debit')->sum('amount');
        $credits = (int) $this->entries()->where('direction', 'credit')->sum('amount');

        return $debits === $credits && $debits === $this->amount;
    }
}
