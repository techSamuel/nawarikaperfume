<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComboPerfumeSticker extends Model
{
    protected $fillable = [
        'combo_perfume_id',
        'combo_bottle_variation_id',
        'sticker_image',
        'generated_image',
    ];

    public function perfume()
    {
        return $this->belongsTo(ComboPerfume::class, 'combo_perfume_id');
    }

    public function variation()
    {
        return $this->belongsTo(ComboBottleVariation::class, 'combo_bottle_variation_id');
    }
}
