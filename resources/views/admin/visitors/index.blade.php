@extends('admin.layouts.app')
@section('title', 'Visitor Logs & Funnel')
@section('page_title', 'Visitor Analytics, Funnel & Lead Recovery')

@section('header_actions')
    <a href="{{ route('admin.settings.index', ['tab' => 'tracking']) }}" class="btn btn-outline btn-sm" style="margin-right: 8px;">
        📡 Meta Purchase Settings
    </a>
    @if($metrics['total_visits'] > 0)
        <form action="{{ route('admin.visitors.clear') }}" method="POST" onsubmit="return confirm('Are you sure you want to clear ALL visitor log records? This cannot be undone.');" style="display:inline;">
            @csrf
            <button type="submit" class="btn btn-sm" style="background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); font-weight:600;">
                🗑️ Clear All Logs
            </button>
        </form>
    @endif
@endsection

@section('content')
@php
    $qBase = request()->except(['page']);
    $funnelTotal = max(1, (int) ($funnel['sessions'] ?? 0));
    $funnelSteps = [
        ['key' => '', 'label' => 'Sessions', 'icon' => '👥', 'count' => $funnel['sessions'] ?? 0, 'color' => '#60a5fa'],
        ['key' => 'view_product', 'label' => 'Viewed Product', 'icon' => '👀', 'count' => $funnel['view_product'] ?? 0, 'color' => '#818cf8'],
        ['key' => 'add_to_cart', 'label' => 'Added to Cart', 'icon' => '🛒', 'count' => $funnel['add_to_cart'] ?? 0, 'color' => '#c084fc'],
        ['key' => 'initiate_checkout', 'label' => 'Checkout Opened', 'icon' => '💳', 'count' => $funnel['initiate_checkout'] ?? 0, 'color' => '#fb923c'],
        ['key' => 'purchased', 'label' => 'Purchased', 'icon' => '✅', 'count' => $funnel['purchased'] ?? 0, 'color' => '#34d399'],
    ];
@endphp

{{-- 1. KPI METRICS GRID --}}
<div class="metrics-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 14px; margin-bottom: 20px;">
    <div class="admin-card" style="padding: 16px;">
        <div style="font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700;">Sessions</div>
        <div style="font-size: 1.65rem; font-weight: 800; color: #60a5fa; margin-top: 4px;">{{ number_format($metrics['total_sessions']) }}</div>
        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">{{ number_format($metrics['total_visits']) }} pageviews • {{ number_format($metrics['unique_ips']) }} IPs</div>
    </div>
    <div class="admin-card" style="padding: 16px;">
        <div style="font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700;">Avg Stayed Time</div>
        <div style="font-size: 1.65rem; font-weight: 800; color: #10b981; margin-top: 4px;">⏱️ {{ $metrics['avg_stayed_time'] }}</div>
        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">Total: {{ $metrics['total_stayed_time'] }}</div>
    </div>
    <div class="admin-card" style="padding: 16px;">
        <div style="font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700;">Avg Scroll Depth</div>
        <div style="font-size: 1.65rem; font-weight: 800; color: #a78bfa; margin-top: 4px;">{{ $metrics['avg_scroll_depth'] }}%</div>
        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">Page read engagement</div>
    </div>
    <div class="admin-card" style="padding: 16px;">
        <div style="font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700;">Bounce Rate</div>
        @php
            $bounceColor = $metrics['bounce_rate_pct'] >= 65 ? '#f87171' : ($metrics['bounce_rate_pct'] >= 40 ? '#fbbf24' : '#34d399');
        @endphp
        <div style="font-size: 1.65rem; font-weight: 800; color: {{ $bounceColor }}; margin-top: 4px;">{{ $metrics['bounce_rate_pct'] }}%</div>
        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">Left in &lt;10s (1 page)</div>
    </div>
    <div class="admin-card" style="padding: 16px; border-color: {{ $metrics['pending_leads_count'] > 0 ? 'rgba(245, 158, 11, 0.45)' : 'var(--border-color)' }};">
        <div style="font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700;">Checkout Leads</div>
        <div style="font-size: 1.65rem; font-weight: 800; color: #fbbf24; margin-top: 4px;">📞 {{ number_format($metrics['pending_leads_count']) }}</div>
        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">{{ $metrics['recovered_leads_count'] }} recovered</div>
    </div>
    <div class="admin-card" style="padding: 16px;">
        <div style="font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700;">Conversion Rate</div>
        <div style="font-size: 1.65rem; font-weight: 800; color: #34d399; margin-top: 4px;">{{ $metrics['conversion_rate_pct'] }}%</div>
        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">{{ $funnel['purchased'] ?? 0 }} purchased sessions</div>
    </div>
