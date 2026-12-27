<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class VisitorLog extends Model
{
    public const FUNNEL_PRIORITY = [
        'browse' => 1,
        'view_product' => 2,
        'add_to_cart' => 3,
        'initiate_checkout' => 4,
        'abandoned_lead' => 5,
        'purchased' => 6,
    ];

    protected $fillable = [
        'ip_address',
        'session_id',
        'user_id',
        'user_type',
        'user_name',
        'user_email',
        'user_agent',
        'device_type',
        'browser',
        'platform',
        'timezone',
        'country',
        'city',
        'url',
        'page_type',
        'product_id',
        'referer',
        'traffic_source',
        'utm_source',
        'utm_campaign',
        'funnel_stage',
        'duration_seconds',
        'max_scroll_depth',
        'visited_at',
    ];

    protected $casts = [
        'visited_at' => 'datetime',
        'duration_seconds' => 'integer',
        'max_scroll_depth' => 'integer',
        'product_id' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Promote the current visitor's latest log to a higher funnel stage without downgrading it.
     */
    public static function promoteFunnelStage(string $stage, ?string $sessionId = null, ?string $ip = null): void
    {
        try {
            if (!Schema::hasTable('visitor_logs') || !Schema::hasColumn('visitor_logs', 'funnel_stage')) {
                return;
            }
            $targetPriority = self::FUNNEL_PRIORITY[$stage] ?? 1;

            $latest = null;
            if (!empty($sessionId)) {
                $latest = self::query()
                    ->where('visited_at', '>=', now()->subHours(2))
                    ->where('session_id', $sessionId)
                    ->latest('visited_at')
                    ->latest('id')
                    ->first();
            }

            if (!$latest && !empty($ip)) {
                $latest = self::query()
                    ->where('visited_at', '>=', now()->subMinutes(30))
                    ->where('ip_address', $ip)
                    ->latest('visited_at')
                    ->latest('id')
                    ->first();
            }

            if (!$latest) {
                return;
            }

            $currentPriority = self::FUNNEL_PRIORITY[$latest->funnel_stage ?? 'browse'] ?? 1;
            if ($targetPriority > $currentPriority) {
                $latest->update(['funnel_stage' => $stage]);
            }
        } catch (\Throwable $e) {
            // Non-blocking analytics helper
        }
    }

    public static function funnelBadgeMeta(?string $stage): array
    {
        return match ($stage) {
            'purchased' => ['label' => 'Purchased', 'icon' => '✅', 'bg' => 'rgba(16,185,129,0.18)', 'color' => '#34d399', 'border' => 'rgba(16,185,129,0.45)'],
            'abandoned_lead' => ['label' => 'Checkout Lead', 'icon' => '📞', 'bg' => 'rgba(245,158,11,0.18)', 'color' => '#fbbf24', 'border' => 'rgba(245,158,11,0.45)'],
            'initiate_checkout' => ['label' => 'Checkout Opened', 'icon' => '💳', 'bg' => 'rgba(249,115,22,0.16)', 'color' => '#fb923c', 'border' => 'rgba(249,115,22,0.4)'],
            'add_to_cart' => ['label' => 'Added to Cart', 'icon' => '🛒', 'bg' => 'rgba(168,85,247,0.16)', 'color' => '#c084fc', 'border' => 'rgba(168,85,247,0.4)'],
            'view_product' => ['label' => 'Viewed Product', 'icon' => '👀', 'bg' => 'rgba(59,130,246,0.15)', 'color' => '#60a5fa', 'border' => 'rgba(59,130,246,0.38)'],
            default => ['label' => 'Browsing', 'icon' => '🌐', 'bg' => 'rgba(148,163,184,0.14)', 'color' => '#94a3b8', 'border' => 'rgba(148,163,184,0.3)'],
        };
    }

    public static function trafficSourceMeta(?string $source): array
    {
        $label = $source ?: 'Direct';
        return match ($label) {
            'Google Ads' => ['icon' => '🟢', 'bg' => 'rgba(16,185,129,0.16)', 'color' => '#34d399', 'border' => 'rgba(16,185,129,0.42)'],
            'Google Shopping' => ['icon' => '🛍️', 'bg' => 'rgba(20,184,166,0.16)', 'color' => '#2dd4bf', 'border' => 'rgba(20,184,166,0.42)'],
            'Google' => ['icon' => '🔍', 'bg' => 'rgba(59,130,246,0.14)', 'color' => '#93c5fd', 'border' => 'rgba(59,130,246,0.35)'],
            'TikTok Ads' => ['icon' => '🎵', 'bg' => 'rgba(244,63,94,0.16)', 'color' => '#fb7185', 'border' => 'rgba(244,63,94,0.42)'],
            'TikTok' => ['icon' => '🎬', 'bg' => 'rgba(244,63,94,0.11)', 'color' => '#fda4af', 'border' => 'rgba(244,63,94,0.3)'],
            'Facebook Ads' => ['icon' => '📘', 'bg' => 'rgba(59,130,246,0.18)', 'color' => '#60a5fa', 'border' => 'rgba(59,130,246,0.45)'],
            'Facebook' => ['icon' => '👍', 'bg' => 'rgba(99,102,241,0.14)', 'color' => '#a5b4fc', 'border' => 'rgba(99,102,241,0.34)'],
            'Instagram Ads' => ['icon' => '📸', 'bg' => 'rgba(217,70,239,0.18)', 'color' => '#e879f9', 'border' => 'rgba(217,70,239,0.44)'],
            'Instagram' => ['icon' => '✨', 'bg' => 'rgba(192,132,252,0.14)', 'color' => '#d8b4fe', 'border' => 'rgba(192,132,252,0.34)'],
            'YouTube Ads', 'YouTube' => ['icon' => '▶️', 'bg' => 'rgba(239,68,68,0.16)', 'color' => '#f87171', 'border' => 'rgba(239,68,68,0.4)'],
            'WhatsApp' => ['icon' => '💬', 'bg' => 'rgba(34,197,94,0.16)', 'color' => '#4ade80', 'border' => 'rgba(34,197,94,0.4)'],
            'Messenger' => ['icon' => '⚡', 'bg' => 'rgba(14,165,233,0.16)', 'color' => '#38bdf8', 'border' => 'rgba(14,165,233,0.4)'],
            'Bing Ads', 'Bing' => ['icon' => '🔷', 'bg' => 'rgba(6,182,212,0.15)', 'color' => '#22d3ee', 'border' => 'rgba(6,182,212,0.38)'],
            'Email', 'SMS' => ['icon' => '✉️', 'bg' => 'rgba(168,85,247,0.15)', 'color' => '#c084fc', 'border' => 'rgba(168,85,247,0.38)'],
            'Referral' => ['icon' => '🔗', 'bg' => 'rgba(245,158,11,0.16)', 'color' => '#fbbf24', 'border' => 'rgba(245,158,11,0.4)'],
            'Paid Ads' => ['icon' => '📣', 'bg' => 'rgba(249,115,22,0.16)', 'color' => '#fb923c', 'border' => 'rgba(249,115,22,0.4)'],
            default => ['icon' => '🌐', 'bg' => 'rgba(148,163,184,0.14)', 'color' => '#cbd5e1', 'border' => 'rgba(148,163,184,0.3)'],
        };
    }

    public function getFormattedDurationAttribute(): string
    {
        $seconds = $this->duration_seconds ?? 0;
        if ($seconds < 60) {
            return $seconds . 's';
        }
        $minutes = floor($seconds / 60);
        $remSeconds = $seconds % 60;
        if ($minutes < 60) {
            return $minutes . 'm ' . $remSeconds . 's';
        }
        $hours = floor($minutes / 60);
        $remMinutes = $minutes % 60;
        return $hours . 'h ' . $remMinutes . 'm';
    }

    public function getDeviceIconAttribute(): string
    {
        return match (strtolower($this->device_type ?? '')) {
            'mobile' => '📱',
            'tablet' => '📱',
            'desktop' => '🖥️',
            default => '💻',
        };
    }
}
