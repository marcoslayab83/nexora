<?php

namespace App\Models;

use App\Support\CurrencyHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashSession extends Model
{
    protected $fillable = [
        'cash_register_id',
        'user_id',
        'opened_at',
        'closed_at',
        'opening_bs',
        'opening_usd',
        'expected_cash_bs',
        'expected_cash_usd',
        'counted_cash_bs',
        'counted_cash_usd',
        'difference_bs',
        'difference_usd',
        'saved_cash_bs',
        'saved_cash_usd',
        'closing_exchange_rate_bs',
        'total_sales_usd',
        'total_cost_usd',
        'estimated_profit_usd',
        'status',
        'closing_notes',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_bs' => 'decimal:2',
            'opening_usd' => 'decimal:2',
            'expected_cash_bs' => 'decimal:2',
            'expected_cash_usd' => 'decimal:2',
            'counted_cash_bs' => 'decimal:2',
            'counted_cash_usd' => 'decimal:2',
            'difference_bs' => 'decimal:2',
            'difference_usd' => 'decimal:2',
            'saved_cash_bs' => 'decimal:2',
            'saved_cash_usd' => 'decimal:2',
            'closing_exchange_rate_bs' => 'decimal:6',
            'total_sales_usd' => 'decimal:4',
            'total_cost_usd' => 'decimal:4',
            'estimated_profit_usd' => 'decimal:4',
        ];
    }

    public function retainedCashBs(): float
    {
        return round((float) ($this->counted_cash_bs ?? 0) - (float) ($this->saved_cash_bs ?? 0), 2);
    }

    public function retainedCashUsd(): float
    {
        return round((float) ($this->counted_cash_usd ?? 0) - (float) ($this->saved_cash_usd ?? 0), 2);
    }

    public function effectiveClosingRate(): float
    {
        $rate = (float) ($this->closing_exchange_rate_bs ?? 0);

        return $rate > 0 ? $rate : CurrencyHelper::activeRate();
    }

    public function savedTotalUsdEquivalent(?float $fallbackRate = null): float
    {
        $rate = (float) ($this->closing_exchange_rate_bs ?? 0);
        if ($rate <= 0) {
            $rate = $fallbackRate ?? CurrencyHelper::activeRate();
        }

        $usd = (float) ($this->saved_cash_usd ?? 0);
        $bsInUsd = $rate > 0 ? ((float) ($this->saved_cash_bs ?? 0) / $rate) : 0.0;

        return round($usd + $bsInUsd, 2);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
