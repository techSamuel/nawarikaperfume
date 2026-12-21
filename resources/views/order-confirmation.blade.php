@extends('layouts.app')
@section('title', 'Order Confirmed')
@section('meta_robots', 'noindex, nofollow')

@section('content')
<div class="container confirmation-page">
    <div class="confirmation-icon">✓</div>
    <h1>Order Confirmed!</h1>
    <p class="order-number">Order #{{ $order->order_number }}</p>
    <p style="color:var(--text-secondary); margin-bottom:40px; max-width:500px; margin-left:auto; margin-right:auto;">
        Thank you for your order! Your order has been placed successfully and will be delivered to your doorstep. Pay <strong>৳{{ number_format($order->total, 2) }}</strong> upon delivery.
    </p>

    <div class="order-detail-card">
        <div class="form-card" style="margin-bottom:20px;">
            <h2>Order Details</h2>
            <div class="product-meta">
                <div class="product-meta-item">
                    <span>Order Number</span>
                    <span>{{ $order->order_number }}</span>
                </div>
                <div class="product-meta-item">
                    <span>Date</span>
                    <span>{{ $order->created_at->format('M d, Y h:i A') }}</span>
                </div>
                <div class="product-meta-item">
                    <span>Status</span>
                    <span><span class="badge badge-warning">{{ ucfirst($order->status) }}</span></span>
                </div>
                <div class="product-meta-item">
                    <span>Payment</span>
                    <span style="color:var(--success);">Cash on Delivery</span>
                </div>
            </div>
        </div>

        <div class="form-card" style="margin-bottom:20px;">
            <h2>Items Ordered</h2>
            @foreach($order->items as $item)
                <div style="display:flex; justify-content:space-between; padding:12px 0; border-bottom:1px solid var(--border-color);">
                    <div>
                        <div style="font-weight:600;">{{ $item->product_name }}</div>
                        <div style="font-size:0.8rem; color:var(--text-muted);">Qty: {{ $item->quantity }} × ৳{{ number_format($item->price, 2) }}</div>
                    </div>
                    <div style="font-weight:600;">৳{{ number_format($item->price * $item->quantity, 2) }}</div>
                </div>
            @endforeach

            <div style="margin-top:16px;">
                <div class="cart-summary-row">
                    <span>Subtotal</span>
                    <span>৳{{ number_format($order->subtotal, 2) }}</span>
                </div>
                <div class="cart-summary-row">
                    <span>Shipping</span>
                    <span>{{ $order->shipping == 0 ? 'Free' : '৳' . number_format($order->shipping, 2) }}</span>
                </div>
                <div class="cart-summary-row total">
                    <span>Total (COD)</span>
                    <span>৳{{ number_format($order->total, 2) }}</span>
                </div>
            </div>
        </div>

        <div class="form-card" style="margin-bottom:20px;">
            <h2>Delivery Address</h2>
            <p style="color:var(--text-secondary); line-height:1.8;">
                {{ $order->name }}<br>
                {{ $order->phone }}<br>
                {{ $order->address }}<br>
                {{ $order->city }}{{ $order->state ? ', ' . $order->state : '' }}{{ $order->zip ? ' - ' . $order->zip : '' }}
            </p>
        </div>

        <div class="form-card">
            <h2>What Happens Next / পরবর্তী ধাপ</h2>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px; margin-top:12px; text-align:left;">
                <div style="padding:12px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                    <div style="font-weight:800; font-size:0.86rem; color:var(--accent-primary);">1. Confirmation Call</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px;">আমাদের প্রতিনিধি কল করে আপনার অর্ডার কনফার্ম করবেন। অনুগ্রহ করে ফোন রিসিভ করুন।</div>
                </div>
                <div style="padding:12px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                    <div style="font-weight:800; font-size:0.86rem; color:#60a5fa;">2. Express Dispatch</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px;">কনফার্ম হওয়ার পর দ্রুত কুরিয়ারে পাঠানো হবে (ঢাকায় ১–৩ দিন, বাইরে ২–৫ দিন)।</div>
                </div>
                <div style="padding:12px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                    <div style="font-weight:800; font-size:0.86rem; color:#34d399;">3. Check &amp; Pay (COD)</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px;">পণ্য হাতে পেয়ে দেখে তারপর ৳{{ number_format($order->total, 0) }} পরিশোধ করুন।</div>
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
        <a href="{{ route('order.track.page', ['query' => $order->order_number]) }}" class="btn btn-outline">📦 Track Order</a>
        @if(strlen($confWaDigits) >= 10)
            <a href="https://wa.me/{{ $confWaDigits }}?text={{ rawurlencode('Assalamu Alaikum! I just placed order #' . $order->order_number . ' (' . $order->phone . ').') }}"
               target="_blank" rel="noopener" class="btn btn-chat-wa">
                💬 WhatsApp Support
            </a>
        @endif
        @auth
            <a href="{{ route('account.orders') }}" class="btn btn-outline">View My Orders</a>
        @endauth
        <a href="{{ route('shop') }}" class="btn btn-primary">Continue Shopping →</a>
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
        })();
    }
</script>
@endpush
