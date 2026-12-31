<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'product_name', 'bottle_type', 'share_url', 'price', 'quantity'];

    protected $casts = [
        'price' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getTotalAttribute()
    {
        return $this->price * $this->quantity;
    }

    public function getResolvedBottleTypeAttribute(): ?string
    {
        $raw = strtolower(trim((string) ($this->bottle_type ?? '')));
        if (in_array($raw, ['spray', 'roll_on'], true)) {
            return $raw;
        }
        $name = (string) ($this->product_name ?? '');
        if (stripos($name, '[roll-on]') !== false) {
            return 'roll_on';
        }
        if (stripos($name, '[spray]') !== false) {
            return 'spray';
        }
        return null;
    }

    public function getBottleTypeLabelAttribute(): ?string
    {
        return match ($this->resolved_bottle_type) {
            'roll_on' => 'Roll-on',
            'spray' => 'Spray',
            default => null,
        };
    }

    public function getResolvedShareUrlAttribute(): ?string
    {
        $url = trim((string) ($this->share_url ?? ''));
        if ($url !== '') {
            return $url;
        }
        if ($this->product && !empty($this->product->slug)) {
            return route('product.show', $this->product->slug);
        }
        return null;
    }
}
