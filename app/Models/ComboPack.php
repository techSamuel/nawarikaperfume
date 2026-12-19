<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComboPack extends Model
{
    protected $fillable = [
        'name',
        'bottle_size',
        'item_count',
        'price',
        'original_price',
        'delivery_charge',
        'image',
        'badge_text',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'item_count' => 'integer',
        'price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'delivery_charge' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    public function getDiscountPercentAttribute(): int
    {
        if ($this->original_price && (float) $this->original_price > (float) $this->price) {
            return (int) round((((float) $this->original_price - (float) $this->price) / (float) $this->original_price) * 100);
        }

        return 0;
    }
}