</div>

{{-- 2. CONVERSION FUNNEL DROP-OFF BREAKDOWN --}}
<div class="admin-card" style="padding: 18px 20px; margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom: 14px;">
        <div>
            <h3 style="margin:0; font-size:0.98rem; font-weight:800;">📊 Visitor-to-Purchase Conversion Funnel</h3>
            <p style="margin:3px 0 0; font-size:0.78rem; color:var(--text-muted);">Pinpoints exactly where visitors drop off so you can fix leaks and train Meta Ads better.</p>
        </div>
        @if(!empty($sourceBreakdown))
            <div style="display:flex; flex-wrap:wrap; gap:6px;">
                @foreach($sourceBreakdown as $src)
                    @php $srcMeta = \App\Models\VisitorLog::trafficSourceMeta($src['source']); @endphp
                    <a href="{{ route('admin.visitors.index', array_merge($qBase, ['traffic_source' => $src['source']])) }}"
                       style="font-size:0.74rem; padding:4px 10px; border-radius:999px; text-decoration:none; border:1px solid {{ request('traffic_source') === $src['source'] ? $srcMeta['color'] : $srcMeta['border'] }}; background:{{ request('traffic_source') === $src['source'] ? $srcMeta['bg'] : 'var(--bg-secondary)' }}; color:var(--text-primary); font-weight:600; display:inline-flex; align-items:center; gap:5px;">
                        <span>{{ $srcMeta['icon'] }}</span>
                        <span>{{ $src['source'] }}: <strong>{{ $src['sessions'] }}</strong></span>
                        @if($src['purchases'] > 0)
                            <span style="color:#34d399;">({{ $src['purchases'] }} sold)</span>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px;">
        @foreach($funnelSteps as $idx => $step)
            @php
                $pctOfTotal = ($funnel['sessions'] ?? 0) > 0 ? round(($step['count'] / $funnelTotal) * 100, 1) : 0;
                $prevCount = $idx > 0 ? max(0, (int) $funnelSteps[$idx - 1]['count']) : 0;
                $stepRate = ($idx > 0 && $prevCount > 0) ? round(($step['count'] / $prevCount) * 100, 1) : null;
            @endphp
            <div style="background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: 10px; padding: 12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.75rem; color:var(--text-muted); font-weight:700;">
                    <span>{{ $step['icon'] }} {{ $step['label'] }}</span>
                    <span style="color: {{ $step['color'] }};">{{ $pctOfTotal }}%</span>
                </div>
                <div style="font-size:1.35rem; font-weight:800; color:var(--text-primary); margin:4px 0 6px;">
                    {{ number_format($step['count']) }}
                </div>
                <div style="height:6px; background:rgba(255,255,255,0.08); border-radius:999px; overflow:hidden; margin-bottom:6px;">
                    <div style="height:100%; width:{{ min(100, max($step['count'] > 0 ? 4 : 0, $pctOfTotal)) }}%; background:{{ $step['color'] }}; border-radius:999px;"></div>
                </div>
                <div style="font-size:0.71rem; color:var(--text-muted);">
                    @if($stepRate !== null)
                        {{ $stepRate }}% from prev step
                    @else
                        100% of tracked traffic
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if(($funnel['sessions'] ?? 0) > 0)
        @php
            $insightMsg = null;
            if ($metrics['pending_leads_count'] > 0) {
                $insightMsg = "⚡ Actionable Money on the Table: {$metrics['pending_leads_count']} customer(s) typed their phone number in checkout and left. Click WhatsApp Recover below to close them in 1 minute!";
            } elseif (($funnel['view_product'] ?? 0) >= 3 && ($funnel['add_to_cart'] ?? 0) === 0) {
                $insightMsg = "🔎 Leak Detected at Product Page: Visitors are viewing products ({$funnel['view_product']} sessions) without adding to cart. Check pricing/offers on the Top Explored Products list and ensure Meta Ads optimizes for Purchase (Settings → Tracking & API → Smart Fraud-Safe Checkout).";
            } elseif (($funnel['initiate_checkout'] ?? 0) >= 2 && ($funnel['purchased'] ?? 0) === 0) {
                $insightMsg = "💳 Leak Detected at Checkout: Visitors opened checkout ({$funnel['initiate_checkout']} sessions) but didn't finish. Consider lowering delivery charge or setting a Free Delivery threshold in Settings → Checkout.";
            }
        @endphp
        @if($insightMsg)
            <div style="margin-top: 12px; padding: 10px 14px; border-radius: 8px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.35); color: #fcd34d; font-size: 0.82rem; font-weight: 600;">
                {{ $insightMsg }}
            </div>
        @endif
    @endif
