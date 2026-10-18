<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
        'rate' => 'decimal:6',
        'fee_percentage' => 'decimal:2',
        'is_active' => 'boolean',
        'last_updated_at' => 'datetime',
    ];

    public static function convert(string $fromCurrency, string $toCurrency, int $amountCents): array
    {
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('Exchange amount must be positive.');
        }
        $from = strtoupper($fromCurrency);
        $to = strtoupper($toCurrency);

        if ($from === $to) {
            return [
                'target_amount' => $amountCents,
                'rate' => '1.000000',
                'fee_amount' => 0,
                'net_base_amount' => $amountCents,
            ];
        }

        $rateRecord = static::query()
            ->where('base_currency', $from)
            ->where('target_currency', $to)
            ->where('is_active', true)
            ->firstOrFail();

        $feeAmount = BigDecimal::of($amountCents)->multipliedBy($rateRecord->fee_percentage)
            ->dividedBy(100, 0, RoundingMode::HALF_UP)->toInt();
        $netBaseAmount = $amountCents - $feeAmount;
        $targetAmount = BigDecimal::of($netBaseAmount)->multipliedBy($rateRecord->rate)
            ->toScale(0, RoundingMode::HALF_UP)->toInt();
        if ($netBaseAmount <= 0 || $targetAmount <= 0) {
            throw new \InvalidArgumentException('Exchange amount is too small after fees and rounding.');
        }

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
