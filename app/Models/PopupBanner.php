<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PopupBanner extends Model
{
    public const AI_IMAGE_STOREFRONT_OFFERS = 'images/offers-popup-ai.webp';
    public const AI_IMAGE_OFFERS_PAGE = 'images/offers-page-popup-ai.webp';

    public const PAGE_SCOPES = [
        'all_except_offers' => 'All Storefront Pages (Except /offers)',
        'all' => 'Every Storefront Page (Including /offers)',
        'offers_only' => 'Offers Page Only (/offers)',
        'home_only' => 'Homepage Only (/)',
        'home_and_shop' => 'Home, Shop & Product Pages',
    ];

    public const FREQUENCIES = [
        'once_session' => 'Once per Session',
        'once_day' => 'Once per 24 Hours',
        'always' => 'Every Page Load',
    ];

    protected $fillable = [
        'name',
        'is_active',
        'sort_order',
        'image',
        'use_ai_image',
        'ai_image_path',
        'coupon_id',
        'badge',
        'title',
        'text',
        'show_button',
        'button_text',
        'button_url',
        'show_secondary_button',
        'secondary_button_text',
        'secondary_button_url',
        'delay_seconds',
        'frequency',
        'pages',
        'close_only_cross',
        'version',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'use_ai_image' => 'boolean',
        'coupon_id' => 'integer',
        'show_button' => 'boolean',
        'show_secondary_button' => 'boolean',
        'delay_seconds' => 'integer',
        'close_only_cross' => 'boolean',
    ];

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    public function matchesRequest(Request $request): bool
    {
        if ($request->routeIs(
            'cart.*',
            'checkout.*',
            'order.confirmation',
            'login',
            'register',
            'password.*',
            'admin.*'
        )) {
            return false;
        }

        return match ((string) ($this->pages ?: 'all_except_offers')) {
            'offers_only' => $request->routeIs('offers.*'),
            'home_only' => $request->routeIs('home'),
            'home_and_shop' => $request->routeIs('home', 'shop', 'product.show', 'custom-combo.*'),
            'all' => true,
            default => !$request->routeIs('offers.*'), // all_except_offers
        };
    }

    public function resolveActiveCoupon(): ?Coupon
    {
        $coupon = $this->relationLoaded('coupon') ? $this->coupon : $this->coupon()->first();
        if (!$coupon || !$coupon->is_active) {
            return null;
        }
        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            return null;
        }
        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) {
            return null;
        }

        return $coupon;
    }

    public function resolvedAiImagePath(): ?string
    {
        $candidate = trim((string) ($this->ai_image_path ?? ''));
        if ($candidate === '') {
            $candidate = $this->pages === 'offers_only'
                ? self::AI_IMAGE_OFFERS_PAGE
                : self::AI_IMAGE_STOREFRONT_OFFERS;
        }
        if (file_exists(public_path($candidate))) {
            return $candidate;
        }
        if (file_exists(public_path(self::AI_IMAGE_STOREFRONT_OFFERS))) {
            return self::AI_IMAGE_STOREFRONT_OFFERS;
        }

        return null;
    }

    public function resolvedImageUrl(): string
    {
        $custom = trim((string) ($this->image ?? ''));
        if ($custom !== '') {
            return asset('uploads/' . $custom);
        }
        if ($this->use_ai_image) {
            $aiRel = $this->resolvedAiImagePath();
            if ($aiRel) {
                return asset($aiRel);
            }
        }

        return '';
    }

    public function hasCustomUploadedImage(): bool
    {
        return trim((string) ($this->image ?? '')) !== '';
    }

    public function getPageScopeLabelAttribute(): string
    {
        return self::PAGE_SCOPES[$this->pages] ?? ucfirst((string) $this->pages);
    }
}