</div>

{{-- 3. TWO-COLUMN INSIGHTS: ABANDONED CHECKOUT LEADS + TOP EXPLORED PRODUCTS --}}
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 18px; margin-bottom: 22px;">
    {{-- ABANDONED CHECKOUT LEADS --}}
    <div class="admin-card" style="display:flex; flex-direction:column;">
        <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center; padding: 14px 18px; border-bottom: 1px solid var(--border-color);">
            <div>
                <h3 style="margin:0; font-size:0.95rem; font-weight:800;">📞 Abandoned Checkout Leads</h3>
                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:2px;">Captured live when customers type phone &amp; leave without ordering</div>
            </div>
            <span class="badge" style="background: rgba(245,158,11,0.18); color:#fbbf24; border:1px solid rgba(245,158,11,0.4); font-weight:700;">
                {{ $abandonedLeads->count() }} Active
            </span>
        </div>
        <div class="admin-card-body" style="padding: 14px 18px; max-height: 390px; overflow-y: auto;">
            @forelse($abandonedLeads as $lead)
                <div style="padding: 12px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color); margin-bottom: 10px;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; margin-bottom:6px;">
                        <div>
                            <div style="font-weight: 800; font-size: 0.88rem; color: var(--text-primary);">
                                {{ $lead->name ?: 'Unnamed Visitor' }}
                                <span style="font-family:monospace; color:var(--accent-primary); margin-left:6px;">{{ $lead->phone }}</span>
                            </div>
                            <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 2px;">
                                {{ $lead->traffic_source ?: 'Direct' }} • {{ $lead->last_activity_at ? $lead->last_activity_at->diffForHumans() : $lead->created_at->diffForHumans() }}
                                @if($lead->address)
                                    • 📍 {{ Str::limit($lead->address, 45) }}
                                @endif
                            </div>
                        </div>
                        <div style="text-align:right; flex-shrink:0;">
                            <div style="font-weight:800; color:#34d399; font-size:0.9rem;">৳{{ number_format((float) $lead->cart_total, 0) }}</div>
                            <span style="font-size:0.68rem; font-weight:700; padding:2px 7px; border-radius:999px; background:{{ $lead->status === 'contacted' ? 'rgba(59,130,246,0.18)' : 'rgba(245,158,11,0.18)' }}; color:{{ $lead->status === 'contacted' ? '#60a5fa' : '#fbbf24' }};">
                                {{ ucfirst($lead->status) }}
                            </span>
                        </div>
                    </div>

                    @if($lead->items_summary)
                        <div style="font-size: 0.78rem; color: var(--text-secondary); margin-bottom: 10px; padding: 6px 8px; border-radius: 6px; background: rgba(255,255,255,0.04);">
                            🧴 {{ Str::limit($lead->items_summary, 110) }}
                        </div>
                    @endif

                    <div style="display:flex; flex-wrap:wrap; gap:6px; align-items:center;">
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $lead->phone) }}" class="btn btn-sm" style="padding: 5px 10px; font-size: 0.74rem; background: rgba(59,130,246,0.16); color: #60a5fa; border: 1px solid rgba(59,130,246,0.35); text-decoration:none;">
                            📞 Call
                        </a>
                        @if($lead->whatsapp_recovery_url)
                            <a href="{{ $lead->whatsapp_recovery_url }}" target="_blank" rel="noopener" class="btn btn-sm" style="padding: 5px 10px; font-size: 0.74rem; background: rgba(37,211,102,0.16); color: #4ade80; border: 1px solid rgba(37,211,102,0.4); text-decoration:none; font-weight:700;">
                                💬 WhatsApp Recover
                            </a>
                        @endif
                        @if($lead->status !== 'contacted')
                            <form action="{{ route('admin.visitors.abandoned.status', $lead->id) }}" method="POST" style="display:inline;">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="contacted">
                                <button type="submit" class="btn btn-outline btn-sm" style="padding: 5px 9px; font-size: 0.73rem;">✓ Contacted</button>
                            </form>
                        @endif
                        <form action="{{ route('admin.visitors.abandoned.status', $lead->id) }}" method="POST" style="display:inline; margin-left:auto;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="dismissed">
                            <button type="submit" style="background:none; border:none; color:var(--text-muted); font-size:0.74rem; cursor:pointer;" title="Dismiss lead">✕ Dismiss</button>
                        </form>
                    </div>
                </div>
            @empty
                <div style="padding: 28px 12px; text-align: center; color: var(--text-muted); font-size: 0.82rem;">
                    <div style="font-size: 2rem; margin-bottom: 6px;">📞</div>
                    <strong>No abandoned leads yet</strong>
                    <p style="margin: 4px 0 0;">Whenever a visitor enters their phone in Quick Checkout and exits without submitting, they will appear here automatically for 1-click Call &amp; WhatsApp recovery.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- TOP EXPLORED PRODUCTS (VIEWS VS ORDERS) --}}
    <div class="admin-card" style="display:flex; flex-direction:column;">
        <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center; padding: 14px 18px; border-bottom: 1px solid var(--border-color);">
            <div>
                <h3 style="margin:0; font-size:0.95rem; font-weight:800;">🔥 Top Explored Products (Views vs Orders)</h3>
                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:2px;">Spot products with high views but low orders to tune price/photos</div>
            </div>
        </div>
        <div class="admin-card-body no-padding" style="max-height: 390px; overflow-y: auto;">
            @if($topProducts->count() > 0)
                <table class="admin-table" style="width:100%; font-size:0.82rem;">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th style="text-align:center;">Views</th>
                            <th style="text-align:center;">Avg Engagement</th>
                            <th style="text-align:center;">Orders</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($topProducts as $tp)
                            <tr>
                                <td>
                                    <a href="{{ route('product.show', $tp->product->slug) }}" target="_blank" style="font-weight:700; color:var(--text-primary); text-decoration:none;">
                                        {{ Str::limit($tp->product->name, 38) }}
                                    </a>
                                    <div style="font-size:0.72rem; color:var(--text-muted);">
                                        ৳{{ number_format($tp->product->display_price, 0) }}
                                        @if($tp->needs_attention)
                                            • <span style="color:#f87171; font-weight:700;">High interest, 0 orders</span>
                                        @endif
                                    </div>
                                </td>
                                <td style="text-align:center; font-weight:800; color:#60a5fa;">{{ $tp->views_count }}</td>
                                <td style="text-align:center; font-size:0.76rem; color:var(--text-secondary);">
                                    ⏱️ {{ $tp->avg_duration }} • 📜 {{ $tp->avg_scroll }}%
                                </td>
                                <td style="text-align:center;">
                                    <span style="font-weight:800; padding:3px 8px; border-radius:999px; font-size:0.75rem; background:{{ $tp->orders_count > 0 ? 'rgba(16,185,129,0.16)' : 'rgba(239,68,68,0.14)' }}; color:{{ $tp->orders_count > 0 ? '#34d399' : '#f87171' }};">
                                        {{ $tp->orders_count }} ({{ $tp->conversion_pct }}%)
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div style="padding: 36px 18px; text-align: center; color: var(--text-muted); font-size: 0.82rem;">
                    <div style="font-size: 2rem; margin-bottom: 6px;">🧴</div>
                    <strong>No product views tracked yet in this range</strong>
                    <p style="margin: 4px 0 0;">As visitors browse product pages, view counts, scroll depth, and order rates will compare side-by-side here.</p>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- 4. TOOLBAR FILTERS --}}
