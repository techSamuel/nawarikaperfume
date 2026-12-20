<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'order_number', 'name', 'email', 'phone',
        'address', 'city', 'state', 'zip', 'subtotal', 'shipping',
        'total', 'status', 'payment_method', 'notes',
        'ip_address', 'user_agent', 'device_type', 'browser',
        'platform', 'timezone', 'country', 'fbp', 'fbc', 'external_id', 'capi_purchase_sent_at',
        'courier_provider', 'courier_consignment_id', 'courier_tracking_code',
        'courier_status', 'courier_booked_at', 'courier_status_updated_at',
        'courier_response', 'fraud_risk_score', 'fraud_risk_level',
        'fraud_check_data', 'fraud_checked_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'shipping' => 'decimal:2',
        'total' => 'decimal:2',
        'capi_purchase_sent_at' => 'datetime',
        'courier_booked_at' => 'datetime',
        'courier_status_updated_at' => 'datetime',
        'courier_response' => 'array',
        'fraud_risk_score' => 'decimal:2',
        'fraud_check_data' => 'array',
        'fraud_checked_at' => 'datetime',
    ];

    public function getFraudRiskBadgeAttribute(): string
    {
        return match (strtolower((string) $this->fraud_risk_level)) {
            'low' => 'badge-success',
            'medium' => 'badge-warning',
            'high' => 'badge-danger',
            'new' => 'badge-info',
            default => 'badge-secondary',
        };
    }

    public function getCourierTrackingUrlAttribute(): ?string
    {
        if ($this->courier_provider === 'steadfast' && !empty($this->courier_tracking_code)) {
            return 'https://steadfast.com.bd/t/' . urlencode($this->courier_tracking_code);
        }
        if ($this->courier_provider === 'pathao' && !empty($this->courier_consignment_id)) {
            return 'https://merchant.pathao.com/tracking?consignment_id=' . urlencode($this->courier_consignment_id);
        }
        return null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public static function generateOrderNumber()
    {
        $prefix = 'ORD-';
        $number = $prefix . strtoupper(uniqid());
        while (static::where('order_number', $number)->exists()) {
            $number = $prefix . strtoupper(uniqid());
        }
        return $number;
    }

    public function getStatusBadgeAttribute()
    {
        return match($this->status) {
            'pending' => 'badge-warning',
            'processing' => 'badge-info',
            'confirm' => 'badge-info',
            'shipped' => 'badge-primary',
            'delivered' => 'badge-success',
            'cancelled' => 'badge-danger',
            default => 'badge-secondary',
        };
    }
}
