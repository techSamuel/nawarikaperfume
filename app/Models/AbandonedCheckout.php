<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbandonedCheckout extends Model
{
    protected $fillable = [
        'session_id',
        'ip_address',
        'name',
        'phone',
        'address',
        'cart_items',
        'cart_total',
        'item_count',
        'traffic_source',
        'last_product_url',
        'status',
        'recovered_order_id',
        'last_activity_at',
    ];

    protected $casts = [
        'cart_items' => 'array',
        'cart_total' => 'decimal:2',
        'item_count' => 'integer',
        'last_activity_at' => 'datetime',
    ];

    public function recoveredOrder()
    {
        return $this->belongsTo(Order::class, 'recovered_order_id');
    }

    public function getItemsSummaryAttribute(): string
    {
        $items = is_array($this->cart_items) ? $this->cart_items : [];
        $parts = [];
        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? 'Product'));
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $parts[] = $qty > 1 ? "{$name} ×{$qty}" : $name;
        }
        return implode(', ', $parts);
    }

    public function getWhatsappRecoveryUrlAttribute(): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $this->phone);
        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            $digits = '88' . $digits;
        }
        if (strlen($digits) < 10) {
            return null;
        }
        $custName = trim((string) ($this->name ?: 'Sir/Madam'));
        $items = $this->items_summary ?: 'your selected perfume';
        $total = number_format((float) $this->cart_total, 0);
        $siteName = Setting::get('site_name', 'Nawarika');
        $msg = "Assalamu Alaikum {$custName}! You left {$items} (৳{$total}) in your cart at {$siteName}. Would you like us to confirm your Cash on Delivery order? No advance payment needed!";
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
    }
}
