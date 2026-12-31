<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>নতুন অর্ডার নোটিফিকেশন - {{ $brand['siteName'] }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Hind Siliguri', 'SolaimanLipi', Arial, sans-serif; background-color: #0b0f19; color: #e2e8f0; margin: 0; padding: 0; -webkit-font-smoothing: antialiased; }
        .wrapper { max-width: 600px; margin: 20px auto; background-color: #131d2e; border-radius: 14px; overflow: hidden; border: 1px solid #2d3748; box-shadow: 0 10px 25px rgba(0,0,0,0.5); }
        .header { text-align: center; padding: 30px 20px 22px 20px; background: linear-gradient(180deg, #1e293b, #0f172a); border-bottom: 1px solid #334155; }
        .site-name { font-size: 24px; font-weight: 800; letter-spacing: 0.5px; color: #ffffff; text-transform: uppercase; }
        .site-tagline { font-size: 11px; color: #94a3b8; letter-spacing: 1px; text-transform: uppercase; margin-top: 4px; }
        .content { padding: 28px 24px; }

        .alert-banner { background: linear-gradient(135deg, rgba(239, 68, 68, 0.15), rgba(245, 158, 11, 0.15)); border: 1px solid rgba(239, 68, 68, 0.35); border-radius: 12px; padding: 18px 20px; text-align: center; margin-bottom: 24px; }
        .alert-badge { display: inline-block; background: #ef4444; color: #ffffff; padding: 5px 14px; border-radius: 9999px; font-size: 12px; font-weight: 800; letter-spacing: 0.5px; margin-bottom: 8px; text-transform: uppercase; }
        .alert-title { margin: 0 0 4px 0; color: #ffffff; font-size: 20px; font-weight: 800; }
        .alert-sub { margin: 0; color: #cbd5e1; font-size: 13px; }

        .card { background-color: #0f172a; border-radius: 10px; padding: 18px 20px; margin-bottom: 20px; border: 1px solid #334155; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid #1e293b; }
        .card-title { margin: 0; font-size: 13px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700; }

        .info-row { display: flex; justify-content: space-between; padding: 7px 0; font-size: 14px; border-bottom: 1px solid #1e293b; }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: #94a3b8; }
        .info-value { color: #f8fafc; font-weight: 600; text-align: right; }

        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { text-align: left; padding: 10px 8px; font-size: 12px; color: #94a3b8; text-transform: uppercase; border-bottom: 1px solid #334155; }
        td { padding: 12px 8px; font-size: 14px; color: #e2e8f0; border-bottom: 1px solid #1e293b; }
        .text-right { text-align: right; }

        .btn-admin { display: block; text-align: center; background: linear-gradient(135deg, #0ea5e9, #6366f1); color: #ffffff !important; text-decoration: none; padding: 15px 24px; border-radius: 10px; font-weight: 800; font-size: 15px; margin: 24px 0 16px 0; box-shadow: 0 4px 15px rgba(14, 165, 233, 0.35); }
        .footer { text-align: center; padding: 20px; color: #64748b; font-size: 12px; border-top: 1px solid #334155; background: #0f172a; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="wrapper">
        {{-- BRAND HEADER (Site Name & Logo from General Settings) --}}
        <div class="header">
            @if(!empty($brand['siteLogoUrl']))
                <img src="{{ $brand['siteLogoUrl'] }}" alt="{{ $brand['siteName'] }}" style="max-height: 52px; max-width: 220px; object-fit: contain; margin-bottom: 10px;">
            @endif
            <div class="site-name">{{ $brand['siteName'] }}</div>
            <div class="site-tagline">অ্যাডমিন নোটিফিকেশন &bull; বাংলাদেশ</div>
        </div>

        <div class="content">
            {{-- ALERT BANNER --}}
            <div class="alert-banner">
                <span class="alert-badge">নতুন অর্ডার অ্যালার্ট 🚨</span>
                <h1 class="alert-title">অর্ডার নম্বর: #{{ $order->order_number }}</h1>
                <p class="alert-sub">একজন গ্রাহক মাত্র ওয়েবসাইটে নতুন অর্ডার দিয়েছেন। অবিলম্বে চেক করে নিশ্চিত করুন।</p>
                <div style="margin-top: 8px; font-size: 12px; color: #94a3b8;">
                    সময়: <strong>{{ $order->created_at->format('d M, Y - h:i A') }} (বাংলাদেশ সময়)</strong>
                </div>
            </div>

            {{-- CUSTOMER DETAILS --}}
            <div class="card">
                <div class="card-header">
                    <span class="card-title">গ্রাহকের তথ্য ও ডেলিভারি ঠিকানা</span>
                    <span style="font-size: 12px; color: #fbbf24; font-weight: 700;">ক্যাশ অন ডেলিভারি (COD)</span>
                </div>
                <div class="info-row">
                    <span class="info-label">গ্রাহকের নাম:</span>
                    <span class="info-value" style="font-size: 15px;">{{ $order->name }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">মোবাইল নম্বর:</span>
                    <span class="info-value">
                        <a href="tel:{{ $order->phone }}" style="color: #38bdf8; text-decoration: none; font-size: 15px;">📞 {{ $order->phone }}</a>
                    </span>
                </div>
                @if($order->email)
                <div class="info-row">
                    <span class="info-label">ইমেইল:</span>
                    <span class="info-value">{{ $order->email }}</span>
                </div>
                @endif
                <div class="info-row">
                    <span class="info-label">ডেলিভারি ঠিকানা:</span>
                    <span class="info-value" style="max-width: 280px;">{{ $order->address }}</span>
                </div>
                @if($order->city)
                <div class="info-row">
                    <span class="info-label">শহর / এরিয়া:</span>
                    <span class="info-value">{{ $order->city }}</span>
                </div>
                @endif
                @if($order->notes)
                <div class="info-row">
                    <span class="info-label">অর্ডার নোট:</span>
                    <span class="info-value" style="color: #fbbf24;">{{ $order->notes }}</span>
                </div>
                @endif
            </div>

            {{-- FRAUD & DELIVERY RISK REPORT --}}
            @php
                $fraudData = is_array($order->fraud_check_data) ? $order->fraud_check_data : null;
                $riskLevel = strtolower((string) ($order->fraud_risk_level ?? ($fraudData['risk_level'] ?? '')));
                $riskStyle = match($riskLevel) {
                    'high' => ['bg' => 'rgba(239, 68, 68, 0.16)', 'border' => 'rgba(239, 68, 68, 0.5)', 'badge' => '#ef4444', 'text' => '🔴 HIGH RISK — কল করে ও প্রয়োজনে অ্যাডভান্স নিয়ে কনফার্ম করুন'],
                    'medium' => ['bg' => 'rgba(245, 158, 11, 0.14)', 'border' => 'rgba(245, 158, 11, 0.45)', 'badge' => '#f59e0b', 'text' => '🟡 MEDIUM RISK — ডেলিভারির আগে ভালোভাবে যাচাই করুন'],
                    'low' => ['bg' => 'rgba(16, 185, 129, 0.14)', 'border' => 'rgba(16, 185, 129, 0.45)', 'badge' => '#10b981', 'text' => '🟢 LOW RISK (SAFE) — ভালো ডেলিভারি রেকর্ড'],
                    default => ['bg' => 'rgba(59, 130, 246, 0.14)', 'border' => 'rgba(59, 130, 246, 0.4)', 'badge' => '#3b82f6', 'text' => '🔵 NEW CUSTOMER — কোনো পূর্ববর্তী রিটার্ন রেকর্ড নেই'],
                };
                $fSummary = $fraudData['summary'] ?? [];
                $fCouriers = $fraudData['couriers'] ?? [];
                $fCategories = is_array($fSummary['fraud_categories'] ?? null) ? $fSummary['fraud_categories'] : [];
                $fVolumeText = trim(($fSummary['volume_range'] ?? '') . (!empty($fSummary['volume_band']) ? ' (' . ucfirst((string) $fSummary['volume_band']) . ')' : ''));
            @endphp
            @if($fraudData || $riskLevel !== '')
            <div class="card" style="background: {{ $riskStyle['bg'] }}; border: 1px solid {{ $riskStyle['border'] }};">
                <div class="card-header">
                    <span class="card-title" style="color: #f8fafc;">🛡️ কুরিয়ার ফ্রড ও ডেলিভারি রিস্ক রিপোর্ট</span>
                    <span style="display:inline-block; background: {{ $riskStyle['badge'] }}; color: #fff; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; text-transform: uppercase;">
                        {{ strtoupper($riskLevel ?: 'NEW') }}
                    </span>
                </div>
                <div style="font-size: 13px; color: #f1f5f9; font-weight: 600; margin-bottom: 12px;">
                    {{ $riskStyle['text'] }}
                </div>
                @php
                    $emailEnabledFlags = \App\Models\Setting::whereIn('key', [
                        'steadfast_enabled',
                        'pathao_enabled',
                        'redx_enabled',
                    ])->pluck('value', 'key')->toArray();
                    $apiWarnings = [];
                    foreach (['steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'redx' => 'RedX'] as $wk => $wl) {
                        if (($emailEnabledFlags[$wk . '_enabled'] ?? '0') !== '1') {
                            continue;
                        }
                        $wErr = $fCouriers[$wk]['error'] ?? null;
                        if (is_string($wErr) && $wErr !== '' && !str_contains(strtolower($wErr), 'not configured')) {
                            $apiWarnings[] = "{$wl}: {$wErr}";
                        }
                    }
                @endphp
                @if(!empty($apiWarnings))
                <div style="font-size: 12px; color: #fca5a5; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.3); border-radius: 6px; padding: 6px 10px; margin-bottom: 10px;">
                    ⚠️ API সতর্কতা: {{ implode(' | ', $apiWarnings) }}
                </div>
                @endif
                <div class="info-row">
                    <span class="info-label">ডেলিভারি সাকসেস রেট:</span>
                    <span class="info-value">{{ isset($fSummary['success_rate']) && $fSummary['success_rate'] !== null ? number_format((float) $fSummary['success_rate'], 1) . '%' : 'N/A' }}</span>
                </div>
                @if(isset($fSummary['return_rate']) && $fSummary['return_rate'] !== null)
                <div class="info-row">
                    <span class="info-label">রিটার্ন / বাতিল রেট:</span>
                    <span class="info-value" style="color:#f87171;">{{ number_format((float) $fSummary['return_rate'], 1) . '%' }}</span>
                </div>
                @endif
                @if($fVolumeText !== '')
                <div class="info-row">
                    <span class="info-label">Steadfast ভলিউম:</span>
                    <span class="info-value">{{ $fVolumeText }}</span>
                </div>
                @endif
                @if((int) ($fSummary['total_parcels'] ?? 0) > 0)
                <div class="info-row">
                    <span class="info-label">মোট পার্সেল / ডেলিভারড / বাতিল:</span>
                    <span class="info-value">
                        {{ (int) ($fSummary['total_parcels'] ?? 0) }} /
                        <span style="color:#34d399;">{{ (int) ($fSummary['total_delivered'] ?? 0) }}</span> /
                        <span style="color:#f87171;">{{ (int) ($fSummary['total_cancelled'] ?? 0) }}</span>
                    </span>
                </div>
                @endif
                @if((int) ($fSummary['fraud_reports'] ?? 0) > 0)
                <div class="info-row">
                    <span class="info-label" style="color:#fca5a5;">ফ্রড রিপোর্ট সংখ্যা:</span>
                    <span class="info-value" style="color:#f87171; font-weight:800;">⚠️ {{ (int) $fSummary['fraud_reports'] }} টি রিপোর্ট</span>
                </div>
                @endif
                @if(!empty($fCategories))
                <div style="margin: 8px 0 6px;">
                    @foreach($fCategories as $catKey => $catCount)
                        @if((int) $catCount > 0)
                            <span style="display:inline-block; margin: 2px 4px 2px 0; font-size:11px; padding:2px 8px; border-radius:999px; background:rgba(239,68,68,0.18); color:#fca5a5; border:1px solid rgba(239,68,68,0.38);">
                                {{ ucwords(str_replace('_', ' ', (string) $catKey)) }}: {{ (int) $catCount }}
                            </span>
                        @endif
                    @endforeach
                </div>
                @endif
                @if(!empty($fCouriers))
                <table style="margin-top: 10px;">
                    <thead>
                        <tr>
                            <th>কুরিয়ার</th>
                            <th class="text-right">মোট</th>
                            <th class="text-right">ডেলিভারড</th>
                            <th class="text-right">বাতিল</th>
                            <th class="text-right">সাকসেস</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(['steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'redx' => 'RedX', 'store_history' => 'Store History'] as $cKey => $cLabel)
                            @php
                                $cRow = $fCouriers[$cKey] ?? null;
                                $cFromAggregator = $cRow && ($cRow['source'] ?? '') === 'External Aggregator API' && !empty($cRow['available']) && ((int) ($cRow['total_parcels'] ?? 0) > 0 || ($cRow['success_rate'] ?? null) !== null);
                                $cVisible = $cRow && ($cKey === 'store_history' || ($emailEnabledFlags[$cKey . '_enabled'] ?? '0') === '1' || $cFromAggregator);
                                $cHasCounts = $cRow ? (!isset($cRow['has_exact_counts']) ? ((int) ($cRow['total_parcels'] ?? 0) > 0) : !empty($cRow['has_exact_counts'])) : false;
                            @endphp
                            @if($cVisible)
                            <tr>
                                <td style="font-weight: 600;">{{ $cLabel }}</td>
                                <td class="text-right">
                                    @if(!empty($cRow['available']))
                                        @if($cHasCounts)
                                            {{ (int) ($cRow['total_parcels'] ?? 0) }}
                                        @else
                                            {{ $cRow['volume_range'] ?? (!empty($cRow['volume_band']) ? ucfirst((string) $cRow['volume_band']) : '—') }}
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-right" style="color:#34d399;">{{ (!empty($cRow['available']) && $cHasCounts) ? (int) ($cRow['total_delivered'] ?? 0) : '—' }}</td>
                                <td class="text-right" style="color:#f87171;">{{ (!empty($cRow['available']) && $cHasCounts) ? (int) ($cRow['total_cancelled'] ?? 0) : '—' }}</td>
                                <td class="text-right">
                                    @if(!empty($cRow['available']) && isset($cRow['success_rate']) && $cRow['success_rate'] !== null)
                                        {{ number_format((float) $cRow['success_rate'], 0) }}%
                                    @else
                                        <span style="color:#94a3b8; font-size:11px;">N/A</span>
                                    @endif
                                </td>
                            </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
                @endif
            </div>
            @endif

            {{-- ORDER ITEMS TABLE --}}
            <div class="card">
                <div class="card-header">
                    <span class="card-title">অর্ডারকৃত পণ্য তালিকা ({{ $order->items->count() }} টি আইটেম)</span>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>পণ্য</th>
                            <th class="text-right">পরিমাণ</th>
                            <th class="text-right">মূল্য</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->items as $item)
                            <tr>
                                <td>
                                    <div style="font-weight: 700; color: #f8fafc;">{{ $item->product_name }}</div>
                                    <div style="font-size: 12px; color: #94a3b8;">৳{{ number_format($item->price, 0) }}</div>
                                    @if($item->resolved_share_url)
                                        <div style="margin-top: 4px; font-size: 12px;">
                                            <a href="{{ $item->resolved_share_url }}" style="color: #38bdf8; text-decoration: underline;">🔗 আইটেম / কাস্টম লিংক দেখুন ↗</a>
                                        </div>
                                    @endif
                                </td>
                                <td class="text-right" style="font-weight: 700;">{{ $item->quantity }}</td>
                                <td class="text-right" style="font-weight: 700; color: #f8fafc;">৳{{ number_format($item->price * $item->quantity, 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #334155;">
                    <div class="info-row">
                        <span class="info-label">সাবটোটাল:</span>
                        <span class="info-value">৳{{ number_format($order->subtotal, 0) }}</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">ডেলিভারি চার্জ:</span>
                        <span class="info-value">
                            {{ $order->shipping == 0 ? 'ফ্রি ডেলিভারি' : '৳' . number_format($order->shipping, 0) }}
                        </span>
                    </div>
                    <div class="info-row" style="font-size: 17px; font-weight: 800; color: #38bdf8; padding-top: 10px; margin-top: 6px; border-top: 1px solid #1e293b;">
                        <span style="color: #38bdf8;">মোট আদায়যোগ্য (Grand Total COD):</span>
                        <span style="color: #38bdf8;">৳{{ number_format($order->total, 0) }}</span>
                    </div>
                </div>
            </div>

            {{-- ACTION BUTTON --}}
            <a href="{{ url('/admin/orders/' . $order->id) }}" class="btn-admin">
                🔗 অ্যাডমিন প্যানেলে অর্ডার দেখুন ও প্রসেস করুন →
            </a>
        </div>

        {{-- FOOTER --}}
        <div class="footer">
            স্বয়ংক্রিয় অ্যাডমিন অ্যালার্ট &bull; <strong>{{ $brand['siteName'] }}</strong><br>
            প্রেরণের সময়: {{ now()->format('d M, Y - h:i:s A') }}
        </div>
    </div>
</body>
</html>
