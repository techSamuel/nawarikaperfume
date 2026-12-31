@extends('layouts.app')
@section('title', __('messages.order_confirmed'))
@section('meta_robots', 'noindex, nofollow')

@section('content')
<div class="container confirmation-page">
    <div class="confirmation-icon">✓</div>
    <h1>{{ __('messages.order_confirmed') }}</h1>
    <p class="order-number">{{ __('messages.order_word') }} #{{ $order->order_number }}</p>
    <p style="color:var(--text-secondary); margin-bottom:40px; max-width:500px; margin-left:auto; margin-right:auto;">
        {!! __('messages.order_confirmed_thanks', ['amount' => '৳' . number_format($order->total, 2)]) !!}
    </p>

    <div class="order-detail-card">
        <div class="form-card" style="margin-bottom:20px;">
            <h2>{{ __('messages.order_details') }}</h2>
            <div class="product-meta">
                <div class="product-meta-item">
                    <span>{{ __('messages.order_number') }}</span>
                    <span>{{ $order->order_number }}</span>
                </div>
                <div class="product-meta-item">
                    <span>{{ __('messages.date') }}</span>
                    <span>{{ $order->created_at->format('M d, Y h:i A') }}</span>
                </div>
                <div class="product-meta-item">
                    <span>{{ __('messages.status') }}</span>
                    <span><span class="badge badge-warning">{{ __('messages.status_' . $order->status) }}</span></span>
                </div>
                <div class="product-meta-item">
                    <span>{{ __('messages.payment') }}</span>
                    <span style="color:var(--success);">{{ __('messages.cash_on_delivery') }}</span>
                </div>
            </div>
        </div>

        <div class="form-card" style="margin-bottom:20px;">
            <h2>{{ __('messages.items_ordered') }}</h2>
            @foreach($order->items as $item)
                <div style="display:flex; justify-content:space-between; padding:12px 0; border-bottom:1px solid var(--border-color);">
                    <div>
                        <div style="font-weight:600;">{{ $item->product_name }}</div>
                        @if($item->resolved_bottle_type)
                            <div style="margin:4px 0;">
                                <span class="bottle-type-badge {{ $item->resolved_bottle_type === 'roll_on' ? 'is-roll-on' : 'is-spray' }}">
                                    {{ $item->resolved_bottle_type === 'roll_on' ? '🫧 ' . __('messages.bottle_type_roll_on') : '💨 ' . __('messages.bottle_type_spray') }}
                                </span>
                            </div>
                        @endif
                        <div style="font-size:0.8rem; color:var(--text-muted);">{{ __('messages.qty_short') }} {{ $item->quantity }} × ৳{{ number_format($item->price, 2) }}</div>
                        @if($item->resolved_share_url)
                            <div style="margin-top:5px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <a href="{{ $item->resolved_share_url }}" target="_blank" rel="noopener" style="font-size:0.74rem; font-weight:700; color:var(--accent-primary); text-decoration:none;">
                                    🔗 {{ __('messages.offers_view_details') }} ↗
                                </a>
                                <button type="button" onclick="navigator.clipboard?.writeText(@js($item->resolved_share_url)); this.textContent='✓ {{ __('messages.offers_copied') }}'; setTimeout(() => this.textContent='📋 {{ __('messages.offers_copy_share_link') }}', 1500);" style="background:none; border:1px solid var(--border-color); color:var(--text-secondary); border-radius:999px; padding:1px 8px; font-size:0.7rem; font-weight:700; cursor:pointer;">📋 {{ __('messages.offers_copy_share_link') }}</button>
                            </div>
                        @endif
                    </div>
                    <div style="font-weight:600;">৳{{ number_format($item->price * $item->quantity, 2) }}</div>
                </div>
            @endforeach

            <div style="margin-top:16px;">
                <div class="cart-summary-row">
                    <span>{{ __('messages.subtotal') }}</span>
                    <span>৳{{ number_format($order->subtotal, 2) }}</span>
                </div>
                @if((float) ($order->discount ?? 0) > 0)
                    <div class="cart-summary-row" style="color: #34d399; font-weight: 700;">
                        <span>{{ __('messages.discount') }}{{ $order->coupon_code ? ' (' . $order->coupon_code . ')' : '' }}</span>
                        <span>-৳{{ number_format((float) $order->discount, 2) }}</span>
                    </div>
                @endif
                <div class="cart-summary-row">
                    <span>{{ __('messages.shipping') }}</span>
                    <span>{{ $order->shipping == 0 ? __('messages.free') : '৳' . number_format($order->shipping, 2) }}</span>
                </div>
                <div class="cart-summary-row total">
                    <span>{{ __('messages.total_cod') }}</span>
                    <span>৳{{ number_format($order->total, 2) }}</span>
                </div>
            </div>
        </div>

        <div class="form-card" style="margin-bottom:20px;">
            <h2>{{ __('messages.delivery_address') }}</h2>
            <p style="color:var(--text-secondary); line-height:1.8;">
                {{ $order->name }}<br>
                {{ $order->phone }}<br>
                {{ $order->address }}<br>
                {{ $order->city }}{{ $order->state ? ', ' . $order->state : '' }}{{ $order->zip ? ' - ' . $order->zip : '' }}
            </p>
        </div>

        @if(isset($postUpsellProducts) && $postUpsellProducts->count() > 0)
        <div class="form-card" id="postOrderUpsellCard" style="margin-bottom:20px; border:1px solid rgba(16,185,129,0.4); background:linear-gradient(135deg, rgba(16,185,129,0.08), rgba(168,85,247,0.06));">
            <div style="display:inline-flex; align-items:center; gap:6px; font-size:0.74rem; font-weight:800; padding:4px 10px; border-radius:999px; background:rgba(16,185,129,0.16); color:#34d399; margin-bottom:10px;">
                {{ __('messages.post_upsell_badge') }}
            </div>
            <h2 style="margin-bottom:4px;">{{ __('messages.post_upsell_title') }}</h2>
            <p style="font-size:0.84rem; color:var(--text-secondary); margin:0 0 14px;">{{ __('messages.post_upsell_sub') }}</p>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
                @foreach($postUpsellProducts as $up)
                    <div style="display:flex; align-items:center; gap:12px; padding:10px; border-radius:10px; background:var(--bg-card); border:1px solid var(--border-color); text-align:left;">
                        <div style="width:52px; height:52px; border-radius:8px; overflow:hidden; background:var(--bg-secondary); flex-shrink:0; display:flex; align-items:center; justify-content:center;">
                            @if($up->image)
                                <img src="{{ asset('uploads/' . $up->image) }}" alt="{{ $up->name }}" width="52" height="52" style="width:100%; height:100%; object-fit:cover;">
                            @else
                                🧴
                            @endif
                        </div>
                        <div style="flex:1; min-width:0;">
                            <div style="font-size:0.84rem; font-weight:700; color:var(--text-primary); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $up->translated_name }}</div>
                            <div style="font-size:0.82rem; font-weight:800; color:var(--accent-primary); margin:2px 0 6px;">৳{{ number_format((float) $up->display_price, 0) }} <span style="font-size:0.7rem; color:#34d399; font-weight:600;">+ ৳0 {{ __('messages.shipping') }}</span></div>
                            <form action="{{ route('order.add-upsell', $order->order_number) }}" method="POST" style="margin:0;">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $up->id }}">
                                <button type="submit" class="btn btn-primary btn-sm" style="padding:5px 12px; font-size:0.76rem; font-weight:700;">{{ __('messages.post_upsell_btn') }}</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        <div class="form-card">
            <h2>{{ __('messages.what_happens_next') }}</h2>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px; margin-top:12px; text-align:left;">
                <div style="padding:12px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                    <div style="font-weight:800; font-size:0.86rem; color:var(--accent-primary);">{{ __('messages.next_step_1_title') }}</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px;">{{ __('messages.next_step_1_desc') }}</div>
                </div>
                <div style="padding:12px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                    <div style="font-weight:800; font-size:0.86rem; color:#60a5fa;">{{ __('messages.next_step_2_title') }}</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px;">{{ __('messages.next_step_2_desc') }}</div>
                </div>
                <div style="padding:12px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                    <div style="font-weight:800; font-size:0.86rem; color:#34d399;">{{ __('messages.next_step_3_title') }}</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px;">{{ __('messages.next_step_3_desc', ['amount' => '৳' . number_format($order->total, 0)]) }}</div>
                </div>
            </div>
        </div>
    </div>

    @php
        $confWaRaw = trim((string) ($settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '')));
        $confWaDigits = preg_replace('/[^0-9]/', '', $confWaRaw);
        if (strlen($confWaDigits) === 11 && str_starts_with($confWaDigits, '01')) {
            $confWaDigits = '88' . $confWaDigits;
        }
    @endphp
    <div style="margin-top:32px; display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
        <a href="{{ route('order.track.page', ['query' => $order->order_number]) }}" class="btn btn-outline">📦 {{ __('messages.track_order') }}</a>
        @if(strlen($confWaDigits) >= 10)
            <a href="https://wa.me/{{ $confWaDigits }}?text={{ rawurlencode('Assalamu Alaikum! I just placed order #' . $order->order_number . ' (' . $order->phone . ').') }}"
               target="_blank" rel="noopener" class="btn btn-chat-wa">
                {{ __('messages.whatsapp_support') }}
            </a>
        @endif
        @auth
            <a href="{{ route('account.orders') }}" class="btn btn-outline">{{ __('messages.view_my_orders') }}</a>
        @endauth
        <a href="{{ route('shop') }}" class="btn btn-primary">{{ __('messages.continue_shopping') }} →</a>
    </div>
