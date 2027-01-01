@extends('admin.layouts.app')
@section('title', 'Special Offers')
@section('page_title', '🔥 Special Offers')
@section('header_actions')
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
        <a href="{{ route('offers.index') }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm">🌐 View Offers Page ↗</a>
        <a href="{{ route('admin.offers.create') }}" class="btn btn-primary btn-sm" style="font-weight:700;">➕ Create Offer</a>
    </div>
@endsection

@section('content')
<div class="admin-card">
    <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div>
            <h2 style="margin:0;">All Special Offers ({{ $offers->count() }})</h2>
            <p style="margin:4px 0 0; font-size:0.8rem; color:var(--text-muted);">
                Bundle one or multiple products with custom pricing, delivery charges, expiry countdowns, and custom blank slots where shoppers pick their own products. Active <a href="{{ route('admin.coupons.index') }}" style="color:var(--accent-primary); text-decoration:underline;">Promo Codes</a> also appear automatically on the Offers page.
            </p>
        </div>
    </div>

    <div class="admin-card-body no-padding">
        @if($offers->isEmpty())
            <div style="padding:48px 20px; text-align:center;">
                <div style="font-size:2.8rem; margin-bottom:10px;">🔥</div>
                <h3 style="margin:0 0 6px; color:var(--text-primary);">No Special Offers Yet</h3>
                <p style="margin:0 0 18px; color:var(--text-secondary); font-size:0.9rem;">
                    Create your first bundle offer, flash deal, or custom pick-your-own slot offer!
                </p>
                <a href="{{ route('admin.offers.create') }}" class="btn btn-primary">➕ Create Your First Offer</a>
            </div>
        @else
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Offer</th>
                            <th>Included Items &amp; Slots</th>
                            <th>Price</th>
                            <th>Delivery</th>
                            <th>Expiry / Schedule</th>
                            <th>Status</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($offers as $offer)
                            @php
                                $slots = $offer->normalized_blank_slots;
                                $origPrice = $offer->effective_original_price;
                                $statusLabel = $offer->status_label;
                                $badgeClass = match ($statusLabel) {
                                    'Live' => 'badge-success',
                                    'Scheduled' => 'badge-info',
                                    'Expired' => 'badge-danger',
                                    default => 'badge-secondary',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="table-product">
                                        <div class="table-product-image">
                                            @if($offer->catalog_image_url)
                                                <img src="{{ $offer->catalog_image_url }}" alt="{{ $offer->title }}">
                                            @else
                                                <div class="img-placeholder" style="font-size:1.1rem;">🔥</div>
                                            @endif
                                        </div>
                                        <div>
                                            <div style="font-weight:700; color:var(--text-primary);">{{ $offer->title }}</div>
                                            <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin-top:3px;">
                                                @if($offer->badge_text)
                                                    <span style="font-size:0.68rem; font-weight:700; padding:1px 7px; border-radius:999px; background:rgba(245,158,11,0.16); color:#f59e0b; border:1px solid rgba(245,158,11,0.35);">{{ $offer->badge_text }}</span>
                                                @endif
                                                @if($offer->show_in_shop)
                                                    <span style="font-size:0.68rem; font-weight:700; padding:1px 7px; border-radius:999px; background:rgba(16,185,129,0.16); color:#10b981; border:1px solid rgba(16,185,129,0.35);">🛍️ In Shop{{ $offer->shopCategory ? ' · ' . $offer->shopCategory->name : '' }}</span>
                                                @endif
                                                @if($offer->product_image)
                                                    <span style="font-size:0.68rem; font-weight:700; padding:1px 7px; border-radius:999px; background:rgba(59,130,246,0.16); color:#60a5fa; border:1px solid rgba(59,130,246,0.35);">🖼️ 1:1 Image</span>
                                                @endif
                                                <span style="font-size:0.72rem; color:var(--text-muted);">Order #{{ $offer->sort_order }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td style="font-size:0.82rem;">
                                    @if($offer->products->count() > 0)
                                        <div style="color:var(--text-primary); font-weight:600;">
                                            📦 {{ $offer->products->sum(fn($p) => max(1, (int) ($p->pivot->quantity ?? 1))) }} Fixed Product(s)
                                        </div>
                                        <div style="font-size:0.74rem; color:var(--text-muted); max-width:220px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                            {{ $offer->products->map(fn($p) => $p->name . (($p->pivot->quantity ?? 1) > 1 ? ' ×' . $p->pivot->quantity : ''))->implode(', ') }}
                                        </div>
                                    @endif
                                    @if(count($slots) > 0)
                                        <div style="color:#a78bfa; font-weight:700; margin-top:3px;">
                                            🧩 {{ count($slots) }} Custom Blank Slot{{ count($slots) === 1 ? '' : 's' }}
                                        </div>
                                    @endif
                                </td>
                                <td style="white-space:nowrap;">
                                    <div style="font-weight:800; color:var(--accent-primary);">৳{{ number_format((float) $offer->offer_price, 2) }}</div>
                                    @if($origPrice)
                                        <div style="font-size:0.74rem; color:var(--text-muted); text-decoration:line-through;">৳{{ number_format($origPrice, 2) }}</div>
                                    @endif
                                </td>
                                <td style="white-space:nowrap; font-size:0.84rem;">
                                    @if($offer->delivery_charge === null)
                                        <span style="color:var(--text-secondary);">Universal (৳{{ number_format($globalDelivery, 0) }})</span>
                                    @elseif((float) $offer->delivery_charge == 0.0)
                                        <span style="color:#34d399; font-weight:700;">FREE</span>
                                    @else
                                        <strong>৳{{ number_format((float) $offer->delivery_charge, 0) }}</strong>
                                    @endif
                                </td>
                                <td style="font-size:0.78rem; white-space:nowrap;">
                                    @if($offer->starts_at)
                                        <div style="color:var(--text-muted);">Starts: {{ $offer->starts_at->format('M d, h:i A') }}</div>
                                    @endif
                                    @if($offer->expires_at)
                                        <div style="color:{{ $offer->is_expired ? '#f87171' : 'var(--text-primary)' }}; font-weight:600;">
                                            Ends: {{ $offer->expires_at->format('M d, Y h:i A') }}
                                        </div>
                                    @else
                                        <span style="color:var(--text-muted);">No expiry</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                                </td>
                                <td style="text-align:right; white-space:nowrap;">
                                    <div style="display:inline-flex; gap:6px; align-items:center; justify-content:flex-end; flex-wrap:wrap;">
                                        <form action="{{ route('admin.offers.toggle-shop', $offer) }}" method="POST" style="margin:0;">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-outline btn-sm" style="padding:5px 9px; font-size:0.74rem; {{ $offer->show_in_shop ? 'border-color:rgba(16,185,129,0.5); color:#10b981;' : '' }}" title="Show/Hide directly in Shop page">
                                                {{ $offer->show_in_shop ? '🛍️ In Shop ✓' : '🛍️ + Shop' }}
                                            </button>
                                        </form>
                                        <a href="{{ route('offers.show', $offer->slug) }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="padding:5px 8px; font-size:0.74rem;" title="View Offer Page">👁️</a>
                                        <button type="button" class="btn btn-outline btn-sm" style="padding:5px 8px; font-size:0.74rem;" title="Copy Shareable Offer Link" onclick="navigator.clipboard?.writeText('{{ route('offers.show', $offer->slug) }}'); this.textContent='✓'; setTimeout(() => this.textContent='🔗', 1400);">🔗</button>
                                        <form action="{{ route('admin.offers.toggle', $offer) }}" method="POST" style="margin:0;">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-outline btn-sm" style="padding:5px 9px; font-size:0.76rem;" title="Toggle Active">
                                                {{ $offer->is_active ? '⏸ Pause' : '▶ Activate' }}
                                            </button>
                                        </form>
                                        <a href="{{ route('admin.offers.edit', $offer) }}" class="btn btn-outline btn-sm" style="padding:5px 10px; font-size:0.76rem;">✏️ Edit</a>
                                        <form action="{{ route('admin.offers.destroy', $offer) }}" method="POST" style="margin:0;" onsubmit="return confirm('Delete offer {{ e($offer->title) }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm" style="padding:5px 9px; font-size:0.76rem; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);">🗑️</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
