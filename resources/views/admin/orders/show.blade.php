@extends('admin.layouts.app')
@section('title', 'Order ' . $order->order_number)
@section('page_title', 'Order ' . $order->order_number)
@section('header_actions')
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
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
@if($errors->any())
    <div class="alert alert-error" style="margin-bottom: 18px;">
        <strong>Please fix the following errors:</strong>
        <ul style="margin: 6px 0 0 18px; padding: 0;">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- EDIT ORDER MODAL --}}
<div id="editOrderModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.75); z-index:9999; align-items:center; justify-content:center; padding:16px; overflow-y:auto;">
    <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; max-width:620px; width:100%; max-height:90vh; overflow-y:auto; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid var(--border-color); padding-bottom:12px;">
            <h3 style="margin:0; font-size:1.15rem; color:var(--text-primary);">✏️ Edit Order #{{ $order->order_number }}</h3>
            <button type="button" onclick="document.getElementById('editOrderModal').style.display = 'none';" style="background:none; border:none; color:var(--text-muted); font-size:1.3rem; cursor:pointer;">&times;</button>
        </div>
        <p style="color:var(--text-secondary); font-size:0.85rem; margin-bottom:16px;">
            Update customer info, address, delivery charge, discount, or status. The customer will automatically receive an email detailing any changes made.
        </p>

        <form action="{{ route('admin.orders.update', $order) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="admin-modal-grid-2">
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Recipient Name <span style="color:#ef4444;">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $order->name) }}" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Phone Number <span style="color:#ef4444;">*</span></label>
                    <input type="text" name="phone" value="{{ old('phone', $order->phone) }}" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
            </div>

            <div class="admin-modal-grid-2">
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Customer Email</label>
                    <input type="email" name="email" value="{{ old('email', $order->email) }}" placeholder="Optional (for notifications)" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">City / Area</label>
                    <input type="text" name="city" value="{{ old('city', $order->city) }}" placeholder="e.g. Dhaka, Chittagong" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Delivery Address <span style="color:#ef4444;">*</span></label>
                <textarea name="address" rows="2" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">{{ old('address', $order->address) }}</textarea>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Order Status <span style="color:#ef4444;">*</span></label>
                <select name="status" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                    <option value="pending" {{ old('status', $order->status) === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="processing" {{ old('status', $order->status) === 'processing' ? 'selected' : '' }}>Processing</option>
                    <option value="confirm" {{ old('status', $order->status) === 'confirm' ? 'selected' : '' }}>Confirm</option>
                    <option value="shipped" {{ old('status', $order->status) === 'shipped' ? 'selected' : '' }}>Shipped</option>
                    <option value="delivered" {{ old('status', $order->status) === 'delivered' ? 'selected' : '' }}>Delivered</option>
                    <option value="cancelled" {{ old('status', $order->status) === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>

            <div class="admin-modal-grid-2">
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Shipping Charge (৳) <span style="color:#ef4444;">*</span></label>
                    <input type="number" step="0.01" min="0" name="shipping" value="{{ old('shipping', $order->shipping) }}" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
                <div class="form-group">
                    <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Discount (৳)</label>
                    <input type="number" step="0.01" min="0" name="discount" value="{{ old('discount', (float) ($order->discount ?? 0)) }}" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:20px;">
                <label style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Order Notes</label>
                <textarea name="notes" rows="2" placeholder="Special customer instructions..." class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">{{ old('notes', $order->notes) }}</textarea>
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
                <div class="admin-table-wrap">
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
                </div>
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
@php
    $catalogProducts = $catalogProducts ?? collect();
    $comboPacks = $comboPacks ?? collect();
    $openAddPanel = old('_form_action') === 'add_item';
    $catalogPayload = $catalogProducts->map(function ($p) {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category?->name ?? '',
            'price' => (float) ($p->sale_price ?? $p->price),
            'regular_price' => (float) $p->price,
            'stock' => (int) $p->stock,
            'is_active' => (bool) $p->is_active,
        ];
    })->values()->all();
    $orderMetaPayload = [
        'subtotal' => round((float) $order->subtotal, 2),
        'discount' => round((float) ($order->discount ?? 0), 2),
        'shipping' => round((float) $order->shipping, 2),
    ];
@endphp

<div class="admin-card" style="margin-top:24px;" id="orderItemsCard">
    <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <h2 style="margin:0;">Order Items ({{ $order->items->count() }})</h2>
        <button type="button" id="toggleAddItemBtn" onclick="toggleAddOrderItemPanel()" class="btn btn-primary btn-sm" style="font-weight:600;">
            ➕ Add Product / Item
        </button>
    </div>

    @if($order->courier_consignment_id)
        <div style="margin:14px 18px 0; padding:10px 14px; border-radius:8px; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.32); color:#fbbf24; font-size:0.8rem; line-height:1.45;">
            ℹ️ This order is already booked with <strong>{{ ucfirst((string) $order->courier_provider) }}</strong> (Consignment <code>{{ $order->courier_consignment_id }}</code>). Adding or editing items automatically updates your store order total — remember to update the COD amount in your courier portal if the total changes.
        </div>
    @endif

    {{-- COLLAPSIBLE ADD ITEM PANEL --}}
    <div id="addOrderItemPanel" style="display:{{ $openAddPanel ? 'block' : 'none' }}; padding:18px; border-bottom:1px solid var(--border-color); background:rgba(124,58,237,0.05);">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:12px;">
            <strong style="font-size:0.95rem; color:var(--text-primary);">➕ Add Product or Custom Item to Order #{{ $order->order_number }}</strong>
            <button type="button" onclick="toggleAddOrderItemPanel(false)" style="background:none; border:none; color:var(--text-muted); font-size:1.25rem; cursor:pointer; line-height:1;">&times;</button>
        </div>

        @if($comboPacks->count() > 0)
            <div style="margin-bottom:12px;">
                <div style="font-size:0.74rem; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted); margin-bottom:6px;">
                    🧪 Quick-Fill Combo Pack
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:6px;">
                    @foreach($comboPacks as $pack)
                        <button type="button"
                                class="btn btn-outline btn-sm add-combo-preset-btn"
                                data-preset-name="{{ $pack->name }} ({{ $pack->item_count }} × {{ $pack->bottle_size }})"
                                data-preset-price="{{ number_format((float) $pack->price, 2, '.', '') }}"
                                style="font-size:0.75rem; padding:4px 10px; border-color:rgba(139,92,246,0.4); color:#c4b5fd;">
                            + {{ $pack->name }} (৳{{ number_format((float) $pack->price, 0) }})
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <form action="{{ route('admin.orders.items.store', $order) }}" method="POST" id="addOrderItemForm">
            @csrf
            <input type="hidden" name="_form_action" value="add_item">

            <div class="admin-modal-grid-2" style="margin-bottom:12px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label for="addItemProductSearch" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Filter Catalog Products</label>
                    <input type="text" id="addItemProductSearch" class="form-control" placeholder="🔍 Type perfume name, ml, or category..." oninput="filterAddItemCatalog(this.value)" style="width:100%; padding:8px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label for="addItemProductSelect" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Select Catalog Product <span style="color:var(--text-muted); font-weight:400;">(Optional)</span></label>
                    <select id="addItemProductSelect" name="product_id" onchange="onSelectAddItemProduct(this.value)" class="form-control" style="width:100%; padding:8px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                        <option value="">— Custom Item (Enter Name &amp; Price Manually) —</option>
                        @foreach($catalogProducts as $p)
                            @php $effPrice = (float) ($p->sale_price ?? $p->price); @endphp
                            <option value="{{ $p->id }}" {{ (string) old('product_id') === (string) $p->id ? 'selected' : '' }}>
                                {{ $p->name }} — ৳{{ number_format($effPrice, 0) }} (Stock: {{ (int) $p->stock }}){{ !$p->is_active ? ' [Inactive]' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="admin-modal-grid-2" style="margin-bottom:12px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label for="addItemName" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Item Name <span style="color:#ef4444;">*</span></label>
                    <input type="text" id="addItemName" name="product_name" value="{{ old('product_name') }}" required placeholder="e.g. Dior Sauvage 15ml or Custom Gift Box" class="form-control" style="width:100%; padding:8px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
                <div class="admin-modal-grid-2" style="gap:10px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="addItemPrice" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Unit Price (৳) <span style="color:#ef4444;">*</span></label>
                        <input type="number" id="addItemPrice" name="price" step="0.01" min="0" value="{{ old('price') }}" required placeholder="0.00" oninput="updateAddItemPreview()" class="form-control" style="width:100%; padding:8px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="addItemQty" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Qty <span style="color:#ef4444;">*</span></label>
                        <input type="number" id="addItemQty" name="quantity" step="1" min="1" max="999" value="{{ old('quantity', 1) }}" required oninput="updateAddItemPreview()" class="form-control" style="width:100%; padding:8px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                    </div>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; padding-top:10px; border-top:1px dashed var(--border-color);">
                <div style="display:flex; flex-direction:column; gap:6px;">
                    <label style="display:inline-flex; align-items:center; gap:8px; font-size:0.82rem; color:var(--text-secondary); cursor:pointer; margin:0;">
                        <input type="hidden" name="adjust_stock" value="0">
                        <input type="checkbox" name="adjust_stock" value="1" {{ old('adjust_stock', '1') ? 'checked' : '' }}>
                        <span>Deduct product stock automatically{{ $order->status === 'cancelled' ? ' (skipped while cancelled)' : '' }}</span>
                    </label>
                    <div style="font-size:0.8rem; color:var(--text-muted);">
                        Line Total: <strong id="addItemLineTotal" style="color:var(--text-primary);">৳0.00</strong>
                        &nbsp;·&nbsp;
                        Estimated New Order Total: <strong id="addItemNewOrderTotal" style="color:#34d399;">৳{{ number_format((float) $order->total, 2) }}</strong>
                    </div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" onclick="toggleAddOrderItemPanel(false)" class="btn btn-outline btn-sm">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" style="font-weight:700;">💾 Add Item to Order</button>
                </div>
            </div>
        </form>
    </div>

    <div class="admin-card-body no-padding">
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Unit Price</th>
                        <th>Quantity</th>
                        <th>Total</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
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
                                    <div>
                                        <div style="font-weight:600; color:var(--text-primary);">{{ $item->product_name }}</div>
                                        <div style="font-size:0.74rem; color:var(--text-muted); margin-top:2px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                            @if($item->resolved_bottle_type === 'roll_on')
                                                <span style="display:inline-flex; align-items:center; gap:3px; padding:1px 8px; border-radius:999px; font-size:0.7rem; font-weight:800; background:rgba(245,158,11,0.18); color:#f59e0b; border:1px solid rgba(245,158,11,0.45);">🫧 ROLL-ON</span>
                                            @elseif($item->resolved_bottle_type === 'spray')
                                                <span style="display:inline-flex; align-items:center; gap:3px; padding:1px 8px; border-radius:999px; font-size:0.7rem; font-weight:700; background:rgba(99,102,241,0.14); color:#818cf8; border:1px solid rgba(99,102,241,0.32);">💨 Spray</span>
                                            @endif
                                            @if($item->product)
                                                <span>Catalog #{{ $item->product->id }} · Stock: {{ (int) $item->product->stock }}</span>
                                            @else
                                                <span>Custom Item</span>
                                            @endif
                                            @if($item->resolved_share_url)
                                                <a href="{{ $item->resolved_share_url }}" target="_blank" rel="noopener" style="display:inline-flex; align-items:center; gap:3px; padding:1px 8px; border-radius:999px; font-size:0.7rem; font-weight:700; background:rgba(16,185,129,0.14); color:#34d399; border:1px solid rgba(16,185,129,0.35); text-decoration:none;">
                                                    🔗 View Link ↗
                                                </a>
                                                <button type="button" onclick="navigator.clipboard?.writeText(@js($item->resolved_share_url)); this.textContent='✓ Copied'; setTimeout(() => this.textContent='📋 Copy', 1400);" style="background:none; border:1px solid var(--border-color); color:var(--text-secondary); border-radius:999px; padding:1px 7px; font-size:0.68rem; font-weight:700; cursor:pointer;">📋 Copy</button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td style="font-weight:600; white-space:nowrap;">৳{{ number_format((float) $item->price, 2) }}</td>
                            <td style="white-space:nowrap;">{{ (int) $item->quantity }}</td>
                            <td style="font-weight:700; white-space:nowrap;">৳{{ number_format((float) $item->price * (int) $item->quantity, 2) }}</td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; align-items:center; justify-content:flex-end;">
                                    <button type="button"
                                            class="btn btn-outline btn-sm order-item-edit-btn"
                                            data-update-url="{{ route('admin.orders.items.update', [$order, $item]) }}"
                                            data-item-name="{{ $item->product_name }}"
                                            data-item-price="{{ number_format((float) $item->price, 2, '.', '') }}"
                                            data-item-qty="{{ (int) $item->quantity }}"
                                            data-has-product="{{ $item->product_id ? '1' : '0' }}"
                                            data-product-stock="{{ $item->product ? (int) $item->product->stock : 0 }}"
                                            style="padding:5px 10px; font-size:0.78rem; font-weight:600;">
                                        ✏️ Edit
                                    </button>
                                    @if($order->items->count() > 1)
                                        <form action="{{ route('admin.orders.items.destroy', [$order, $item]) }}" method="POST" style="display:inline; margin:0;" onsubmit="return confirm('Remove this item from Order #{{ $order->order_number }}? The order total will recalculate automatically.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="adjust_stock" value="1">
                                            <button type="submit" class="btn btn-sm" title="Remove item from order" style="padding:5px 9px; font-size:0.78rem; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);">
                                                🗑️
                                            </button>
                                        </form>
                                    @else
                                        <button type="button" disabled class="btn btn-sm" title="An order must have at least one item" style="padding:5px 9px; font-size:0.78rem; opacity:0.35; cursor:not-allowed; background:rgba(148,163,184,0.12); color:var(--text-muted); border:1px solid var(--border-color);">
                                            🗑️
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- LIVE ORDER TOTALS STRIP --}}
        <div style="display:flex; justify-content:flex-end; padding:14px 20px; border-top:1px solid var(--border-color); background:rgba(255,255,255,0.02);">
            <div style="width:100%; max-width:300px; display:flex; flex-direction:column; gap:6px; font-size:0.88rem;">
                <div style="display:flex; justify-content:space-between; color:var(--text-secondary);">
                    <span>Items Subtotal</span>
                    <strong>৳{{ number_format((float) $order->subtotal, 2) }}</strong>
                </div>
                @if((float) ($order->discount ?? 0) > 0)
                    <div style="display:flex; justify-content:space-between; color:#34d399;">
                        <span>Discount{{ $order->coupon_code ? ' (' . $order->coupon_code . ')' : '' }}</span>
                        <strong>-৳{{ number_format((float) $order->discount, 2) }}</strong>
                    </div>
                @endif
                <div style="display:flex; justify-content:space-between; color:var(--text-secondary);">
                    <span>Shipping</span>
                    <strong>{{ (float) $order->shipping == 0.0 ? 'Free' : '৳' . number_format((float) $order->shipping, 2) }}</strong>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:1rem; font-weight:700; color:var(--text-primary); padding-top:8px; border-top:1px solid var(--border-color);">
                    <span>Order Total</span>
                    <span>৳{{ number_format((float) $order->total, 2) }}</span>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- EDIT ORDER ITEM MODAL --}}
<div id="editOrderItemModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.75); z-index:9999; align-items:center; justify-content:center; padding:16px; overflow-y:auto;">
    <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; max-width:520px; width:100%; max-height:90vh; overflow-y:auto; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1px solid var(--border-color); padding-bottom:12px;">
            <h3 style="margin:0; font-size:1.1rem; color:var(--text-primary);">✏️ Edit Order Item</h3>
            <button type="button" onclick="closeEditOrderItemModal()" style="background:none; border:none; color:var(--text-muted); font-size:1.3rem; cursor:pointer;">&times;</button>
        </div>

        <form id="editOrderItemForm" method="POST" action="">
            @csrf
            @method('PUT')

            <div class="form-group" style="margin-bottom:14px;">
                <label for="editItemName" style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Product / Item Name <span style="color:#ef4444;">*</span></label>
                <input type="text" id="editItemName" name="product_name" required class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
            </div>

            <div class="admin-modal-grid-2" style="margin-bottom:14px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label for="editItemPrice" style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Unit Price (৳) <span style="color:#ef4444;">*</span></label>
                    <input type="number" id="editItemPrice" name="price" step="0.01" min="0" required oninput="updateEditItemPreview()" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label for="editItemQty" style="display:block; margin-bottom:6px; font-size:0.85rem; font-weight:600;">Quantity <span style="color:#ef4444;">*</span></label>
                    <input type="number" id="editItemQty" name="quantity" step="1" min="1" max="999" required oninput="updateEditItemPreview()" class="form-control" style="width:100%; padding:9px 12px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:6px;">
                </div>
            </div>

            <div style="padding:10px 12px; border-radius:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); margin-bottom:14px; font-size:0.84rem; display:flex; flex-direction:column; gap:5px;">
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-secondary);">Updated Line Total</span>
                    <strong id="editItemLineTotal" style="color:var(--text-primary);">৳0.00</strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-secondary);">Estimated New Order Total</span>
                    <strong id="editItemNewOrderTotal" style="color:#34d399;">৳{{ number_format((float) $order->total, 2) }}</strong>
                </div>
            </div>

            <div id="editItemStockWrap" style="margin-bottom:18px;">
                <label style="display:inline-flex; align-items:center; gap:8px; font-size:0.83rem; color:var(--text-secondary); cursor:pointer; margin:0;">
                    <input type="hidden" name="adjust_stock" value="0">
                    <input type="checkbox" id="editItemAdjustStock" name="adjust_stock" value="1" checked>
                    <span>Adjust catalog product stock for quantity change <span id="editItemStockHint" style="color:var(--text-muted);"></span></span>
                </label>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px; border-top:1px solid var(--border-color); padding-top:14px;">
                <button type="button" onclick="closeEditOrderItemModal()" class="btn btn-outline btn-sm">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="font-weight:700;">💾 Save Item &amp; Recalculate</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    const CATALOG_PRODUCTS = @json($catalogPayload);
    const ORDER_META = @json($orderMetaPayload);

    let editItemOldLineTotal = 0;

    function formatBdt(amount) {
        const n = Number.isFinite(amount) ? amount : 0;
        return '৳' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function computeEstimatedOrderTotal(newSubtotal) {
        const sub = Math.max(0, newSubtotal);
        const disc = Math.min(sub, Math.max(0, ORDER_META.discount));
        return Math.max(0, sub - disc) + Math.max(0, ORDER_META.shipping);
    }

    window.toggleAddOrderItemPanel = function(forceState) {
        const panel = document.getElementById('addOrderItemPanel');
        if (!panel) return;
        const shouldOpen = typeof forceState === 'boolean' ? forceState : (panel.style.display === 'none');
        panel.style.display = shouldOpen ? 'block' : 'none';
        if (shouldOpen) {
            const searchEl = document.getElementById('addItemProductSearch');
            if (searchEl) searchEl.focus();
            window.updateAddItemPreview();
        }
    };

    window.filterAddItemCatalog = function(query) {
        const select = document.getElementById('addItemProductSelect');
        if (!select) return;
        const term = (query || '').trim().toLowerCase();
        const currentVal = select.value;

        select.innerHTML = '';
        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '— Custom Item (Enter Name & Price Manually) —';
        select.appendChild(defaultOpt);

        CATALOG_PRODUCTS.forEach(function(p) {
            const haystack = (p.name + ' ' + (p.category || '')).toLowerCase();
            if (term === '' || haystack.includes(term) || String(p.id) === currentVal) {
                const opt = document.createElement('option');
                opt.value = String(p.id);
                opt.textContent = p.name + ' — ৳' + Math.round(p.price) + ' (Stock: ' + p.stock + ')' + (p.is_active ? '' : ' [Inactive]');
                if (String(p.id) === currentVal) opt.selected = true;
                select.appendChild(opt);
            }
        });
    };

    window.onSelectAddItemProduct = function(productId) {
        const nameEl = document.getElementById('addItemName');
        const priceEl = document.getElementById('addItemPrice');
        if (!productId) {
            window.updateAddItemPreview();
            return;
        }
        const prod = CATALOG_PRODUCTS.find(p => String(p.id) === String(productId));
        if (prod) {
            if (nameEl) nameEl.value = prod.name;
            if (priceEl) priceEl.value = Number(prod.price).toFixed(2);
            window.updateAddItemPreview();
        }
    };

    window.updateAddItemPreview = function() {
        const price = Math.max(0, parseFloat(document.getElementById('addItemPrice')?.value || '0') || 0);
        const qty = Math.max(1, parseInt(document.getElementById('addItemQty')?.value || '1', 10) || 1);
        const line = price * qty;
        const lineEl = document.getElementById('addItemLineTotal');
        const orderTotalEl = document.getElementById('addItemNewOrderTotal');
        if (lineEl) lineEl.textContent = formatBdt(line);
        if (orderTotalEl) orderTotalEl.textContent = formatBdt(computeEstimatedOrderTotal(ORDER_META.subtotal + line));
    };

    document.querySelectorAll('.add-combo-preset-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const selectEl = document.getElementById('addItemProductSelect');
            const nameEl = document.getElementById('addItemName');
            const priceEl = document.getElementById('addItemPrice');
            const qtyEl = document.getElementById('addItemQty');
            if (selectEl) selectEl.value = '';
            if (nameEl) nameEl.value = btn.dataset.presetName || '';
            if (priceEl) priceEl.value = btn.dataset.presetPrice || '0.00';
            if (qtyEl && (!qtyEl.value || parseInt(qtyEl.value, 10) < 1)) qtyEl.value = '1';
            window.updateAddItemPreview();
        });
    });

    window.closeEditOrderItemModal = function() {
        const modal = document.getElementById('editOrderItemModal');
        if (modal) modal.style.display = 'none';
    };

    window.updateEditItemPreview = function() {
        const price = Math.max(0, parseFloat(document.getElementById('editItemPrice')?.value || '0') || 0);
        const qty = Math.max(1, parseInt(document.getElementById('editItemQty')?.value || '1', 10) || 1);
        const newLine = price * qty;
        const estSubtotal = Math.max(0, ORDER_META.subtotal - editItemOldLineTotal + newLine);

        const lineEl = document.getElementById('editItemLineTotal');
        const totalEl = document.getElementById('editItemNewOrderTotal');
        if (lineEl) lineEl.textContent = formatBdt(newLine);
        if (totalEl) totalEl.textContent = formatBdt(computeEstimatedOrderTotal(estSubtotal));
    };

    document.querySelectorAll('.order-item-edit-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const modal = document.getElementById('editOrderItemModal');
            const form = document.getElementById('editOrderItemForm');
            const nameEl = document.getElementById('editItemName');
            const priceEl = document.getElementById('editItemPrice');
            const qtyEl = document.getElementById('editItemQty');
            const stockWrap = document.getElementById('editItemStockWrap');
            const stockHint = document.getElementById('editItemStockHint');
            const stockChk = document.getElementById('editItemAdjustStock');

            const itemPrice = parseFloat(btn.dataset.itemPrice || '0') || 0;
            const itemQty = parseInt(btn.dataset.itemQty || '1', 10) || 1;
            const hasProduct = btn.dataset.hasProduct === '1';
            const productStock = btn.dataset.productStock || '0';

            editItemOldLineTotal = itemPrice * itemQty;

            if (form) form.action = btn.dataset.updateUrl || '';
            if (nameEl) nameEl.value = btn.dataset.itemName || '';
            if (priceEl) priceEl.value = itemPrice.toFixed(2);
            if (qtyEl) qtyEl.value = String(itemQty);
            if (stockWrap) stockWrap.style.display = hasProduct ? 'block' : 'none';
            if (stockHint) stockHint.textContent = hasProduct ? '(Current stock: ' + productStock + ')' : '';
            if (stockChk) stockChk.checked = true;

            window.updateEditItemPreview();
            if (modal) {
                modal.style.display = 'flex';
                if (priceEl) {
                    priceEl.focus();
                    priceEl.select();
                }
            }
        });
    });

    ['editOrderModal', 'editOrderItemModal'].forEach(function(modalId) {
        const el = document.getElementById(modalId);
        if (!el) return;
        el.addEventListener('click', function(e) {
            if (e.target === el) el.style.display = 'none';
        });
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            ['editOrderModal', 'editOrderItemModal'].forEach(function(modalId) {
                const el = document.getElementById(modalId);
                if (el && el.style.display === 'flex') el.style.display = 'none';
            });
        }
    });

    window.updateAddItemPreview();
})();
</script>
@endsection
