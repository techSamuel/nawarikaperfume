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
        'product_image',
        'offer_price',
        'original_price',
        'delivery_charge',
        'starts_at',
        'expires_at',
        'blank_slots',
        'sort_order',
        'is_active',
        'show_in_shop',
        'shop_category_id',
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
        'show_in_shop' => 'boolean',
        'shop_category_id' => 'integer',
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

    public function shopCategory()
    {
        return $this->belongsTo(Category::class, 'shop_category_id');
    }

    public function scopeForShop($query)
    {
        return $query->where('show_in_shop', true);
    }

    public function hasBlankSlots(): bool
    {
        return count($this->normalized_blank_slots) > 0;
    }

    public function getIsCustomOfferAttribute(): bool
    {
        return $this->hasBlankSlots();
    }

    /**
     * Build a clean shareable /offers/{slug} URL encoding optional custom slot picks and fixed bottle overrides.
     *
     * @param array<int, array{product_id: int, bottle_type?: ?string}> $slotSelections Keyed by slot index
     * @param array<int, string> $fixedBottleOverrides Keyed by fixed product_id ('spray'|'roll_on')
     */
    public function buildShareUrl(array $slotSelections = [], array $fixedBottleOverrides = []): string
    {
        $base = route('offers.show', $this->slug);
        $query = [];

        $slots = $this->normalized_blank_slots;
        if (!empty($slots) && !empty($slotSelections)) {
            $tokens = [];
            $hasAny = false;
            foreach ($slots as $slot) {
                $idx = (int) $slot['index'];
                $sel = $slotSelections[$idx] ?? null;
                $pid = is_array($sel) ? (int) ($sel['product_id'] ?? 0) : 0;
                if ($pid > 0) {
                    $hasAny = true;
                    $bCode = (($sel['bottle_type'] ?? null) === 'roll_on') ? 'r' : 's';
                    $tokens[] = $pid . ':' . $bCode;
                } else {
                    $tokens[] = '';
                }
            }
            if ($hasAny) {
                $query['s'] = implode(',', $tokens);
            }
        }

        if (!empty($fixedBottleOverrides)) {
            $fbPairs = [];
            foreach ($fixedBottleOverrides as $pid => $bType) {
                $pidInt = (int) $pid;
                if ($pidInt <= 0) {
                    continue;
                }
                $bCode = ($bType === 'roll_on' || $bType === 'r') ? 'r' : 's';
                $fbPairs[] = $pidInt . ':' . $bCode;
            }
            if (!empty($fbPairs)) {
                $query['fb'] = implode(',', $fbPairs);
            }
        }

        return empty($query) ? $base : ($base . '?' . http_build_query($query));
    }

    /**
     * Evaluate whether this shop-enabled offer matches active /shop filter criteria.
     *
     * @param array<string, mixed> $filters
     */
    public function matchesShopFilters(array $filters): bool
    {
        $products = $this->relationLoaded('products') ? $this->products : $this->products()->with('category')->get();
        $slots = $this->normalized_blank_slots;
        $hasSlots = count($slots) > 0;

        // Category filter
        if (!empty($filters['category_id'])) {
            $wantCatId = (int) $filters['category_id'];
            $catMatch = ((int) ($this->shop_category_id ?? 0) === $wantCatId);
            if (!$catMatch) {
                $catMatch = $products->contains(fn (Product $p) => (int) $p->category_id === $wantCatId);
            }
            if (!$catMatch && $hasSlots) {
                foreach ($slots as $slot) {
                    if (!empty($slot['allowed_category_id']) && (int) $slot['allowed_category_id'] === $wantCatId) {
                        $catMatch = true;
                        break;
                    }
                }
            }
            if (!$catMatch) {
                return false;
            }
        }

        // Search filter
        if (!empty($filters['search'])) {
            $needle = mb_strtolower(trim((string) $filters['search']));
            if ($needle !== '') {
                $hayParts = [
                    (string) $this->title,
                    (string) ($this->badge_text ?? ''),
                    (string) ($this->description ?? ''),
                    (string) ($this->shopCategory?->name ?? ''),
                ];
                foreach ($products as $p) {
                    $hayParts[] = (string) $p->name;
                    $hayParts[] = (string) ($p->scent_notes ?? '');
                    $hayParts[] = (string) ($p->bottle_size ?? '');
                    $hayParts[] = (string) ($p->gender ?? '');
                }
                foreach ($slots as $slot) {
                    $hayParts[] = (string) ($slot['label'] ?? '');
                    $hayParts[] = (string) ($slot['allowed_bottle_size'] ?? '');
                }
                $haystack = mb_strtolower(implode(' ', $hayParts));
                if (!str_contains($haystack, $needle)) {
                    return false;
                }
            }
        }

        // Gender filter
        if (!empty($filters['gender'])) {
            $wantGender = strtolower(trim((string) $filters['gender']));
            if (in_array($wantGender, ['male', 'female', 'unisex'], true)) {
                $titleLower = mb_strtolower((string) $this->title);
                $genderMatch = false;
                if ($hasSlots) {
                    // Custom offers allow picking perfumes across genders unless explicitly Men/Women only in title
                    $isMenOnlyTitle = preg_match('/\b(men|male|men\'s|mens)\b/i', $titleLower) && !preg_match('/\b(women|female|unisex)\b/i', $titleLower);
                    $isWomenOnlyTitle = preg_match('/\b(women|female|women\'s|womens)\b/i', $titleLower) && !preg_match('/\b(men|male|unisex)\b/i', $titleLower);
                    if ($isMenOnlyTitle) {
                        $genderMatch = ($wantGender === 'male');
                    } elseif ($isWomenOnlyTitle) {
                        $genderMatch = ($wantGender === 'female');
                    } else {
                        $genderMatch = true;
                    }
                }
                if (!$genderMatch && $products->isNotEmpty()) {
                    $genderMatch = $products->contains(fn (Product $p) => strtolower((string) $p->gender) === $wantGender);
                }
                if (!$genderMatch) {
                    if ($wantGender === 'male' && preg_match('/\b(men|male|men\'s)\b/i', $titleLower)) {
                        $genderMatch = true;
                    } elseif ($wantGender === 'female' && preg_match('/\b(women|female|women\'s)\b/i', $titleLower)) {
                        $genderMatch = true;
                    } elseif ($wantGender === 'unisex' && str_contains($titleLower, 'unisex')) {
                        $genderMatch = true;
                    }
                }
                if (!$genderMatch) {
                    return false;
                }
            }
        }

        // Bottle size filter
        if (!empty($filters['size'])) {
            $wantSize = strtolower(trim((string) $filters['size']));
            $sizeMatch = false;
            if ($wantSize === 'combo') {
                $totalPieces = $products->sum(fn (Product $p) => max(1, (int) ($p->pivot->quantity ?? 1))) + count($slots);
                $sizeMatch = $totalPieces > 1 || stripos((string) $this->title, 'combo') !== false;
            }
            if (!$sizeMatch) {
                foreach ($products as $p) {
                    $pMl = $p->resolvedBottleMl();
                    if (strtolower((string) ($p->bottle_size ?? '')) === $wantSize || ($pMl !== null && ($pMl . 'ml') === $wantSize)) {
                        $sizeMatch = true;
                        break;
                    }
                }
            }
            if (!$sizeMatch && $hasSlots) {
                foreach ($slots as $slot) {
                    if (!empty($slot['allowed_bottle_size']) && strtolower((string) $slot['allowed_bottle_size']) === $wantSize) {
                        $sizeMatch = true;
                        break;
                    }
                }
            }
            if (!$sizeMatch && preg_match('/(?<!\d)' . preg_quote($wantSize, '/') . '\b/i', (string) $this->title)) {
                $sizeMatch = true;
            }
            if (!$sizeMatch) {
                return false;
            }
        }

        // Fragrance family / note / occasion filters (match fixed products if selected)
        foreach ([
            'families' => 'fragrance_family',
            'notes' => 'scent_notes',
            'occasions' => 'occasion',
        ] as $filterKey => $col) {
            if (!empty($filters[$filterKey]) && is_array($filters[$filterKey])) {
                $matchedAttr = false;
                foreach ($filters[$filterKey] as $term) {
                    $t = mb_strtolower(trim((string) $term));
                    if ($t === '') {
                        continue;
                    }
                    if ($products->contains(fn (Product $p) => str_contains(mb_strtolower((string) ($p->{$col} ?? '')), $t))) {
                        $matchedAttr = true;
                        break;
                    }
                    if ($filterKey === 'notes' && str_contains(mb_strtolower((string) ($this->description ?? '')), $t)) {
                        $matchedAttr = true;
                        break;
                    }
                }
                if (!$matchedAttr) {
                    return false;
                }
            }
        }

        // Price range filter
        $price = (float) $this->offer_price;
        if (isset($filters['min_price']) && $filters['min_price'] !== null && $price < (float) $filters['min_price']) {
            return false;
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== null && $price > (float) $filters['max_price']) {
            return false;
        }

        return true;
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

    public function getProductImageUrlAttribute(): ?string
    {
        return !empty($this->product_image)
            ? asset('uploads/' . $this->product_image)
            : null;
    }

    /**
     * 1:1 square product/catalog image URL (preferred for Shop cards, Live Search, Cart,
     * Product Organizer, Facebook Catalog XML & Google Merchant Center XML).
     */
    public function getCatalogImageUrlAttribute(): ?string
    {
        if (!empty($this->product_image)) {
            return asset('uploads/' . $this->product_image);
        }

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

    public function getPrimaryImageUrlAttribute(): ?string
    {
        if (!empty($this->image)) {
            return asset('uploads/' . $this->image);
        }

        if (!empty($this->product_image)) {
            return asset('uploads/' . $this->product_image);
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
