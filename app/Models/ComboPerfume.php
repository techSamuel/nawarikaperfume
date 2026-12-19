<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComboPerfume extends Model
{
    protected $fillable = [
        'name',
        'gender',
        'notes',
        'image',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function stickers()
    {
        return $this->hasMany(ComboPerfumeSticker::class, 'combo_perfume_id');
    }

    public function getGenderLabelAttribute(): string
    {
        return match ($this->gender) {
            'male' => 'Male',
            'female' => 'Female',
            default => 'Unisex',
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    /**
     * Resolve display image URL: custom image, configurable default image, or built-in SVG fallback.
     */
    public function getImageUrl(?string $defaultImagePath = null): string
    {
        if (!empty($this->image)) {
            return asset('uploads/' . $this->image);
        }

        if (!empty($defaultImagePath)) {
            return asset('uploads/' . $defaultImagePath);
        }

        return self::fallbackPlaceholderDataUri();
    }

    public static function fallbackPlaceholderDataUri(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 240">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0%" stop-color="#0f2922"/><stop offset="100%" stop-color="#0a141d"/>'
            . '</linearGradient></defs>'
            . '<rect width="240" height="240" fill="url(#g)"/>'
            . '<rect x="96" y="42" width="48" height="26" rx="4" fill="#10b981" opacity="0.85"/>'
            . '<rect x="108" y="68" width="24" height="14" fill="#34d399" opacity="0.7"/>'
            . '<rect x="74" y="82" width="92" height="114" rx="16" fill="rgba(16,185,129,0.16)" stroke="#10b981" stroke-width="4"/>'
            . '<text x="120" y="146" font-family="Arial, sans-serif" font-size="16" font-weight="bold" fill="#a7f3d0" text-anchor="middle">PERFUME</text>'
            . '</svg>';

        return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
    }
}
