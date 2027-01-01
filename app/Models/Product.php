<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = [
        'category_id',
        'gender',
        'bottle_size',
        'bottle_type_option',
        'default_bottle_type',
        'perfume_name',
        'fb_product_id',
        'name',
        'name_bn',
        'slug',
        'description',
        'description_bn',
        'scent_notes',
        'fragrance_family',
        'occasion',
        'price',
        'sale_price',
        'delivery_charge',
        'image',
        'gallery',
        'videos',
        'stock',
        'is_active',
        'is_featured',
        'sort_order',
        'featured_order',
        'embedding_vector',
        'embedding_hash',
        'embedding_updated_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'delivery_charge' => 'decimal:2',
        'gallery' => 'array',
        'videos' => 'array',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
        'featured_order' => 'integer',
        'embedding_updated_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($product) {
            if (empty($product->slug)) {
                $product->slug = Str::slug($product->name);
                $count = static::where('slug', 'like', $product->slug . '%')->count();
                if ($count > 0) {
                    $product->slug .= '-' . ($count + 1);
                }
            }
        });
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews()
    {
        return $this->hasMany(ProductReview::class);
    }

    /**
     * Single perfume products included inside this combo/bundle product.
     */
    public function comboItems()
    {
        return $this->belongsToMany(
            Product::class,
            'product_combo_items',
            'product_id',
            'item_product_id'
        )
            ->withPivot(['quantity', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderByPivot('id');
    }

    /**
     * Extract bottle size label (e.g. "5ml", "6ml", "15ml", "30ml") from category or product name.
     */
    public function getMlLabelAttribute(): ?string
    {
        if (!empty($this->bottle_size)) {
            return strtolower($this->bottle_size) === 'combo' ? 'Combo' : $this->bottle_size;
        }
        $catName = $this->relationLoaded('category') && $this->category ? trim($this->category->name) : '';
        if ($catName !== '' && preg_match('/\b(\d+)\s*ml\b/i', $catName, $m)) {
            return $m[1] . 'ml';
        }
        if (preg_match('/\b(\d+)\s*ml\b/i', (string) $this->name, $m)) {
            return $m[1] . 'ml';
        }
        return null;
    }

    /**
     * Resolve the individual bottle size in ml (e.g. 5, 6, 15, 30) for both single and combo products.
     */
    public function resolvedBottleMl(): ?int
    {
        $bnToEn = static function (string $text): string {
            return str_replace(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $text);
        };

        // 1. Explicit bottle_size column (e.g. "6ml", "15ml", "5ml", "30ml")
        $rawSize = strtolower(trim($bnToEn((string) ($this->bottle_size ?? ''))));
        if ($rawSize !== '' && $rawSize !== 'combo') {
            if (preg_match('/(?<!\d)(\d+)\s*ml\b/i', $rawSize, $m)) {
                return (int) $m[1];
            }
        }

        // 2. Category name (e.g. "6ml", "15ml", "30ml", "5ml")
        $catName = '';
        if ($this->relationLoaded('category') && $this->category) {
            $catName = trim($bnToEn((string) $this->category->name));
        } elseif (!empty($this->category_id) && $rawSize === '') {
            $catName = trim($bnToEn((string) ($this->category?->name ?? '')));
        }
        if ($catName !== '' && preg_match('/(?<!\d)(\d+)\s*ml\b/i', $catName, $m)) {
            return (int) $m[1];
        }

        // 3. Product name (supports both "8 Pcs 6ml", "4 Pcs 15ml", "15ml", and Bangla "৬ মি.লি." / "১৫ মিলি")
        $nameNorm = $bnToEn((string) ($this->name ?? ''));
        if ($nameNorm !== '') {
            // Per-bottle combo phrasing first (e.g. "8 Pcs 6ml", "4 x 15ml", "4 পিস 15 মি.লি.")
            if (preg_match('/(?<!\d)\d+\s*(?:pcs?|pieces?|bottles?|x|×|পিস|টি)\s*(?:×|x)?\s*(\d+)\s*(?:ml|মিলি|মি\.?\s*লি\.?)/iu', $nameNorm, $m)) {
                return (int) $m[1];
            }
            if (preg_match('/(?<!\d)(\d+)\s*(?:ml\b|মিলি|মি\.?\s*লি\.?)/iu', $nameNorm, $m)) {
                return (int) $m[1];
            }
        }

        // 4. Linked comboItems (for combo packages whose individual bottles are linked)
        $isComboLike = $rawSize === 'combo' || stripos($nameNorm, 'combo') !== false;
        if ($this->relationLoaded('comboItems') || $isComboLike) {
            $comboItems = $this->relationLoaded('comboItems')
                ? $this->comboItems
                : $this->comboItems()->get(['products.id', 'products.bottle_size', 'products.name']);

            if ($comboItems->isNotEmpty()) {
                $itemMls = [];
                foreach ($comboItems as $ci) {
                    $ciSize = strtolower(trim($bnToEn((string) ($ci->bottle_size ?? ''))));
                    if (preg_match('/(?<!\d)(\d+)\s*ml\b/i', $ciSize, $m)) {
                        $itemMls[] = (int) $m[1];
                    } elseif (preg_match('/(?<!\d)(\d+)\s*ml\b/i', $bnToEn((string) ($ci->name ?? '')), $m)) {
                        $itemMls[] = (int) $m[1];
                    }
                }
                $uniqueMls = array_values(array_unique($itemMls));
                if (count($uniqueMls) === 1) {
                    return $uniqueMls[0];
                }
            }
        }

        // 5. Explicit per-bottle size declaration in combo description (never matching total combo volume)
        if ($isComboLike && !empty($this->description)) {
            $descNorm = $bnToEn((string) $this->description);
            if (preg_match('/(?:বোতলের\s*সাইজ|bottle\s*size)\s*[:：\-]?\s*(\d+)\s*(?:ml|মিলি|মি\.?\s*লি\.?)/iu', $descNorm, $m)) {
                return (int) $m[1];
            }
            if (preg_match('/(?<!\d)\d+\s*(?:pcs?|pieces?|পিস|টি)\s*(?:×|x)?\s*(\d+)\s*(?:ml|মিলি|মি\.?\s*লি\.?)/iu', $descNorm, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /**
     * Effective bottle type mode for this product: 'spray', 'roll_on', or 'both'.
     * When not explicitly configured on the product, auto-enables 'both' for 6ml & 15ml (single or combo) and 'spray' otherwise.
     */
    public function resolvedBottleTypeOption(): string
    {
        $explicit = strtolower(trim((string) ($this->bottle_type_option ?? '')));
        if (in_array($explicit, ['spray', 'roll_on', 'both'], true)) {
            return $explicit;
        }

        return in_array($this->resolvedBottleMl(), [6, 15], true) ? 'both' : 'spray';
    }

    /**
     * Effective default bottle type ('spray' or 'roll_on') for this product.
     */
    public function resolvedDefaultBottleType(): string
    {
        $option = $this->resolvedBottleTypeOption();
        if ($option === 'roll_on') {
            return 'roll_on';
        }
        if ($option === 'spray') {
            return 'spray';
        }

        $default = strtolower(trim((string) ($this->default_bottle_type ?? '')));
        return $default === 'roll_on' ? 'roll_on' : 'spray';
    }

    /**
     * Whether the customer can interactively choose between Spray and Roll-on on this product.
     */
    public function supportsRollOn(): bool
    {
        return $this->resolvedBottleTypeOption() === 'both';
    }

    public function getGenderLabelAttribute(): ?string
    {
        return match (strtolower((string) $this->gender)) {
            'male' => 'Male',
            'female' => 'Female',
            'unisex' => 'Unisex',
            default => null,
        };
    }

    public function getScentNotesListAttribute(): array
    {
        if (empty($this->scent_notes)) {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->scent_notes))));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeInStock($query)
    {
        return $query->where('stock', '>', 0);
    }

    public function getDisplayPriceAttribute()
    {
        return $this->sale_price ?? $this->price;
    }

    public function getDiscountPercentAttribute()
    {
        if ($this->sale_price && $this->price > 0) {
            return round((($this->price - $this->sale_price) / $this->price) * 100);
        }
        return 0;
    }

    public function isOnSale()
    {
        return $this->sale_price && $this->sale_price < $this->price;
    }

    public function getTranslatedNameAttribute()
    {
        // Product names are always displayed as-is regardless of storefront UI locale
        return $this->name;
    }

    public function getTranslatedDescriptionAttribute()
    {
        // Product descriptions are always displayed as-is regardless of storefront UI locale
        return $this->description;
    }

    /**
     * Clean, emoji-free plain-text summary for meta description / schema / social previews.
     */
    public function seoDescription(int $limit = 160): string
    {
        $source = trim(strip_tags((string) $this->translated_description));
        if ($source === '') {
            return '';
        }

        $summary = '';
        foreach (preg_split('/\R{2,}/u', $source) as $paragraph) {
            $paragraph = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{2139}]/u', '', $paragraph);
            $paragraph = trim(preg_replace('/\s+/u', ' ', (string) $paragraph));
            if ($paragraph === '' || preg_match('/^[•\-\*]/u', $paragraph)) {
                continue;
            }
            // Skip heading-only lines such as "এক নজরে:"
            if (mb_strlen($paragraph) < 25 && str_ends_with($paragraph, ':')) {
                continue;
            }
            $summary = trim($summary . ' ' . $paragraph);
            if (mb_strlen($summary) >= 90) {
                break;
            }
        }

        if ($summary === '') {
            $summary = trim(preg_replace('/\s+/u', ' ', $source));
        }

        return Str::limit($summary, $limit);
    }

    public function getSeoDescriptionAttribute(): string
    {
        return $this->seoDescription(160);
    }

    public function isInStock()
    {
        return $this->stock > 0;
    }
}
