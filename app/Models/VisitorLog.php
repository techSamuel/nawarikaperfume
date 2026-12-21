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
