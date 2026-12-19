<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComboBottleVariation extends Model
{
    protected $fillable = [
        'name',
        'image',
        'label_x',
        'label_y',
        'label_w',
        'label_h',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'label_x' => 'float',
        'label_y' => 'float',
        'label_w' => 'float',
        'label_h' => 'float',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function stickers()
    {
        return $this->hasMany(ComboPerfumeSticker::class, 'combo_bottle_variation_id');
    }

    public function getLabelBox(): ?array
    {
        if (
            $this->label_x !== null &&
            $this->label_y !== null &&
            $this->label_w !== null &&
            $this->label_h !== null &&
            $this->label_w > 0 &&
            $this->label_h > 0
        ) {
            return [
                'x' => (float) $this->label_x,
                'y' => (float) $this->label_y,
                'w' => (float) $this->label_w,
                'h' => (float) $this->label_h,
            ];
        }

        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    public function getImageUrl(?string $defaultImagePath = null): string
    {
        if (!empty($this->image)) {
            return asset('uploads/' . $this->image);
        }

        if (!empty($defaultImagePath)) {
            return asset('uploads/' . $defaultImagePath);
        }

        return ComboPerfume::fallbackPlaceholderDataUri();
    }
}