</div>
@endsection

@push('scripts')
@php
    $order->loadMissing('items.product.category');
    $confirmContents = $order->items->map(fn($item) => [
        'id' => $item->product_id ? (string) $item->product_id : ('custom_combo_' . $item->id),
        'quantity' => (int) $item->quantity,
        'item_price' => (float) $item->price,
    ])->values()->toArray();
    $confirmContentIds = array_column($confirmContents, 'id');
    $confirmNumItems = (int) $order->items->sum('quantity');
    $confirmContentName = mb_substr($order->items->pluck('product_name')->filter()->implode(', '), 0, 250);
    $confirmCategory = $order->items->first()?->product?->category?->name;

    // Build order-specific SHA-256 Advanced Matching payload for maximum Browser Purchase EMQ
    $orderAdvancedMatching = array_filter(array_merge(
        ['country' => hash('sha256', 'bd')],
        \App\Jobs\SendFacebookCapiEvent::buildHashedCustomerData([
            'email' => $order->email,
            'phone' => $order->phone,
            'name' => $order->name,
            'city' => $order->city,
            'state' => $order->state,
            'zip' => $order->zip,
            'address' => $order->address,
        ]),
        [
            'external_id' => \App\Jobs\SendFacebookCapiEvent::hashExternalId(
                $order->external_id ?: ($order->user_id ? ('user_' . $order->user_id) : null)
            ),
        ]
    ));

    $purchaseTriggerMode = $settings['meta_purchase_trigger_mode'] ?? 'confirm_only';
    $isHighRiskOrder = strtolower((string) $order->fraud_risk_level) === 'high';
    $shouldFirePixelPurchase = $order->capi_purchase_sent_at !== null
        || in_array($order->status, ['confirm', 'shipped', 'delivered'], true)
        || ($purchaseTriggerMode === 'all_checkout')
        || ($purchaseTriggerMode === 'smart_checkout' && !$isHighRiskOrder);
