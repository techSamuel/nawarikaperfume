<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCheckout;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\VisitorLog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VisitorLogController extends Controller
{
    public function index(Request $request)
    {
        $hasNewCols = Schema::hasColumn('visitor_logs', 'session_id');
        $range = (string) $request->get('range', 'all');
        $rangeStart = match ($range) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(7)->startOfDay(),
            '30d' => now()->subDays(30)->startOfDay(),
            default => null,
        };

        $query = VisitorLog::query()->with('product:id,name,slug');

        if ($rangeStart) {
            $query->where('visited_at', '>=', $rangeStart);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search, $hasNewCols) {
                $q->where('ip_address', 'like', "%{$search}%")
                    ->orWhere('user_name', 'like', "%{$search}%")
                    ->orWhere('user_email', 'like', "%{$search}%")
                    ->orWhere('country', 'like', "%{$search}%")
                    ->orWhere('browser', 'like', "%{$search}%")
                    ->orWhere('platform', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhere('referer', 'like', "%{$search}%");
                if ($hasNewCols) {
                    $q->orWhere('traffic_source', 'like', "%{$search}%")
                        ->orWhere('utm_campaign', 'like', "%{$search}%")
                        ->orWhere('utm_source', 'like', "%{$search}%");
                }
            });
        }

        if ($request->filled('user_type')) {
            $query->where('user_type', $request->user_type);
        }

        if ($request->filled('device_type')) {
            $query->where('device_type', $request->device_type);
        }

        if ($hasNewCols && $request->filled('traffic_source')) {
            $query->where('traffic_source', $request->traffic_source);
        }

        $allLogs = $query->latest('visited_at')->get();

        // Group visits by session_id when available, else fallback to IP + Device + User
        $grouped = $allLogs->groupBy(function ($log) use ($hasNewCols) {
            if ($hasNewCols && !empty($log->session_id)) {
                return 'sid:' . $log->session_id;
            }
            return 'ip:' . $log->ip_address . '___' . ($log->device_type ?? 'Desktop') . '___' . ($log->user_id ?? 'guest');
        });

        $allSessions = [];
        $sourceBuckets = [];

        foreach ($grouped as $key => $logs) {
            $first = $logs->first();
            $totalSeconds = (int) $logs->sum('duration_seconds');
            $maxScroll = $hasNewCols ? (int) $logs->max('max_scroll_depth') : 0;

            // Furthest funnel stage reached in this session
            $furthestStage = 'browse';
            $furthestPriority = 1;
            $trafficSource = 'Direct';
            $utmSource = null;
            $utmCampaign = null;
            $entryReferer = null;

            foreach ($logs as $l) {
                $stage = ($hasNewCols && !empty($l->funnel_stage)) ? $l->funnel_stage : 'browse';
                $prio = VisitorLog::FUNNEL_PRIORITY[$stage] ?? 1;
                if ($prio > $furthestPriority) {
                    $furthestPriority = $prio;
                    $furthestStage = $stage;
                }
                if ($hasNewCols && !empty($l->traffic_source) && $l->traffic_source !== 'Direct' && $trafficSource === 'Direct') {
                    $trafficSource = $l->traffic_source;
                } elseif ($hasNewCols && !empty($l->traffic_source) && $trafficSource === 'Direct') {
                    $trafficSource = $l->traffic_source;
                }
                if ($hasNewCols && !empty($l->utm_source) && $utmSource === null) {
                    $utmSource = $l->utm_source;
                }
                if ($hasNewCols && !empty($l->utm_campaign) && $utmCampaign === null) {
                    $utmCampaign = $l->utm_campaign;
                }
                if (!empty($l->referer) && $entryReferer === null) {
                    $entryReferer = $l->referer;
                }
            }

            $isBounced = $logs->count() === 1 && $totalSeconds < 10 && $furthestPriority <= 2 && $maxScroll < 25;

            $sessionObj = (object) [
                'group_id' => md5($key),
                'session_id' => $hasNewCols ? $first->session_id : null,
                'ip_address' => $first->ip_address,
                'user_type' => $first->user_type,
                'user_name' => $first->user_name,
                'user_email' => $first->user_email,
                'device_type' => $first->device_type,
                'device_icon' => $first->device_icon,
                'platform' => $first->platform,
                'browser' => $first->browser,
                'country' => $first->country,
                'timezone' => $first->timezone,
                'traffic_source' => $trafficSource,
                'source_badge' => VisitorLog::trafficSourceMeta($trafficSource),
                'utm_source' => $utmSource,
                'utm_campaign' => $utmCampaign,
                'entry_referer' => $entryReferer,
                'furthest_stage' => $furthestStage,
                'furthest_priority' => $furthestPriority,
                'funnel_badge' => VisitorLog::funnelBadgeMeta($furthestStage),
                'max_scroll_depth' => $maxScroll,
                'is_bounced' => $isBounced,
                'total_stayed_seconds' => $totalSeconds,
                'formatted_stayed_time' => $this->formatDuration($totalSeconds),
                'total_pages_visited' => $logs->count(),
                'first_visit' => $logs->min('visited_at'),
                'last_visit' => $logs->max('visited_at'),
                'visits' => $logs,
            ];

            $allSessions[] = $sessionObj;

            if (!isset($sourceBuckets[$trafficSource])) {
                $sourceBuckets[$trafficSource] = [
                    'source' => $trafficSource,
                    'sessions' => 0,
                    'checkouts' => 0,
                    'purchases' => 0,
                    'stayed_seconds' => 0,
                ];
            }
            $sourceBuckets[$trafficSource]['sessions']++;
            $sourceBuckets[$trafficSource]['stayed_seconds'] += $totalSeconds;
            if ($furthestPriority >= 4) {
                $sourceBuckets[$trafficSource]['checkouts']++;
            }
            if ($furthestPriority >= 6) {
                $sourceBuckets[$trafficSource]['purchases']++;
            }
        }

        // Funnel counts across all matching sessions (before funnel_stage pill filter)
        $totalSessions = count($allSessions);
        $viewedProductSessions = 0;
        $addToCartSessions = 0;
        $checkoutSessions = 0;
        $abandonedLeadSessions = 0;
        $purchasedSessions = 0;
        $bouncedSessions = 0;
        $sumStayed = 0;
        $sumScroll = 0;

        foreach ($allSessions as $s) {
            if ($s->furthest_priority >= 2) $viewedProductSessions++;
            if ($s->furthest_priority >= 3) $addToCartSessions++;
            if ($s->furthest_priority >= 4) $checkoutSessions++;
            if ($s->furthest_priority >= 5) $abandonedLeadSessions++;
            if ($s->furthest_priority >= 6) $purchasedSessions++;
            if ($s->is_bounced) $bouncedSessions++;
            $sumStayed += $s->total_stayed_seconds;
            $sumScroll += $s->max_scroll_depth;
        }

        $funnel = [
            'sessions' => $totalSessions,
            'view_product' => $viewedProductSessions,
            'add_to_cart' => $addToCartSessions,
            'initiate_checkout' => $checkoutSessions,
            'abandoned_lead' => $abandonedLeadSessions,
            'purchased' => $purchasedSessions,
        ];

        // Sort traffic sources by sessions desc (show up to 12 active ad/referral channels)
        usort($sourceBuckets, fn($a, $b) => $b['sessions'] <=> $a['sessions']);
        $sourceBreakdown = array_slice($sourceBuckets, 0, 12);

        // Apply optional funnel_stage filter to session list
        $stageFilter = (string) $request->get('funnel_stage', '');
        $filteredSessions = $stageFilter !== ''
            ? array_values(array_filter($allSessions, fn($s) => $s->furthest_stage === $stageFilter))
            : $allSessions;

        // Sort sessions by latest visit desc
        usort($filteredSessions, fn($a, $b) => $b->last_visit <=> $a->last_visit);

        // Manual Pagination for grouped collection
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 15;
        $currentItems = array_slice($filteredSessions, ($currentPage - 1) * $perPage, $perPage);
        $paginatedGroups = new LengthAwarePaginator($currentItems, count($filteredSessions), $perPage, $currentPage, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'query' => $request->query(),
        ]);

        // Top Explored Products (Views vs Orders)
        $topProducts = collect();
        if ($hasNewCols && Schema::hasColumn('visitor_logs', 'product_id')) {
            $topProductQuery = VisitorLog::query()
                ->select(
                    'product_id',
                    DB::raw('COUNT(*) as views_count'),
                    DB::raw('AVG(duration_seconds) as avg_duration'),
                    DB::raw('AVG(max_scroll_depth) as avg_scroll')
                )
                ->whereNotNull('product_id');

            if ($rangeStart) {
                $topProductQuery->where('visited_at', '>=', $rangeStart);
            }

            $rawTopProducts = $topProductQuery
                ->groupBy('product_id')
                ->orderByDesc('views_count')
                ->limit(8)
                ->get();

            if ($rawTopProducts->isNotEmpty()) {
                $pIds = $rawTopProducts->pluck('product_id')->all();
                $productsMap = Product::whereIn('id', $pIds)->get()->keyBy('id');

                $orderCountsQuery = OrderItem::query()
                    ->select('product_id', DB::raw('COUNT(DISTINCT order_id) as orders_count'))
                    ->whereIn('product_id', $pIds);
                if ($rangeStart) {
                    $orderCountsQuery->where('created_at', '>=', $rangeStart);
                }
                $ordersMap = $orderCountsQuery->groupBy('product_id')->pluck('orders_count', 'product_id');

                $topProducts = $rawTopProducts->map(function ($row) use ($productsMap, $ordersMap) {
                    $prod = $productsMap->get($row->product_id);
                    if (!$prod) {
                        return null;
                    }
                    $views = (int) $row->views_count;
                    $orders = (int) ($ordersMap[$row->product_id] ?? 0);
                    return (object) [
                        'product' => $prod,
                        'views_count' => $views,
                        'orders_count' => $orders,
                        'avg_duration' => $this->formatDuration((int) round((float) $row->avg_duration)),
                        'avg_scroll' => (int) round((float) $row->avg_scroll),
                        'conversion_pct' => $views > 0 ? round(($orders / $views) * 100, 1) : 0,
                        'needs_attention' => $views >= 3 && $orders === 0,
                    ];
                })->filter()->values();
            }
        }

        // Abandoned Checkout Leads (Pending & Contacted)
        $abandonedLeads = collect();
        $pendingLeadsCount = 0;
        $recoveredLeadsCount = 0;
        if (Schema::hasTable('abandoned_checkouts')) {
            $abandonedLeads = AbandonedCheckout::whereIn('status', ['pending', 'contacted'])
                ->latest('last_activity_at')
                ->take(25)
                ->get();
            $pendingLeadsCount = AbandonedCheckout::where('status', 'pending')->count();
            $recoveredLeadsCount = AbandonedCheckout::where('status', 'recovered')->count();
        }

        $availableSources = $hasNewCols
            ? VisitorLog::whereNotNull('traffic_source')->distinct()->orderBy('traffic_source')->pluck('traffic_source')->all()
            : [];

        $metrics = [
            'total_sessions' => $totalSessions,
            'total_visits' => $allLogs->count(),
            'unique_ips' => $allLogs->pluck('ip_address')->unique()->count(),
            'total_stayed_time' => $this->formatDuration($sumStayed),
            'avg_stayed_time' => $this->formatDuration($totalSessions > 0 ? (int) round($sumStayed / $totalSessions) : 0),
            'avg_scroll_depth' => $totalSessions > 0 ? (int) round($sumScroll / $totalSessions) : 0,
            'bounce_rate_pct' => $totalSessions > 0 ? round(($bouncedSessions / $totalSessions) * 100, 1) : 0,
            'conversion_rate_pct' => $totalSessions > 0 ? round(($purchasedSessions / $totalSessions) * 100, 2) : 0,
            'today_visits' => VisitorLog::whereDate('visited_at', today())->count(),
            'pending_leads_count' => $pendingLeadsCount,
            'recovered_leads_count' => $recoveredLeadsCount,
        ];

        return view('admin.visitors.index', [
            'groups' => $paginatedGroups,
            'metrics' => $metrics,
            'funnel' => $funnel,
            'sourceBreakdown' => $sourceBreakdown,
            'topProducts' => $topProducts,
            'abandonedLeads' => $abandonedLeads,
            'availableSources' => $availableSources,
            'activeRange' => $range,
            'activeStage' => $stageFilter,
        ]);
    }

    public function updateAbandonedStatus(Request $request, AbandonedCheckout $abandonedCheckout)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,contacted,recovered,dismissed',
        ]);

        $abandonedCheckout->update(['status' => $validated['status']]);

        return back()->with('success', 'Abandoned checkout lead marked as ' . ucfirst($validated['status']) . '.');
    }

    public function destroyAbandoned(AbandonedCheckout $abandonedCheckout)
    {
        $abandonedCheckout->delete();
        return back()->with('success', 'Abandoned checkout lead deleted.');
    }

    public function destroyGroup(Request $request, string $ip)
    {
        VisitorLog::where('ip_address', $ip)->delete();
        return back()->with('success', 'All visitor records for IP ' . $ip . ' deleted.');
    }

    public function destroy(VisitorLog $visitorLog)
    {
        $visitorLog->delete();
        return back()->with('success', 'Visitor log record deleted.');
    }

    public function clearAll()
    {
        VisitorLog::truncate();
        return back()->with('success', 'All visitor logs have been cleared.');
    }

    private function formatDuration(int $seconds): string
    {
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
}
