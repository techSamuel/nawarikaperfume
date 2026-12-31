@extends('admin.layouts.app')
@section('title', 'Promo Codes & Coupons')
@section('page_title', 'Promo Codes & Coupons')

@section('content')
<div class="admin-grid-side-main">
    {{-- CREATE COUPON FORM --}}
    <div class="admin-card">
        <div class="admin-card-header">
            <h2>🎟️ Create Promo Code</h2>
        </div>
        <div class="admin-card-body">
            @if($errors->any())
                <div class="alert alert-error" style="margin-bottom:14px;">
                    @foreach($errors->all() as $err)
                        <div>• {{ $err }}</div>
                    @endforeach
                </div>
            @endif
            <form action="{{ route('admin.coupons.store') }}" method="POST" style="display:flex; flex-direction:column; gap:12px;">
                @csrf
                <div class="form-group" style="margin:0;">
                    <label for="couponCode">Code <span style="color:#ef4444;">*</span></label>
                    <input type="text" id="couponCode" name="code" value="{{ old('code') }}" required placeholder="e.g. WELCOME50" class="form-control" style="text-transform:uppercase; font-family:monospace; font-weight:700;">
                </div>
                <div class="admin-grid-2-compact">
                    <div class="form-group" style="margin:0;">
                        <label for="couponType">Discount Type</label>
                        <select id="couponType" name="type" class="form-control">
                            <option value="fixed" {{ old('type') === 'fixed' ? 'selected' : '' }}>Fixed (৳)</option>
                            <option value="percent" {{ old('type') === 'percent' ? 'selected' : '' }}>Percent (%)</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="couponValue">Value <span style="color:#ef4444;">*</span></label>
                        <input type="number" step="0.01" min="1" id="couponValue" name="value" value="{{ old('value', 50) }}" required class="form-control">
                    </div>
                </div>
                <div class="admin-grid-2-compact">
                    <div class="form-group" style="margin:0;">
                        <label for="minOrder">Min Order (৳)</label>
                        <input type="number" step="0.01" min="0" id="minOrder" name="min_order_amount" value="{{ old('min_order_amount') }}" placeholder="Optional" class="form-control">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="maxDisc">Max Discount (৳)</label>
                        <input type="number" step="0.01" min="0" id="maxDisc" name="max_discount" value="{{ old('max_discount') }}" placeholder="For % codes" class="form-control">
                    </div>
                </div>
                <div class="admin-grid-2-compact">
                    <div class="form-group" style="margin:0;">
                        <label for="usageLimit">Usage Limit</label>
                        <input type="number" min="1" id="usageLimit" name="usage_limit" value="{{ old('usage_limit') }}" placeholder="Unlimited" class="form-control">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="expiresAt">Expires At</label>
                        <input type="datetime-local" id="expiresAt" name="expires_at" value="{{ old('expires_at') }}" class="form-control">
                    </div>
                </div>
                <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; cursor:pointer;">
                    <input type="checkbox" name="is_active" value="1" checked>
                    <span>Active immediately</span>
                </label>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">Create Promo Code</button>
            </form>
        </div>
    </div>

    {{-- EXISTING COUPONS --}}
    <div class="admin-card">
        <div class="admin-card-header">
            <h2>Active &amp; Past Promo Codes ({{ $coupons->total() }})</h2>
        </div>
        <div class="admin-card-body no-padding">
            @if($coupons->count() > 0)
                <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Discount</th>
                            <th>Min Order</th>
                            <th>Usage</th>
                            <th>Expires</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($coupons as $coupon)
                            @php
                                $isExpired = $coupon->expires_at && $coupon->expires_at->isPast();
                                $isMaxed = $coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit;
                            @endphp
                            <tr>
                                <td style="font-family:monospace; font-weight:800; color:var(--accent-primary);">{{ $coupon->code }}</td>
                                <td style="font-weight:700;">
                                    {{ $coupon->type === 'percent' ? (number_format((float) $coupon->value, 0) . '%') : ('৳' . number_format((float) $coupon->value, 0)) }}
                                    @if($coupon->max_discount)
                                        <span style="font-size:0.72rem; color:var(--text-muted);">(max ৳{{ number_format((float) $coupon->max_discount, 0) }})</span>
                                    @endif
                                </td>
                                <td>{{ $coupon->min_order_amount ? '৳' . number_format((float) $coupon->min_order_amount, 0) : '—' }}</td>
                                <td style="{{ $isMaxed ? 'color:#f59e0b; font-weight:700;' : '' }}">{{ $coupon->used_count }} / {{ $coupon->usage_limit ?? '∞' }}</td>
                                <td style="font-size:0.8rem; color:var(--text-muted);">{{ $coupon->expires_at ? $coupon->expires_at->format('M d, Y') : 'Never' }}</td>
                                <td>
                                    @if(!$coupon->is_active)
                                        <span class="badge badge-secondary">Paused</span>
                                    @elseif($isExpired)
                                        <span class="badge badge-danger">Expired</span>
                                    @elseif($isMaxed)
                                        <span class="badge badge-warning" title="Usage limit reached — click Edit to raise limit or reset usage count">Limit Reached</span>
                                    @else
                                        <span class="badge badge-success">Active</span>
                                    @endif
                                </td>
                                <td style="white-space:nowrap;">
                                    <button type="button"
                                            class="btn btn-outline btn-sm coupon-edit-btn"
                                            style="font-size:0.72rem; padding:4px 8px;"
                                            data-update-url="{{ route('admin.coupons.update', $coupon) }}"
                                            data-code="{{ $coupon->code }}"
                                            data-type="{{ $coupon->type }}"
                                            data-value="{{ (float) $coupon->value }}"
                                            data-min="{{ $coupon->min_order_amount !== null ? (float) $coupon->min_order_amount : '' }}"
                                            data-max="{{ $coupon->max_discount !== null ? (float) $coupon->max_discount : '' }}"
                                            data-limit="{{ $coupon->usage_limit !== null ? (int) $coupon->usage_limit : '' }}"
                                            data-used="{{ (int) $coupon->used_count }}"
                                            data-expires="{{ $coupon->expires_at ? $coupon->expires_at->timezone(config('app.timezone', 'Asia/Dhaka'))->format('Y-m-d\TH:i') : '' }}"
                                            data-active="{{ $coupon->is_active ? '1' : '0' }}">
                                        ✏️ Edit
                                    </button>
                                    <form action="{{ route('admin.coupons.toggle', $coupon) }}" method="POST" style="display:inline;">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-outline btn-sm" style="font-size:0.72rem; padding:4px 8px;">{{ $coupon->is_active ? 'Pause' : 'Enable' }}</button>
                                    </form>
                                    <form action="{{ route('admin.coupons.destroy', $coupon) }}" method="POST" onsubmit="return confirm('Delete promo code {{ $coupon->code }}?');" style="display:inline;">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm" style="background:rgba(239,68,68,0.15); color:#ef4444; border:1px solid rgba(239,68,68,0.3); font-size:0.72rem; padding:4px 8px;">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="empty-icon">🎟️</div>
                    <h3>No promo codes yet</h3>
                    <p>Create discount codes like <code>WELCOME50</code> or <code>COMBO10</code> for ads and WhatsApp cart recovery.</p>
                </div>
            @endif
        </div>
    </div>