<div class="admin-toolbar" style="margin-bottom: 16px; display:flex; flex-direction:column; gap:12px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; width:100%;">
        {{-- Date Range Filter --}}
        <div class="admin-filters">
            @foreach(['today' => 'Today', '7d' => '7 Days', '30d' => '30 Days', 'all' => 'All Time'] as $rKey => $rLabel)
                <a href="{{ route('admin.visitors.index', array_merge($qBase, ['range' => $rKey])) }}"
                   class="filter-btn {{ $activeRange === $rKey ? 'active' : '' }}">{{ $rLabel }}</a>
            @endforeach
        </div>

        {{-- Funnel Stage Filter --}}
        <div class="admin-filters">
            @php
                $stagePills = [
                    '' => 'All Stages',
                    'view_product' => '👀 Viewed',
                    'add_to_cart' => '🛒 Cart',
                    'initiate_checkout' => '💳 Checkout',
                    'abandoned_lead' => '📞 Lead',
                    'purchased' => '✅ Purchased',
                ];
            @endphp
            @foreach($stagePills as $sKey => $sLabel)
                <a href="{{ route('admin.visitors.index', array_merge($qBase, ['funnel_stage' => $sKey ?: null])) }}"
                   class="filter-btn {{ $activeStage === $sKey ? 'active' : '' }}">{{ $sLabel }}</a>
            @endforeach
        </div>
    </div>

    <form action="{{ route('admin.visitors.index') }}" method="GET" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
        <input type="hidden" name="range" value="{{ $activeRange }}">
        @if($activeStage)
            <input type="hidden" name="funnel_stage" value="{{ $activeStage }}">
        @endif

        <select name="traffic_source" onchange="this.form.submit()" class="form-control" style="width:auto; min-width:155px; padding:8px 12px; font-size:0.84rem;">
            <option value="">All Traffic Sources</option>
            @foreach($availableSources as $srcOption)
                <option value="{{ $srcOption }}" {{ request('traffic_source') === $srcOption ? 'selected' : '' }}>{{ $srcOption }}</option>
            @endforeach
        </select>

        <select name="user_type" onchange="this.form.submit()" class="form-control" style="width:auto; min-width:130px; padding:8px 12px; font-size:0.84rem;">
            <option value="">All Visitors</option>
            <option value="Guest" {{ request('user_type') === 'Guest' ? 'selected' : '' }}>Guests</option>
            <option value="Logged-in User" {{ request('user_type') === 'Logged-in User' ? 'selected' : '' }}>Logged-in Users</option>
        </select>

        <select name="device_type" onchange="this.form.submit()" class="form-control" style="width:auto; min-width:125px; padding:8px 12px; font-size:0.84rem;">
            <option value="">All Devices</option>
            <option value="Mobile" {{ request('device_type') === 'Mobile' ? 'selected' : '' }}>Mobile</option>
            <option value="Desktop" {{ request('device_type') === 'Desktop' ? 'selected' : '' }}>Desktop</option>
            <option value="Tablet" {{ request('device_type') === 'Tablet' ? 'selected' : '' }}>Tablet</option>
        </select>

        <div class="search-bar" style="flex:1; min-width:220px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.35-4.35"></path></svg>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search IP, URL, UTM campaign, User, Country...">
        </div>

        @if(request()->anyFilled(['search', 'traffic_source', 'user_type', 'device_type', 'funnel_stage']) || $activeRange !== 'all')
            <a href="{{ route('admin.visitors.index') }}" class="btn btn-outline btn-sm">Reset</a>
        @endif
    </form>
