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

    /**
     * Resolve individual bottle size in ml for this custom combo pack.
     */
    public function resolvedBottleMl(): ?int
    {
        $bnToEn = static fn (string $s): string => str_replace(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $s
        );

        $sizeStr = $bnToEn((string) ($this->bottle_size ?? ''));
        if ($sizeStr !== '' && preg_match('/(?<!\d)(\d+)\s*(?:ml\b|মিলি|মি\.?\s*লি\.?)/iu', $sizeStr, $m)) {
            return (int) $m[1];
        }

        $nameStr = $bnToEn((string) ($this->name ?? ''));
        if ($nameStr !== '' && preg_match('/(?<!\d)(\d+)\s*(?:ml\b|মিলি|মি\.?\s*লি\.?)/iu', $nameStr, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Roll-on bottle option is available only for 6ml and 15ml combo packs.
     */
    public function supportsRollOn(): bool
    {
        return in_array($this->resolvedBottleMl(), [6, 15], true);
    }
}
