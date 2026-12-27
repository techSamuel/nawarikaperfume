@extends('admin.layouts.app')
@section('title', 'Order ' . $order->order_number)
@section('page_title', 'Order ' . $order->order_number)
@section('header_actions')
    <div style="display:flex; gap:10px; align-items:center;">
        <a href="{{ route('admin.orders.index') }}" class="btn btn-outline btn-sm">← Back to Orders</a>
        <button type="button" onclick="document.getElementById('editOrderModal').style.display = 'flex';" class="btn btn-primary btn-sm">
            ✏️ Edit Order
        </button>
        <form action="{{ route('admin.orders.destroy', $order) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete Order #{{ $order->order_number }}? This action cannot be undone.');" style="display:inline;">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm" style="background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); padding: 8px 16px; font-weight:600;">
                🗑️ Delete Order
            </button>
        </form>
    </div>
@endsection

@section('content')
{{-- EDIT ORDER MODAL --}}
<div id="editOrderModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.75); z-index:9999; align-items:center; justify-content:center; padding:16px; overflow-y:auto;">
    <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; max-width:620px; width:100%; max-height:90vh; overflow-y:auto; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid var(--border-color); padding-bottom:12px;">
            <h3 style="margin:0; font-size:1.15rem; color:var(--text-primary);">✏️ Edit Order #{{ $order->order_number }}</h3>
            <button type="button" onclick="document.getElementById('editOrderModal').style.display = 'none';" style="background:none; border:none; color:var(--text-muted); font-size:1.3rem; cursor:pointer;">&times;</button>
        </div>
        <p style="color:var(--text-secondary); font-size:0.85rem; margin-bottom:16px;">
            Update customer info, address, delivery charge, or status. The customer will automatically receive an email detailing any changes made.
        </p>

        <form action="{{ route('admin.orders.update', $order) }}" method="POST">
            @csrf
            @method('PUT')

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Recipient Name <span style="color:#ef4444;">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $order->name) }}" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Phone Number <span style="color:#ef4444;">*</span></label>
                    <input type="text" name="phone" value="{{ old('phone', $order->phone) }}" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Customer Email</label>
                    <input type="email" name="email" value="{{ old('email', $order->email) }}" placeholder="Optional (for notifications)" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">City / Area</label>
                    <input type="text" name="city" value="{{ old('city', $order->city) }}" placeholder="e.g. Dhaka, Chittagong" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Delivery Address <span style="color:#ef4444;">*</span></label>
                <textarea name="address" rows="2" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">{{ old('address', $order->address) }}</textarea>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Order Status <span style="color:#ef4444;">*</span></label>
                    <select name="status" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">
                        <option value="pending" {{ old('status', $order->status) === 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="processing" {{ old('status', $order->status) === 'processing' ? 'selected' : '' }}>Processing</option>
                        <option value="confirm" {{ old('status', $order->status) === 'confirm' ? 'selected' : '' }}>Confirm</option>
                        <option value="shipped" {{ old('status', $order->status) === 'shipped' ? 'selected' : '' }}>Shipped</option>
                        <option value="delivered" {{ old('status', $order->status) === 'delivered' ? 'selected' : '' }}>Delivered</option>
                        <option value="cancelled" {{ old('status', $order->status) === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Shipping Charge (৳) <span style="color:#ef4444;">*</span></label>
                    <input type="number" step="0.01" min="0" name="shipping" value="{{ old('shipping', $order->shipping) }}" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:20px;">
                <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Order Notes</label>
                <textarea name="notes" rows="2" placeholder="Special customer instructions..." class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:white; border-radius:6px;">{{ old('notes', $order->notes) }}</textarea>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px; border-top:1px solid var(--border-color); padding-top:14px;">
                <button type="button" onclick="document.getElementById('editOrderModal').style.display = 'none';" class="btn btn-outline btn-sm">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="font-weight:700;">💾 Save Changes & Notify</button>
            </div>
        </form>
    </div>
</div>
{{-- STATUS UPDATE --}}
<div class="admin-card" style="margin-bottom:24px;">
    <div class="admin-card-body" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;">
        <div style="display:flex; align-items:center; gap:16px;">
            <span style="font-weight:600;">Status:</span>
            <span class="badge {{ $order->status_badge }}" style="font-size:0.85rem; padding:6px 16px;">{{ ucfirst($order->status) }}</span>
        </div>
        <form action="{{ route('admin.orders.update-status', $order) }}" method="POST" class="status-select">
            @csrf @method('PATCH')
            <select name="status">
                <option value="pending" {{ $order->status === 'pending' ? 'selected' : '' }}>Pending</option>
                <option value="processing" {{ $order->status === 'processing' ? 'selected' : '' }}>Processing</option>
                <option value="confirm" {{ $order->status === 'confirm' ? 'selected' : '' }}>Confirm</option>
                <option value="shipped" {{ $order->status === 'shipped' ? 'selected' : '' }}>Shipped</option>
                <option value="delivered" {{ $order->status === 'delivered' ? 'selected' : '' }}>Delivered</option>
                <option value="cancelled" {{ $order->status === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Update Status</button>
        </form>
    </div>
</div>

<div class="order-detail-grid">
    {{-- ORDER INFO --}}
    <div class="order-info-card">
        <h3>Order Information</h3>
        @php $srcMeta = $order->order_source_meta; @endphp
        <div class="order-info-row"><span>Order Number</span><span>{{ $order->order_number }}</span></div>
        <div class="order-info-row">
            <span>Order Channel</span>
            <span style="display:inline-flex; align-items:center; gap:4px; padding:2px 10px; border-radius:999px; font-size:0.78rem; font-weight:700; background:{{ $srcMeta['bg'] }}; color:{{ $srcMeta['color'] }}; border:1px solid {{ $srcMeta['border'] }};">
                {{ $srcMeta['icon'] }} {{ $srcMeta['label'] }}
            </span>
        </div>
        <div class="order-info-row"><span>Date</span><span>{{ $order->created_at->format('M d, Y h:i A') }}</span></div>
        <div class="order-info-row"><span>Payment</span><span style="color:var(--success);">Cash on Delivery</span></div>
        <div class="order-info-row"><span>Subtotal</span><span>৳{{ number_format($order->subtotal, 2) }}</span></div>
        @if((float) ($order->discount ?? 0) > 0)
            <div class="order-info-row" style="color:#34d399; font-weight:600;">
                <span>Discount{{ $order->coupon_code ? ' (' . $order->coupon_code . ')' : '' }}</span>
                <span>-৳{{ number_format((float) $order->discount, 2) }}</span>
            </div>
        @endif
        <div class="order-info-row"><span>Shipping</span><span>{{ $order->shipping == 0 ? 'Free' : '৳' . number_format($order->shipping, 2) }}</span></div>
        <div class="order-info-row" style="font-size:1.05rem; font-weight:700; padding-top:12px; border-top:1px solid var(--border-color); margin-top:8px;">
            <span>Total</span><span>৳{{ number_format($order->total, 2) }}</span>
        </div>
    </div>

    {{-- CUSTOMER INFO --}}
    <div class="order-info-card">
        <h3>Customer Details</h3>
        <div class="order-info-row"><span>Name</span><span>{{ $order->name }}</span></div>
        <div class="order-info-row"><span>Email</span><span>{{ $order->email }}</span></div>
        <div class="order-info-row"><span>Phone</span><span>{{ $order->phone }}</span></div>
        <div class="order-info-row"><span>Address</span><span style="text-align:right; max-width:200px;">{{ $order->address }}</span></div>
        <div class="order-info-row"><span>City</span><span>{{ $order->city }}</span></div>
        @if($order->state)
            <div class="order-info-row"><span>State</span><span>{{ $order->state }}</span></div>
        @endif
        @if($order->zip)
            <div class="order-info-row"><span>ZIP</span><span>{{ $order->zip }}</span></div>
        @endif
        @if($order->notes)
            <div style="margin-top:12px; padding-top:12px; border-top:1px solid var(--border-color);">
                <span style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">Notes</span>
                <p style="margin-top:6px; color:var(--text-secondary); font-size:0.9rem;">{{ $order->notes }}</p>
            </div>
        @endif
        @php
            $custDigits = preg_replace('/[^0-9]/', '', (string) $order->phone);
            if (strlen($custDigits) === 11 && str_starts_with($custDigits, '01')) {
                $custDigits = '88' . $custDigits;
            }
            $firstOrderedProduct = $order->items->first(fn($it) => $it->product && $it->product->slug)?->product;
            $reviewTargetUrl = $firstOrderedProduct
                ? route('product.show', $firstOrderedProduct->slug) . '#tab-reviews'
                : route('shop');
            $waReviewMsg = "আসসালামু আলাইকুম {$order->name} ভাই/আপু! 🌸\nNawarika থেকে অর্ডার (#{$order->order_number}) নেওয়ার জন্য অসংখ্য ধন্যবাদ। পারফিউমটি আপনার কেমন লেগেছে? মাত্র ৩০ সেকেন্ডে আপনার মূল্যবান মতামত/রিভিউ এখানে দিলে আমরা খুব খুশি হবো:\n{$reviewTargetUrl}";
        @endphp
        @if(strlen($custDigits) >= 10)
            <div style="margin-top:14px; padding-top:12px; border-top:1px solid var(--border-color); display:flex; gap:8px; flex-wrap:wrap;">
                <a href="https://wa.me/{{ $custDigits }}?text={{ rawurlencode($waReviewMsg) }}"
                   target="_blank" rel="noopener"
                   class="btn btn-sm {{ $order->status === 'delivered' ? 'btn-primary' : 'btn-outline' }}"
                   style="{{ $order->status === 'delivered' ? 'background:linear-gradient(135deg,#10b981,#059669); border:none; color:#fff; font-weight:700;' : 'border-color:rgba(16,185,129,0.45); color:#34d399; font-weight:600;' }}">
                    ⭐ Request Review on WhatsApp
                </a>
            </div>
        @endif
    </div>
</div>

@php
    $enabledCouriers = $enabledCouriers ?? ['steadfast' => false, 'pathao' => false, 'redx' => false];
    $hasDispatchCourier = !empty($enabledCouriers['steadfast']) || !empty($enabledCouriers['pathao']);
@endphp

<div class="order-detail-grid" style="margin-top: 24px;">
    {{-- COURIER DISPATCH & LIVE STATUS --}}
    <div class="order-info-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:12px;">
            <h3 style="margin:0;">🚚 Courier Dispatch & Tracking</h3>
            @if($order->courier_consignment_id)
                <form action="{{ route('admin.orders.sync-courier-status', $order) }}" method="POST" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm" style="font-size:0.75rem;">🔄 Sync Status</button>
                </form>
            @endif
        </div>

        @if($order->courier_consignment_id)
            <div class="order-info-row"><span>Provider</span><span class="badge badge-success">{{ ucfirst((string) $order->courier_provider) }}</span></div>
            <div class="order-info-row">
                <span>Consignment ID</span>
                <span style="font-family:monospace;">
                    @if($order->courier_merchant_url)
                        <a href="{{ $order->courier_merchant_url }}" target="_blank" rel="noopener" style="color:#6ee7b7; text-decoration:underline;" title="Open in {{ ucfirst((string) $order->courier_provider) }} Merchant Portal">{{ $order->courier_consignment_id }} ↗</a>
                    @else
                        {{ $order->courier_consignment_id }}
                    @endif
                </span>
            </div>
            @if($order->courier_tracking_code)
                <div class="order-info-row">
                    <span>Tracking Code</span>
                    <span style="font-family:monospace; display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                        @if($order->courier_tracking_url)
                            <a href="{{ $order->courier_tracking_url }}" target="_blank" rel="noopener" style="color:#6ee7b7; text-decoration:underline;">{{ $order->courier_tracking_code }} ↗</a>
                        @else
                            <span>{{ $order->courier_tracking_code }}</span>
                        @endif
                        <button type="button" onclick="navigator.clipboard.writeText('{{ $order->courier_tracking_code }}'); this.textContent='Copied'; setTimeout(()=>this.textContent='Copy', 1500);" class="btn btn-outline btn-sm" style="padding:1px 7px; font-size:0.68rem;">Copy</button>
                    </span>
                </div>
            @endif
            @php
                $courierStatusLabel = $order->courier_provider === 'steadfast'
                    ? \App\Services\SteadfastService::formatStatusLabel($order->courier_status)
                    : ($order->courier_status ?? 'Pending');
                $courierResp = is_array($order->courier_response) ? $order->courier_response : [];
                $latestTrackingMsg = $courierResp['latest_tracking_message'] ?? null;
                $trackingUpdates = is_array($courierResp['tracking_updates'] ?? null) ? $courierResp['tracking_updates'] : [];
            @endphp
            <div class="order-info-row">
                <span>Live Courier Status</span>
                <span style="text-align:right;">
                    <span class="badge badge-info">{{ $courierStatusLabel }}</span>
                    @if($order->courier_status && strtolower($order->courier_status) !== strtolower($courierStatusLabel))
                        <div style="font-size:0.7rem; color:var(--text-muted); font-family:monospace; margin-top:2px;">code: {{ $order->courier_status }}</div>
                    @endif
                </span>
            </div>
            @if($latestTrackingMsg)
                <div class="order-info-row">
                    <span>Latest Tracking Update</span>
                    <span style="text-align:right; color:#6ee7b7; font-size:0.84rem; font-weight:600; max-width:260px;">{{ $latestTrackingMsg }}</span>
                </div>
            @endif
            @if($order->courier_booked_at)
                <div class="order-info-row"><span>Booked At</span><span>{{ $order->courier_booked_at->format('M d, Y h:i A') }}</span></div>
            @endif
            @if($order->courier_status_updated_at)
                <div class="order-info-row"><span>Last Synced</span><span>{{ $order->courier_status_updated_at->format('M d, Y h:i A') }}</span></div>
            @endif
            @if(strtolower((string) $order->courier_status) === 'in_review' && $order->courier_booked_at && $order->courier_booked_at->lt(now()->subMinutes(30)))
                <div style="margin-top:10px; padding:9px 11px; border-radius:8px; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3); font-size:0.76rem; color:#fcd34d; line-height:1.45;">
                    💡 Still showing <strong>in_review</strong>? Click <strong>Sync Status</strong> above to pull the latest status from Steadfast, and verify your Webhook URL is configured in <a href="{{ route('admin.settings.index', ['tab' => 'courier']) }}" style="color:#fde68a; text-decoration:underline;">Settings → Courier &amp; Fraud</a>.
                </div>
            @endif
            @if(!empty($trackingUpdates))
                <details style="margin-top:12px; padding-top:10px; border-top:1px solid var(--border-color);">
                    <summary style="cursor:pointer; font-size:0.8rem; font-weight:700; color:var(--text-secondary);">📍 Tracking Timeline ({{ count($trackingUpdates) }} updates)</summary>
                    <div style="margin-top:8px; display:flex; flex-direction:column; gap:6px; max-height:180px; overflow-y:auto;">
                        @foreach($trackingUpdates as $tu)
                            <div style="padding:6px 8px; border-radius:6px; background:rgba(255,255,255,0.03); border-left:2px solid #10b981; font-size:0.76rem;">
                                <div style="color:var(--text-primary); font-weight:600;">{{ $tu['message'] ?? ($tu['status'] ?? 'Update') }}</div>
                                @if(!empty($tu['time']))
                                    <div style="color:var(--text-muted); font-size:0.7rem;">{{ $tu['time'] }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        @elseif($hasDispatchCourier)
            <p style="color:var(--text-secondary); font-size:0.88rem; margin:0 0 14px;">This order has not been booked with a courier yet. Send it with one click:</p>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                @if(!empty($enabledCouriers['steadfast']))
                    <form action="{{ route('admin.orders.send-courier', $order) }}" method="POST" onsubmit="return confirm('Send Order #{{ $order->order_number }} to Steadfast?');">
                        @csrf
                        <input type="hidden" name="provider" value="steadfast">
                        <button type="submit" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669); border:none;">🚀 Send to Steadfast</button>
                    </form>
                @endif
                @if(!empty($enabledCouriers['pathao']))
                    <form action="{{ route('admin.orders.send-courier', $order) }}" method="POST" onsubmit="return confirm('Send Order #{{ $order->order_number }} to Pathao?');">
                        @csrf
                        <input type="hidden" name="provider" value="pathao">
                        <button type="submit" class="btn btn-outline btn-sm" style="border-color:rgba(239,68,68,0.5); color:#fca5a5;">📦 Send to Pathao</button>
                    </form>
                @endif
            </div>
        @else
            <p style="color:var(--text-muted); font-size:0.86rem; margin:0;">No courier is currently enabled. Enable Steadfast or Pathao in <a href="{{ route('admin.settings.index', ['tab' => 'courier']) }}" style="color:#6ee7b7; text-decoration:underline;">Settings → Courier & Fraud</a>.</p>
        @endif
    </div>

    {{-- FRAUD & DELIVERY RISK REPORT --}}
    <div class="order-info-card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:12px;">
            <h3 style="margin:0;">🛡️ Fraud & Risk Report</h3>
            <form action="{{ route('admin.orders.fraud-check', $order) }}" method="POST" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm" style="font-size:0.75rem;">🔄 Check Risk Now</button>
            </form>
        </div>

        @php
            $fd = is_array($order->fraud_check_data) ? $order->fraud_check_data : null;
            $fSum = $fd['summary'] ?? [];
            $fCouriers = $fd['couriers'] ?? [];
            $fCategories = is_array($fSum['fraud_categories'] ?? null) ? $fSum['fraud_categories'] : [];
            $fVolumeText = trim(($fSum['volume_range'] ?? '') . (!empty($fSum['volume_band']) ? ' (' . ucfirst((string) $fSum['volume_band']) . ')' : ''));
        @endphp
        @if($fd)
            <div class="order-info-row">
                <span>Risk Level</span>
                <span class="badge {{ $order->fraud_risk_badge }}">{{ $fd['risk_label'] ?? strtoupper((string) $order->fraud_risk_level) }}</span>
            </div>
            <div class="order-info-row">
                <span>Delivery Ratio / Success Rate</span>
                <span style="font-weight:700;">{{ isset($fSum['success_rate']) && $fSum['success_rate'] !== null ? number_format((float) $fSum['success_rate'], 1) . '%' : 'N/A' }}</span>
            </div>
            @if(isset($fSum['return_rate']) && $fSum['return_rate'] !== null)
                <div class="order-info-row">
                    <span>Return / Cancel Ratio</span>
                    <span style="font-weight:700; color:#f87171;">{{ number_format((float) $fSum['return_rate'], 1) . '%' }}</span>
                </div>
            @endif
            @if($fVolumeText !== '')
                <div class="order-info-row">
                    <span>Order Volume</span>
                    <span>{{ $fVolumeText }}</span>
                </div>
            @endif
            @if((int) ($fSum['total_parcels'] ?? 0) > 0)
                <div class="order-info-row">
                    <span>Parcels (Delivered / Cancelled)</span>
                    <span>{{ (int) ($fSum['total_parcels'] ?? 0) }} (<span style="color:#34d399;">{{ (int) ($fSum['total_delivered'] ?? 0) }}</span> / <span style="color:#f87171;">{{ (int) ($fSum['total_cancelled'] ?? 0) }}</span>)</span>
                </div>
            @endif
            @if((int) ($fSum['fraud_reports'] ?? 0) > 0)
                <div class="order-info-row">
                    <span>Fraud Reports</span>
                    <span style="color:#f87171; font-weight:800;">⚠️ {{ (int) $fSum['fraud_reports'] }}</span>
                </div>
            @endif
            @if(!empty($fCategories))
                <div style="display:flex; flex-wrap:wrap; gap:6px; margin:8px 0 6px;">
                    @foreach($fCategories as $catKey => $catCount)
                        @if((int) $catCount > 0)
                            <span style="font-size:0.72rem; padding:2px 8px; border-radius:999px; background:rgba(239,68,68,0.16); color:#fca5a5; border:1px solid rgba(239,68,68,0.35);">
                                {{ ucwords(str_replace('_', ' ', (string) $catKey)) }}: {{ (int) $catCount }}
                            </span>
                        @endif
                    @endforeach
                </div>
            @endif
            @if(!empty($fCouriers))
                <table style="width:100%; font-size:0.78rem; margin-top:10px; border-collapse:collapse;">
                    <thead>
                        <tr style="color:var(--text-muted); border-bottom:1px solid var(--border-color);">
                            <th style="text-align:left; padding:4px 0;">Source</th>
                            <th style="text-align:right; padding:4px 0;">Total</th>
                            <th style="text-align:right; padding:4px 0;">OK</th>
                            <th style="text-align:right; padding:4px 0;">Cancel</th>
                            <th style="text-align:right; padding:4px 0;">Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(['steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'redx' => 'RedX', 'store_history' => 'Store'] as $ck => $cl)
                            @php
                                $cr = $fCouriers[$ck] ?? null;
                                $crFromAggregator = $cr && ($cr['source'] ?? '') === 'External Aggregator API' && !empty($cr['available']) && ((int) ($cr['total_parcels'] ?? 0) > 0 || ($cr['success_rate'] ?? null) !== null);
                                $crVisible = $cr && ($ck === 'store_history' || !empty($enabledCouriers[$ck]) || $crFromAggregator);
                                $crHasCounts = $cr ? (!isset($cr['has_exact_counts']) ? ((int) ($cr['total_parcels'] ?? 0) > 0) : !empty($cr['has_exact_counts'])) : false;
                            @endphp
                            @if($crVisible)
                                <tr style="border-bottom:1px solid rgba(255,255,255,0.04);">
                                    <td style="padding:5px 0; font-weight:600;">
                                        {{ $cl }}
                                        @if(!empty($cr['error']) && in_array($ck, ['steadfast', 'pathao', 'redx'], true))
                                            @php $isNotConfigured = str_contains(strtolower((string) $cr['error']), 'not configured'); @endphp
                                            <div style="font-size:0.69rem; color:{{ $isNotConfigured ? '#fbbf24' : '#f87171' }}; font-weight:400; margin-top:2px;">{{ $cr['error'] }}</div>
                                        @endif
                                    </td>
                                    <td style="padding:5px 0; text-align:right;">
                                        @if(!empty($cr['available']))
                                            @if($crHasCounts)
                                                {{ (int) ($cr['total_parcels'] ?? 0) }}
                                            @else
                                                {{ $cr['volume_range'] ?? (!empty($cr['volume_band']) ? ucfirst((string) $cr['volume_band']) : '—') }}
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td style="padding:5px 0; text-align:right; color:#34d399;">{{ (!empty($cr['available']) && $crHasCounts) ? (int) ($cr['total_delivered'] ?? 0) : '—' }}</td>
                                    <td style="padding:5px 0; text-align:right; color:#f87171;">{{ (!empty($cr['available']) && $crHasCounts) ? (int) ($cr['total_cancelled'] ?? 0) : '—' }}</td>
                                    <td style="padding:5px 0; text-align:right;">
                                        @if(!empty($cr['available']) && isset($cr['success_rate']) && $cr['success_rate'] !== null)
                                            {{ number_format((float) $cr['success_rate'], 0) }}%
                                        @else
                                            <span style="color:var(--text-muted);">N/A</span>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if($order->fraud_checked_at)
                <div style="margin-top:8px; font-size:0.72rem; color:var(--text-muted);">Checked: {{ $order->fraud_checked_at->format('M d, Y h:i A') }}</div>
            @endif
        @else
            <p style="color:var(--text-secondary); font-size:0.88rem; margin:0;">No risk check recorded for this order yet. Click <strong>Check Risk Now</strong> to scan Steadfast & store history.</p>
        @endif
    </div>
</div>

<div class="order-detail-grid" style="margin-top: 24px;">
    {{-- CUSTOMER TECHNICAL DETAILS --}}
    <div class="order-info-card" style="grid-column: 1 / -1;">
        <h3>Customer Technical Details & Meta Tracking</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
            <div class="order-info-row" style="margin-bottom:0;"><span>IP Address</span><span>{{ $order->ip_address ?? 'N/A' }}</span></div>
            <div class="order-info-row" style="margin-bottom:0;"><span>Country</span><span>{{ $order->country ?? 'N/A' }}</span></div>
            <div class="order-info-row" style="margin-bottom:0;"><span>Device</span><span>{{ $order->device_type ?? 'N/A' }}</span></div>
            <div class="order-info-row" style="margin-bottom:0;"><span>Platform</span><span>{{ $order->platform ?? 'N/A' }}</span></div>
            <div class="order-info-row" style="margin-bottom:0;"><span>Browser</span><span>{{ $order->browser ?? 'N/A' }}</span></div>
            <div class="order-info-row" style="margin-bottom:0;"><span>Timezone</span><span>{{ $order->timezone ?? 'N/A' }}</span></div>
            <div class="order-info-row" style="margin-bottom:0;">
                <span>CAPI Action Source</span>
                <span style="font-family:monospace; font-size:0.8rem; color:#93c5fd;">{{ $order->resolveCapiActionSource() }}</span>
            </div>
            <div class="order-info-row" style="margin-bottom:0;">
                <span>Meta CAPI Purchase</span>
                <span style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; justify-content:flex-end;">
                    @if($order->capi_purchase_sent_at)
                        <span class="badge badge-success" style="font-size:0.75rem;">✓ Sent ({{ $order->capi_purchase_sent_at->format('M d, h:i A') }})</span>
                        <form action="{{ route('admin.orders.send-capi-purchase', $order) }}" method="POST" style="margin:0;">
                            @csrf
                            <button type="submit" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.7rem;" title="Resend deduplicated Purchase event to Meta CAPI">🔁 Resend</button>
                        </form>
                    @else
                        <span class="badge badge-warning" style="font-size:0.75rem;">⏳ Not Sent Yet</span>
                        <form action="{{ route('admin.orders.send-capi-purchase', $order) }}" method="POST" style="margin:0;">
                            @csrf
                            <button type="submit" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.72rem; border-color:rgba(16,185,129,0.45); color:#6ee7b7;">🚀 Send Purchase CAPI</button>
                        </form>
                    @endif
                </span>
            </div>
            @if($order->fbp)
                <div class="order-info-row" style="margin-bottom:0;"><span>Meta FBP Cookie</span><span style="font-size:0.75rem; font-family:monospace;">{{ Str::limit($order->fbp, 24) }}</span></div>
            @endif
            @if($order->fbc)
                <div class="order-info-row" style="margin-bottom:0;"><span>Meta Ad Click (FBC)</span><span style="font-size:0.75rem; font-family:monospace; color:#34d399;">{{ Str::limit($order->fbc, 24) }}</span></div>
            @endif
            @if($order->external_id)
                <div class="order-info-row" style="margin-bottom:0;"><span>Meta External ID</span><span style="font-size:0.75rem; font-family:monospace;">{{ Str::limit($order->external_id, 20) }}</span></div>
            @endif
        </div>
        @if($order->user_agent)
            <div style="margin-top:16px; padding-top:16px; border-top:1px solid var(--border-color);">
                <span style="font-size:0.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:1px;">User Agent</span>
                <p style="margin-top:6px; color:var(--text-secondary); font-size:0.85rem; word-break: break-all;">{{ $order->user_agent }}</p>
            </div>
        @endif
    </div>
</div>

{{-- ORDER ITEMS --}}
<div class="admin-card" style="margin-top:24px;">
    <div class="admin-card-header">
        <h2>Order Items ({{ $order->items->count() }})</h2>
    </div>
    <div class="admin-card-body no-padding">
        <table class="admin-table">
            <thead>
                <tr><th>Product</th><th>Price</th><th>Quantity</th><th>Total</th></tr>
            </thead>
            <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td>
                            <div class="table-product">
                                <div class="table-product-image">
                                    @if($item->product && $item->product->image)
                                        <img src="{{ asset('uploads/' . $item->product->image) }}" alt="">
                                    @else
                                        <div class="img-placeholder" style="font-size:1rem;">📦</div>
                                    @endif
                                </div>
                                <span style="font-weight:600;">{{ $item->product_name }}</span>
                            </div>
                        </td>
                        <td>৳{{ number_format($item->price, 2) }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td style="font-weight:600;">৳{{ number_format($item->price * $item->quantity, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