</div>

{{-- 5. SESSION-GROUPED VISITOR JOURNEYS TABLE --}}
<div class="admin-card">
    <div class="admin-card-body no-padding" style="overflow-x:auto;">
        @if($groups->count() > 0)
            <table class="admin-table" style="border-collapse: collapse; width: 100%;">
                <thead>
                    <tr>
                        <th style="width: 36px;"></th>
                        <th>Visitor / IP</th>
                        <th>Traffic Source</th>
                        <th>Funnel Stage</th>
                        <th>Engagement (Time &amp; Scroll)</th>
                        <th>Pages</th>
                        <th>Device &amp; Country</th>
                        <th>Last Active</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($groups as $group)
                        @php $fb = $group->funnel_badge; @endphp
                        <tr style="cursor: pointer; background: var(--bg-card); border-bottom: 1px solid var(--border-color);" onclick="toggleGroupDetails('{{ $group->group_id }}', event)">
                            <td style="text-align: center; font-size: 0.95rem; color: var(--accent-primary);">
                                <span id="arrow-{{ $group->group_id }}">▶</span>
                            </td>
                            <td>
                                <div style="font-family: monospace; font-size: 0.88rem; font-weight: 700; color: var(--accent-primary);">
                                    {{ $group->ip_address }}
                                </div>
                                <div style="margin-top:3px;">
                                    @if($group->user_type === 'Guest')
                                        <span class="badge badge-secondary" style="font-size:0.7rem;">👤 Guest</span>
                                    @else
                                        <span class="badge badge-primary" style="font-size:0.7rem;">🔑 {{ $group->user_name ?: $group->user_type }}</span>
                                    @endif
                                    @if($group->is_bounced)
                                        <span style="font-size:0.68rem; font-weight:700; color:#f87171; margin-left:4px;">Bounce</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @php $sb = $group->source_badge ?? \App\Models\VisitorLog::trafficSourceMeta($group->traffic_source); @endphp
                                <span style="display:inline-flex; align-items:center; gap:4px; font-size:0.75rem; font-weight:700; padding:3px 9px; border-radius:6px; background:{{ $sb['bg'] }}; color:{{ $sb['color'] }}; border:1px solid {{ $sb['border'] }}; white-space:nowrap;">
                                    {{ $sb['icon'] }} {{ $group->traffic_source }}
                                </span>
                                @if($group->utm_campaign)
                                    <div style="font-size:0.71rem; color:var(--text-muted); margin-top:3px;" title="UTM Campaign">
                                        🎯 {{ Str::limit($group->utm_campaign, 26) }}
                                    </div>
                                @endif
                                @if($group->utm_source && ($group->traffic_source === 'Referral' || $group->traffic_source === 'Paid Ads'))
                                    <div style="font-size:0.71rem; color:#fbbf24; margin-top:2px;" title="Referring source / domain">
                                        🔗 {{ Str::limit($group->utm_source, 28) }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span style="display:inline-flex; align-items:center; gap:4px; font-size:0.76rem; font-weight:700; padding:4px 9px; border-radius:999px; background:{{ $fb['bg'] }}; color:{{ $fb['color'] }}; border:1px solid {{ $fb['border'] }}; white-space:nowrap;">
                                    {{ $fb['icon'] }} {{ $fb['label'] }}
                                </span>
                            </td>
                            <td>
                                <div style="font-weight:700; font-size:0.84rem; color:#10b981;">
                                    ⏱️ {{ $group->formatted_stayed_time }}
                                </div>
                                <div style="display:flex; align-items:center; gap:6px; margin-top:4px;">
                                    <div style="width:54px; height:5px; background:rgba(255,255,255,0.1); border-radius:999px; overflow:hidden;">
                                        <div style="height:100%; width:{{ min(100, (int) $group->max_scroll_depth) }}%; background:#a78bfa;"></div>
                                    </div>
                                    <span style="font-size:0.72rem; color:var(--text-muted);">{{ (int) $group->max_scroll_depth }}% scroll</span>
                                </div>
                            </td>
                            <td>
                                <span style="font-weight:700; font-size:0.86rem; color:var(--text-primary);">
                                    {{ $group->total_pages_visited }} {{ Str::plural('page', $group->total_pages_visited) }}
                                </span>
                            </td>
                            <td>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <span style="font-size:1.1rem;">{{ $group->device_icon }}</span>
                                    <div>
                                        <div style="font-weight:600; font-size:0.82rem;">{{ $group->device_type }} • {{ $group->country }}</div>
                                        <div style="font-size:0.72rem; color:var(--text-muted);">{{ $group->platform }} • {{ $group->browser }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="font-size:0.82rem; font-weight:600;">{{ $group->last_visit->format('M d, h:i A') }}</div>
                                <div style="font-size:0.72rem; color:var(--text-muted);">{{ $group->last_visit->diffForHumans() }}</div>
                            </td>
                            <td onclick="event.stopPropagation();">
                                <button type="button" class="btn btn-outline btn-sm" onclick="toggleGroupDetails('{{ $group->group_id }}', event)">
                                    Journey ({{ $group->total_pages_visited }})
                                </button>
                            </td>
                        </tr>

                        {{-- EXPANDABLE SESSION JOURNEY ROW --}}
                        <tr id="details-{{ $group->group_id }}" style="display: none; background: var(--bg-secondary);">
                            <td colspan="9" style="padding: 16px 22px; border-bottom: 2px solid var(--accent-primary);">
                                <div style="margin-bottom: 10px; font-weight: 700; font-size: 0.84rem; color: var(--text-secondary); display: flex; justify-content: space-between; align-items: center; flex-wrap:wrap; gap:8px;">
                                    <span>
                                        Session Journey for <code>{{ $group->ip_address }}</code>
                                        • Source: <strong>{{ $group->traffic_source }}</strong>
                                        @if($group->utm_campaign) • Campaign: <code>{{ $group->utm_campaign }}</code> @endif
                                        • Stayed: <strong>{{ $group->formatted_stayed_time }}</strong>
                                        • Max Scroll: <strong>{{ (int) $group->max_scroll_depth }}%</strong>
                                    </span>
                                    <span style="font-size: 0.74rem; color: var(--text-muted);">Click row to close</span>
                                </div>
                                <div style="overflow-x: auto; background: var(--bg-card); border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                                    <table style="width: 100%; border-collapse: collapse; font-size: 0.81rem;">
                                        <thead>
                                            <tr style="background: var(--bg-tertiary); text-align: left; color: var(--text-muted);">
                                                <th style="padding: 8px 12px;">#</th>
                                                <th style="padding: 8px 12px;">Page Type</th>
                                                <th style="padding: 8px 12px;">Page / Product</th>
                                                <th style="padding: 8px 12px;">Stage</th>
                                                <th style="padding: 8px 12px;">Stayed</th>
                                                <th style="padding: 8px 12px;">Scroll</th>
                                                <th style="padding: 8px 12px;">Timestamp</th>
                                                <th style="padding: 8px 12px;">Referer</th>
                                                <th style="padding: 8px 12px; text-align: right;">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($group->visits as $idx => $visit)
                                                @php $vBadge = \App\Models\VisitorLog::funnelBadgeMeta($visit->funnel_stage ?? 'browse'); @endphp
                                                <tr style="border-bottom: 1px solid var(--border-color);">
                                                    <td style="padding: 8px 12px; color: var(--text-muted);">{{ $idx + 1 }}</td>
                                                    <td style="padding: 8px 12px;">
                                                        <span style="font-size:0.71rem; font-weight:700; padding:2px 7px; border-radius:6px; background:rgba(255,255,255,0.06); color:var(--text-secondary); text-transform:uppercase;">
                                                            {{ str_replace('_', ' ', $visit->page_type ?? 'page') }}
                                                        </span>
                                                    </td>
                                                    <td style="padding: 8px 12px; max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600;">
                                                        <a href="{{ $visit->url }}" target="_blank" style="color: var(--accent-primary); text-decoration: none;">
                                                            {{ $visit->product?->name ?? (parse_url($visit->url, PHP_URL_PATH) ?: '/') }}
                                                        </a>
                                                    </td>
                                                    <td style="padding: 8px 12px;">
                                                        <span style="font-size:0.72rem; font-weight:700; color:{{ $vBadge['color'] }};">
                                                            {{ $vBadge['icon'] }} {{ $vBadge['label'] }}
                                                        </span>
                                                    </td>
                                                    <td style="padding: 8px 12px; font-weight: 700; color: #10b981;">
                                                        ⏱️ {{ $visit->formatted_duration }}
                                                    </td>
                                                    <td style="padding: 8px 12px; color: #a78bfa; font-weight: 700;">
                                                        {{ (int) ($visit->max_scroll_depth ?? 0) }}%
                                                    </td>
                                                    <td style="padding: 8px 12px; color: var(--text-secondary); white-space:nowrap;">
                                                        {{ $visit->visited_at->format('M d, h:i:s A') }}
                                                    </td>
                                                    <td style="padding: 8px 12px; color: var(--text-muted); max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                        {{ $visit->referer ?: 'Direct' }}
                                                    </td>
                                                    <td style="padding: 8px 12px; text-align: right;">
                                                        <form action="{{ route('admin.visitors.destroy', $visit->id) }}" method="POST" onsubmit="return confirm('Delete this visit log?');" style="display:inline;">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" style="background: none; border: none; color: #ef4444; cursor: pointer; font-size: 0.85rem;" title="Delete this visit">
                                                                ✕
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty-state">
                <div class="empty-icon">🌐</div>
                <h3>No visitor sessions match this filter</h3>
                <p>Visitor journeys, funnel stages, scroll depth, stayed time, and traffic sources will appear here live as customers browse your store.</p>
            </div>
        @endif
    </div>
</div>
<div class="pagination-wrapper">{{ $groups->links() }}</div>

@push('scripts')
<script>
function toggleGroupDetails(groupId, event) {
    const detailsRow = document.getElementById('details-' + groupId);
    const arrow = document.getElementById('arrow-' + groupId);

    if (detailsRow) {
        if (detailsRow.style.display === 'none') {
            detailsRow.style.display = 'table-row';
            if (arrow) arrow.innerText = '▼';
        } else {
            detailsRow.style.display = 'none';
            if (arrow) arrow.innerText = '▶';
        }
    }
}
</script>
@endpush
@endsection