</div>
<div class="pagination-wrapper">{{ $coupons->links() }}</div>

{{-- EDIT COUPON MODAL --}}
<div id="editCouponModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.75); z-index:9999; align-items:center; justify-content:center; padding:16px; overflow-y:auto;">
    <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; max-width:520px; width:100%; max-height:90vh; overflow-y:auto; padding:22px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1px solid var(--border-color); padding-bottom:10px;">
            <h3 style="margin:0; font-size:1.1rem; color:var(--text-primary);">✏️ Edit Promo Code</h3>
            <button type="button" onclick="document.getElementById('editCouponModal').style.display='none';" style="background:none; border:none; color:var(--text-muted); font-size:1.35rem; cursor:pointer;">&times;</button>
        </div>
        <form id="editCouponForm" method="POST" action="" style="display:flex; flex-direction:column; gap:12px;">
            @csrf
            @method('PUT')
            <div class="form-group" style="margin:0;">
                <label for="editCouponCode">Code *</label>
                <input type="text" id="editCouponCode" name="code" required class="form-control" style="text-transform:uppercase; font-family:monospace; font-weight:700;">
            </div>
            <div class="admin-grid-2-compact">
                <div class="form-group" style="margin:0;">
                    <label for="editCouponType">Discount Type</label>
                    <select id="editCouponType" name="type" class="form-control">
                        <option value="fixed">Fixed (৳)</option>
                        <option value="percent">Percent (%)</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="editCouponValue">Value *</label>
                    <input type="number" step="0.01" min="1" id="editCouponValue" name="value" required class="form-control">
                </div>
            </div>
            <div class="admin-grid-2-compact">
                <div class="form-group" style="margin:0;">
                    <label for="editMinOrder">Min Order (৳)</label>
                    <input type="number" step="0.01" min="0" id="editMinOrder" name="min_order_amount" placeholder="Optional" class="form-control">
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="editMaxDisc">Max Discount (৳)</label>
                    <input type="number" step="0.01" min="0" id="editMaxDisc" name="max_discount" placeholder="Optional" class="form-control">
                </div>
            </div>
            <div class="admin-grid-2-compact">
                <div class="form-group" style="margin:0;">
                    <label for="editUsageLimit">Usage Limit <small style="color:var(--text-muted);">(Blank = Unlimited)</small></label>
                    <input type="number" min="1" id="editUsageLimit" name="usage_limit" placeholder="Unlimited" class="form-control">
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="editExpiresAt">Expires At</label>
                    <input type="datetime-local" id="editExpiresAt" name="expires_at" class="form-control">
                </div>
            </div>
            <label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; cursor:pointer;">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" id="editCouponActive" name="is_active" value="1">
                <span>Active</span>
            </label>
            <label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; color:#fbbf24; cursor:pointer;">
                <input type="checkbox" id="editResetUsage" name="reset_usage" value="1">
                <span>Reset used count to 0 <span id="editUsedCountHint" style="color:var(--text-muted);"></span></span>
            </label>
            <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid var(--border-color); padding-top:12px;">
                <button type="button" onclick="document.getElementById('editCouponModal').style.display='none';" class="btn btn-outline btn-sm">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="font-weight:700;">💾 Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.coupon-edit-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const modal = document.getElementById('editCouponModal');
        document.getElementById('editCouponForm').action = btn.dataset.updateUrl || '';
        document.getElementById('editCouponCode').value = btn.dataset.code || '';
        document.getElementById('editCouponType').value = btn.dataset.type || 'fixed';
        document.getElementById('editCouponValue').value = btn.dataset.value || '';
        document.getElementById('editMinOrder').value = btn.dataset.min || '';
        document.getElementById('editMaxDisc').value = btn.dataset.max || '';
        document.getElementById('editUsageLimit').value = btn.dataset.limit || '';
        document.getElementById('editExpiresAt').value = btn.dataset.expires || '';
        document.getElementById('editCouponActive').checked = btn.dataset.active === '1';
        document.getElementById('editResetUsage').checked = false;
        document.getElementById('editUsedCountHint').textContent = `(Currently used: ${btn.dataset.used || 0})`;
        if (modal) modal.style.display = 'flex';
    });
});
document.getElementById('editCouponModal')?.addEventListener('click', function(e) {
    if (e.target === this) this.style.display = 'none';
});
</script>
@endsection