@endphp
<script>
    if (typeof fbq === 'function') {
        @if(!empty($settings['fb_pixel_id']) && !empty($orderAdvancedMatching))
            // Re-init Pixel with order customer hashes so Browser Purchase carries maximum Advanced Matching
            window.__metaMatchData = Object.assign({}, window.__metaMatchData || {}, {!! json_encode($orderAdvancedMatching) !!});
            fbq('init', '{{ $settings['fb_pixel_id'] }}', window.__metaMatchData);
        @endif

        (function() {
            const orderKey = 'meta_order_tracked_{{ $order->order_number }}';
            let alreadyTracked = false;
            try {
                alreadyTracked = sessionStorage.getItem(orderKey) === '1';
                sessionStorage.setItem(orderKey, '1');
            } catch (e) {}

            const payload = {
                value: {{ (float) $order->total }},
                currency: 'BDT',
                content_ids: {!! json_encode($confirmContentIds) !!},
                contents: {!! json_encode($confirmContents) !!},
                content_type: 'product',
                @if($confirmContentName !== '')
                content_name: {!! json_encode($confirmContentName) !!},
                @endif
                @if(!empty($confirmCategory))
                content_category: {!! json_encode($confirmCategory) !!},
                @endif
                delivery_category: 'home_delivery',
                num_items: {{ $confirmNumItems }},
                order_id: '{{ $order->order_number }}'
            };

            if (!alreadyTracked) {
                @if($shouldFirePixelPurchase)
                    fbq('track', 'Purchase', payload, { eventID: '{{ $order->order_number }}' });
                @else
                    // Purchase is held pending manual admin confirmation (strict confirm_only or high-risk order)
                    fbq('trackCustom', 'OrderSubmitted', payload, { eventID: '{{ $order->order_number }}' });
                @endif
            }
            @if(session('post_upsell_purchase'))
                @php $upsellMeta = session('post_upsell_purchase'); @endphp
                const upsellKey = 'meta_upsell_tracked_' + @json($upsellMeta['event_id']);
                let upsellAlready = false;
                try {
                    upsellAlready = sessionStorage.getItem(upsellKey) === '1';
                    sessionStorage.setItem(upsellKey, '1');
                } catch (e) {}
                if (!upsellAlready) {
                    const upsellPayload = {
                        value: {{ (float) $upsellMeta['value'] }},
                        currency: 'BDT',
                        content_ids: [@json((string) $upsellMeta['product_id'])],
                        contents: [{ id: @json((string) $upsellMeta['product_id']), quantity: 1, item_price: {{ (float) $upsellMeta['value'] }} }],
                        content_type: 'product',
                        content_name: @json($upsellMeta['product_name']),
                        delivery_category: 'home_delivery',
                        num_items: 1,
                        order_id: @json($upsellMeta['order_id'])
                    };
                    @if(!empty($upsellMeta['category']))
                    upsellPayload.content_category = @json($upsellMeta['category']);
                    @endif
                    fbq('track', 'Purchase', upsellPayload, { eventID: @json($upsellMeta['event_id']) });
                }
            @endif
        })();
    }

    if (typeof gtag === 'function') {
        (function() {
            const gaKey = 'ga_order_tracked_{{ $order->order_number }}';
            let gaAlready = false;
            try {
                gaAlready = sessionStorage.getItem(gaKey) === '1';
                sessionStorage.setItem(gaKey, '1');
            } catch (e) {}
            if (gaAlready) return;

            const gaItems = {!! json_encode($order->items->map(fn($item) => [
                'item_id' => $item->product_id ? (string) $item->product_id : ('custom_combo_' . $item->id),
                'item_name' => $item->product_name,
                'price' => (float) $item->price,
                'quantity' => (int) $item->quantity,
            ])->values()->all()) !!};

            gtag('event', 'purchase', {
                transaction_id: '{{ $order->order_number }}',
                value: {{ (float) $order->total }},
                shipping: {{ (float) $order->shipping }},
                currency: 'BDT',
                items: gaItems
            });

            @php
                $gAdsId = trim((string) ($settings['google_ads_id'] ?? ''));
                $gAdsLabel = trim((string) ($settings['google_ads_purchase_label'] ?? ''));
            @endphp
            @if($gAdsId !== '' && $gAdsLabel !== '')
            gtag('event', 'conversion', {
                send_to: '{{ e($gAdsId) }}/{{ e($gAdsLabel) }}',
                value: {{ (float) $order->total }},
                currency: 'BDT',
                transaction_id: '{{ $order->order_number }}'
            });
            @endif
        })();
    }
</script>
@endpush
