<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdempotencyRecord extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id',
        'key',
        'request_path',
        'request_hash',
        'status',
        'status_code',
        'response_headers',
        'response_payload',
        'locked_until',
        'expires_at',
    ];

    protected $casts = [
        'status_code' => 'integer',
        'response_headers' => 'array',
        'response_payload' => 'array',
        'locked_until' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
