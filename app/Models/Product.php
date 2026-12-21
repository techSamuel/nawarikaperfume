<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = [
        'category_id', 'gender', 'bottle_size', 'fb_product_id', 'name', 'name_bn', 'slug',
        'description', 'description_bn', 'scent_notes', 'fragrance_family', 'occasion',
        'price', 'sale_price', 'delivery_charge', 'image', 'gallery', 'videos', 'stock',
        'is_active', 'is_featured', 'sort_order', 'featured_order',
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
        $locale = app()->getLocale();
        if ($locale === 'bn' && !empty($this->name_bn)) {
            return $this->name_bn;
        }
        return $this->name;
    }

    public function getTranslatedDescriptionAttribute()
    {
        $locale = app()->getLocale();
        if ($locale === 'bn' && !empty($this->description_bn)) {
            return $this->description_bn;
        }
        return $this->description;
    }

    public function isInStock()
    {
        return $this->stock > 0;
    }
}
