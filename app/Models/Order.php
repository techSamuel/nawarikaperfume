<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'order_number', 'name', 'email', 'phone',
        'address', 'city', 'state', 'zip', 'subtotal', 'coupon_code', 'discount', 'shipping',
        'total', 'status', 'payment_method', 'order_source', 'notes',
        'ip_address', 'user_agent', 'device_type', 'browser',
        'platform', 'timezone', 'country', 'fbp', 'fbc', 'external_id',
        'capi_purchase_sent_at', 'capi_action_source',
        'courier_provider', 'courier_consignment_id', 'courier_tracking_code',
        'courier_status', 'courier_booked_at', 'courier_status_updated_at',
        'courier_response', 'fraud_risk_score', 'fraud_risk_level',
        'fraud_check_data', 'fraud_checked_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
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

    /**
     * Merchant dashboard URL for viewing/managing the parcel inside the courier portal (used in Admin Panel).
     */
    public function getCourierMerchantUrlAttribute(): ?string
    {
        if ($this->courier_provider === 'steadfast' && !empty($this->courier_consignment_id)) {
            return 'https://steadfast.com.bd/user/consignment/' . rawurlencode(trim((string) $this->courier_consignment_id));
        }
        if ($this->courier_provider === 'pathao' && !empty($this->courier_consignment_id)) {
            return 'https://merchant.pathao.com/tracking?consignment_id=' . rawurlencode(trim((string) $this->courier_consignment_id));
        }
        if ($this->courier_provider === 'redx' && !empty($this->courier_tracking_code)) {
            return 'https://redx.com.bd/track-global-parcel/?trackingId=' . rawurlencode(trim((string) $this->courier_tracking_code));
        }
        return null;
    }

    /**
     * Verified public customer tracking URL.
     * Note: Steadfast v2 (/tl/{token}) only accepts 20-64 char public tracking tokens or full tracking_link URLs;
     * short Packzy API tracking codes (e.g. 15BA4A649) return 404 on /t/ and /tl/, so return null for those
     * instead of emitting a broken link.
     */
    public function getCourierTrackingUrlAttribute(): ?string
    {
        if ($this->courier_provider === 'steadfast') {
            $resp = is_array($this->courier_response) ? $this->courier_response : [];
            $explicitLink = $resp['tracking_link']
                ?? $resp['tracking_url']
                ?? ($resp['consignment']['tracking_link'] ?? null)
                ?? ($resp['consignment']['tracking_url'] ?? null);
            if (is_string($explicitLink) && preg_match('/^https?:\/\//i', trim($explicitLink))) {
                return trim($explicitLink);
            }

            $code = trim((string) $this->courier_tracking_code);
            if ($code !== '') {
                if (preg_match('/^https?:\/\//i', $code)) {
                    return $code;
                }
                if (preg_match('/^[A-Za-z0-9\-_]{20,64}$/', $code)) {
                    return 'https://steadfast.com.bd/tl/' . rawurlencode($code);
                }
            }
            return null;
        }
        if ($this->courier_provider === 'pathao' && !empty($this->courier_consignment_id)) {
            return 'https://merchant.pathao.com/tracking?consignment_id=' . rawurlencode(trim((string) $this->courier_consignment_id));
        }
        if ($this->courier_provider === 'redx' && !empty($this->courier_tracking_code)) {
            return 'https://redx.com.bd/track-global-parcel/?trackingId=' . rawurlencode(trim((string) $this->courier_tracking_code));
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

    public function getOrderSourceLabelAttribute(): string
    {
        return $this->order_source_meta['label'];
    }

    public function getOrderSourceMetaAttribute(): array
    {
        return match (strtolower((string) ($this->order_source ?: 'website'))) {
            'whatsapp' => [
                'key' => 'whatsapp',
                'label' => 'WhatsApp',
                'icon' => '💬',
                'bg' => 'rgba(37, 211, 102, 0.16)',
                'color' => '#4ade80',
                'border' => 'rgba(37, 211, 102, 0.42)',
                'default_capi_action_source' => 'chat',
            ],
            'messenger' => [
                'key' => 'messenger',
                'label' => 'Messenger',
                'icon' => '💙',
                'bg' => 'rgba(0, 132, 255, 0.16)',
                'color' => '#60a5fa',
                'border' => 'rgba(0, 132, 255, 0.42)',
                'default_capi_action_source' => 'chat',
            ],
            'phone' => [
                'key' => 'phone',
                'label' => 'Phone',
                'icon' => '📞',
                'bg' => 'rgba(245, 158, 11, 0.16)',
                'color' => '#fbbf24',
                'border' => 'rgba(245, 158, 11, 0.42)',
                'default_capi_action_source' => 'phone_call',
            ],
            default => [
                'key' => 'website',
                'label' => 'Website',
                'icon' => '🌐',
                'bg' => 'rgba(148, 163, 184, 0.14)',
                'color' => '#cbd5e1',
                'border' => 'rgba(148, 163, 184, 0.32)',
                'default_capi_action_source' => 'website',
            ],
        };
    }

    /**
     * Resolve the Meta CAPI action_source for this order.
     */
    public function resolveCapiActionSource(): string
    {
        $valid = ['website', 'app', 'phone_call', 'chat', 'email', 'physical_store', 'system_generated', 'other'];
        $explicit = strtolower(trim((string) ($this->capi_action_source ?? '')));
        if ($explicit !== '' && in_array($explicit, $valid, true)) {
            return $explicit;
        }
        return $this->order_source_meta['default_capi_action_source'];
    }
}
