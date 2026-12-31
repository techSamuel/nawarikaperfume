<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Offer extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'badge_text',
        'description',
        'image',
        'offer_price',
        'original_price',
        'delivery_charge',
        'starts_at',
        'expires_at',
        'blank_slots',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'offer_price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'delivery_charge' => 'decimal:2',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'blank_slots' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Offer $offer) {
            if (empty($offer->slug)) {
                $base = Str::slug($offer->title) ?: 'offer';
                $slug = $base;
                $i = 2;
                while (static::where('slug', $slug)->exists()) {
                    $slug = $base . '-' . $i;
                    $i++;
                }
                $offer->slug = $slug;
            }
        });
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'offer_products')
            ->withPivot(['quantity', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderByPivot('id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeLive($query)
    {
        $now = now();

        return $query->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            });
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderByDesc('id');
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function getIsScheduledAttribute(): bool
    {
        return $this->starts_at !== null && $this->starts_at->isFuture();
    }

    public function getIsLiveAttribute(): bool
    {
        return $this->is_active && !$this->is_expired && !$this->is_scheduled;
    }

    public function getStatusLabelAttribute(): string
    {
        if (!$this->is_active) {
            return 'Inactive';
        }
        if ($this->is_expired) {
            return 'Expired';
        }
        if ($this->is_scheduled) {
            return 'Scheduled';
        }

        return 'Live';
    }

    /**
     * Normalized custom blank slots array with deterministic keys.
     *
     * @return array<int, array{index: int, label: string, allowed_category_id: ?int, allowed_bottle_size: ?string, max_price: ?float}>
     */
    public function getNormalizedBlankSlotsAttribute(): array
    {
        $raw = is_array($this->blank_slots) ? $this->blank_slots : [];
        $slots = [];
        $idx = 0;

        foreach ($raw as $slot) {
            if (!is_array($slot)) {
                continue;
            }
            $label = trim((string) ($slot['label'] ?? ''));
            if ($label === '') {
                $label = 'Choose Product #' . ($idx + 1);
            }
            $catId = !empty($slot['allowed_category_id']) ? (int) $slot['allowed_category_id'] : null;
            $size = trim((string) ($slot['allowed_bottle_size'] ?? ''));
            $size = $size !== '' ? strtolower($size) : null;
            $maxPrice = (isset($slot['max_price']) && $slot['max_price'] !== '' && $slot['max_price'] !== null)
                ? max(0.0, round((float) $slot['max_price'], 2))
                : null;

            $slots[] = [
                'index' => $idx,
                'label' => $label,
                'allowed_category_id' => $catId,
                'allowed_bottle_size' => $size,
                'max_price' => $maxPrice,
            ];
            $idx++;
        }

        return $slots;
    }

    /**
     * Effective regular price (explicit original_price if higher than offer_price, else sum of fixed products).
     */
    public function getEffectiveOriginalPriceAttribute(): ?float
    {
        $offerPrice = (float) $this->offer_price;
        if ($this->original_price !== null && (float) $this->original_price > $offerPrice) {
            return round((float) $this->original_price, 2);
        }

        $products = $this->relationLoaded('products') ? $this->products : $this->products()->get();
        if ($products->isNotEmpty()) {
            $sum = (float) $products->sum(fn (Product $p) => (float) $p->display_price * max(1, (int) ($p->pivot->quantity ?? 1)));
            if ($sum > $offerPrice) {
                return round($sum, 2);
            }
        }

        return null;
    }

    public function getDiscountPercentAttribute(): int
    {
        $orig = $this->effective_original_price;
        $price = (float) $this->offer_price;
        if ($orig !== null && $orig > 0 && $orig > $price) {
            return (int) round((($orig - $price) / $orig) * 100);
        }

        return 0;
    }

    public function getPrimaryImageUrlAttribute(): ?string
    {
        if (!empty($this->image)) {
            return asset('uploads/' . $this->image);
        }

        $products = $this->relationLoaded('products') ? $this->products : $this->products()->get();
        $firstWithImg = $products->first(fn (Product $p) => !empty($p->image));
        if ($firstWithImg) {
            return asset('uploads/' . $firstWithImg->image);
        }

        return null;
    }

    /**
     * Verify whether a given catalog Product is eligible to fill a specific blank slot.
     */
    public function productMatchesSlot(Product $product, array $slot): bool
    {
        if (!$product->is_active || !$product->isInStock()) {
            return false;
        }

        if (!empty($slot['allowed_category_id']) && (int) $product->category_id !== (int) $slot['allowed_category_id']) {
            return false;
        }

        if (!empty($slot['allowed_bottle_size'])) {
            $want = strtolower(trim((string) $slot['allowed_bottle_size']));
            $prodSize = strtolower(trim((string) ($product->bottle_size ?? '')));
            $resolvedMl = $product->resolvedBottleMl();
            $mlString = $resolvedMl !== null ? ($resolvedMl . 'ml') : '';

            if ($want === 'combo') {
                $isCombo = $prodSize === 'combo' || stripos((string) $product->name, 'combo') !== false;
                if (!$isCombo) {
                    return false;
                }
            } elseif ($prodSize !== $want && $mlString !== $want) {
                return false;
            }
        }

        if (isset($slot['max_price']) && $slot['max_price'] !== null && (float) $product->display_price > (float) $slot['max_price']) {
            return false;
        }

        return true;
    }
}
