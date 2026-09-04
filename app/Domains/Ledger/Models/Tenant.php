<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Tenant extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'api_key_hash',
        'webhook_url',
        'webhook_secret',
        'is_active',
        'settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    protected $hidden = [
        'api_key_hash',
        'webhook_secret',
    ];

    public static function createWithApiKey(string $name, ?string $webhookUrl = null): array
    {
        $plainApiKey = 'ak_' . Str::random(32);
        $webhookSecret = 'whsec_' . Str::random(32);

        $tenant = static::create([
            'name' => $name,
            'api_key_hash' => hash('sha256', $plainApiKey),
            'webhook_url' => $webhookUrl,
            'webhook_secret' => $webhookSecret,
            'is_active' => true,
        ]);

        return [
            'tenant' => $tenant,
            'plain_api_key' => $plainApiKey,
            'webhook_secret' => $webhookSecret,
        ];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class);
    }

    public function webhookDeliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
