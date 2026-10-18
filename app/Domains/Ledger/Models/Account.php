<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Enums\EntryDirection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Account extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id',
        'holder_type',
        'holder_id',
        'account_number',
        'name',
        'currency',
        'type',
        'status',
        'cached_balance',
        'allow_overdraft',
        'overdraft_limit',
        'version',
        'metadata',
    ];

    protected $casts = [
        'type' => AccountType::class,
        'status' => AccountStatus::class,
        'cached_balance' => 'integer',
        'allow_overdraft' => 'boolean',
        'overdraft_limit' => 'integer',
        'version' => 'integer',
        'metadata' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * Computes the mathematical balance strictly from all recorded ledger entries.
     * This verifies the golden rule of double-entry accounting.
     */
    public function calculateActualBalance(): int
    {
        $debits = (int) $this->entries()
            ->where('direction', EntryDirection::DEBIT->value)
            ->sum('amount');

        $credits = (int) $this->entries()
            ->where('direction', EntryDirection::CREDIT->value)
            ->sum('amount');

        return $this->type->increasesWithDebit()
            ? ($debits - $credits)
            : ($credits - $debits);
    }

    /**
     * Checks if the cached balance matches the actual ledger sum.
     */
    public function isAuditedAndBalanced(): bool
    {
        return $this->calculateActualBalance() === $this->cached_balance;
    }

    /**
     * Determines whether the account has enough liquidity for a given deduction.
     */
    public function canAfford(int $deductionAmount): bool
    {
        $minAllowedBalance = $this->allow_overdraft ? -$this->overdraft_limit : 0;

        return ($this->cached_balance - $deductionAmount) >= $minAllowedBalance;
    }
}
