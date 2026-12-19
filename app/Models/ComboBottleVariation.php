<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComboBottleVariation extends Model
{
    protected $fillable = [
        'name',
        'image',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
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
