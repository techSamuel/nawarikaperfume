<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'type',
        'value',
        'min_order_amount',
        'max_discount',
        'usage_limit',
        'used_count',
        'expires_at',
        'is_active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'usage_limit' => 'integer',
        'used_count' => 'integer',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function setCodeAttribute(string $value): void
    {
        $this->attributes['code'] = strtoupper(trim($value));
    }

    /**
     * Validate this coupon against an order subtotal and return calculated discount.
     *
     * @return array{valid: bool, error: ?string, discount: float}
     */
    public function validateForSubtotal(float $subtotal): array
    {
        if (!$this->is_active) {
            return ['valid' => false, 'error' => 'This promo code is currently inactive.', 'discount' => 0.0];
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return ['valid' => false, 'error' => 'This promo code has expired.', 'discount' => 0.0];
        }
        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return ['valid' => false, 'error' => 'This promo code has reached its usage limit.', 'discount' => 0.0];
        }
        if ($this->min_order_amount !== null && $subtotal < (float) $this->min_order_amount) {
            $minFmt = number_format((float) $this->min_order_amount, 0);
            return ['valid' => false, 'error' => "Minimum order amount of ৳{$minFmt} required for this code.", 'discount' => 0.0];
        }

        $discount = $this->calculateDiscount($subtotal);
        if ($discount <= 0) {
            return ['valid' => false, 'error' => 'This promo code cannot be applied to an empty cart.', 'discount' => 0.0];
        }

        return ['valid' => true, 'error' => null, 'discount' => $discount];
    }

    public function calculateDiscount(float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        if ($this->type === 'percent') {
            $discount = round($subtotal * ((float) $this->value / 100), 2);
            if ($this->max_discount !== null && (float) $this->max_discount > 0) {
                $discount = min($discount, (float) $this->max_discount);
            }
        } else {
            $discount = (float) $this->value;
        }

        return round(min($subtotal, max(0.0, $discount)), 2);
    }
}
