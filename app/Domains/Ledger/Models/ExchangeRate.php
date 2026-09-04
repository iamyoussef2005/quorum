<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'base_currency',
        'target_currency',
        'rate',
        'fee_percentage',
        'is_active',
        'last_updated_at',
    ];

    protected $casts = [
        'rate' => 'float',
        'fee_percentage' => 'float',
        'is_active' => 'boolean',
        'last_updated_at' => 'datetime',
    ];

    public static function convert(string $fromCurrency, string $toCurrency, int $amountCents): array
    {
        $from = strtoupper($fromCurrency);
        $to = strtoupper($toCurrency);

        if ($from === $to) {
            return [
                'converted_amount' => $amountCents,
                'rate' => 1.0,
                'fee_amount' => 0,
                'net_amount' => $amountCents,
            ];
        }

        $rateRecord = static::query()
            ->where('base_currency', $from)
            ->where('target_currency', $to)
            ->where('is_active', true)
            ->firstOrFail();

        $feeAmount = (int) round($amountCents * ($rateRecord->fee_percentage / 100));
        $netBaseAmount = $amountCents - $feeAmount;
        $targetAmount = (int) round($netBaseAmount * $rateRecord->rate);

        return [
            'rate_id' => $rateRecord->id,
            'rate' => $rateRecord->rate,
            'fee_percentage' => $rateRecord->fee_percentage,
            'fee_amount' => $feeAmount,
            'net_base_amount' => $netBaseAmount,
            'target_amount' => $targetAmount,
        ];
    }
}
