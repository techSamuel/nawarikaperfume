@extends('layouts.app')
@section('title', __('messages.checkout'))
@section('meta_robots', 'noindex, nofollow')

@section('content')
<div class="container checkout-page">
    <h1>{{ __('messages.checkout') }}</h1>

    <form action="{{ route('checkout.store') }}" method="POST" id="fullCheckoutForm" onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent={{ json_encode(__('messages.placing_order')) }};}">
        @csrf
        <div class="checkout-layout">
            {{-- SHIPPING FORM --}}
            <div>
                <div class="form-card">
                    <h2>{{ __('messages.delivery_details_bilingual') }}</h2>
                    <div class="cro-cod-banner" style="margin-top: 0; margin-bottom: 18px; font-size: 0.82rem;">
                        <span style="font-size:1.25rem; flex-shrink:0;">💵</span>
                        <div>
                            <strong>{{ __('messages.cod_pay_zero_banner') }}</strong><br>
                            <span style="color:var(--text-secondary); font-size:0.76rem;">{{ __('messages.cod_pay_zero_sub') }}</span>
                        </div>
                    </div>
                    @if(!empty($settings['checkout_warning_text']))
                        <div class="alert alert-warning" style="margin-bottom: 24px; font-size: 0.85rem;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            <div>{{ $settings['checkout_warning_text'] }}</div>
                        </div>
                    @endif
                    <div class="form-group">
                        <label for="name">{{ __('messages.full_name') }} *</label>
                        <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $user->name ?? '') }}" placeholder="{{ __('messages.full_name_placeholder') }}" autocomplete="name" required>
                        @error('name') <div class="form-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="phone">{{ __('messages.phone_number') }} *</label>
                        <input type="tel" inputmode="tel" id="phone" name="phone" class="form-control" value="{{ old('phone', $user->phone ?? '') }}" placeholder="01XXXXXXXXX" autocomplete="tel" required>
                        @error('phone') <div class="form-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="city">{{ __('messages.district_label') }}</label>
                        @php $selectedCity = old('city', $user->city ?? ''); @endphp
                        <select id="city" name="city" class="form-control">
                            <option value="">{{ __('messages.select_district') }}</option>
                            @foreach(($bdDistricts ?? \App\Services\CartService::bdDistricts()) as $dist)
                                <option value="{{ $dist }}" {{ $selectedCity === $dist ? 'selected' : '' }}>{{ $dist }}</option>
                            @endforeach
                        </select>
                        @error('city') <div class="form-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="address">{{ __('messages.full_address') }} *</label>
                        <textarea id="address" name="address" class="form-control" rows="3" placeholder="{{ __('messages.full_address_placeholder') }}" autocomplete="street-address" required>{{ old('address', $user->address ?? '') }}</textarea>
                        @error('address') <div class="form-error">{{ $message }}</div> @enderror
                    </div>

                    <div class="form-group">
                        <label for="notes">{{ __('messages.order_notes') }}</label>
                        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="{{ __('messages.order_notes_placeholder') }}">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>

            {{-- ORDER SUMMARY --}}
            <div>
                <div class="cart-summary">
                    <h2>{{ __('messages.order_summary') }}</h2>

                    @if(!empty($freeDeliveryThreshold) && $freeDeliveryThreshold > 0 && $subtotal > 0)
                        @php
                            $chkRemaining = max(0, $freeDeliveryThreshold - $subtotal);
                            $chkProgress = min(100, round(($subtotal / $freeDeliveryThreshold) * 100));
                        @endphp
                        <div class="cro-free-delivery-box" style="margin-bottom: 14px;">
                            <div class="cro-free-delivery-text {{ $chkRemaining <= 0 ? 'is-unlocked' : '' }}">
                                @if($chkRemaining <= 0)
                                    {!! __('messages.free_delivery_unlocked_short') !!}
                                @else
                                    {!! __('messages.free_delivery_add_more', ['amount' => number_format($chkRemaining, 0)]) !!}
                                @endif
                            </div>
                            <div class="cro-free-delivery-track">
                                <div class="cro-free-delivery-fill" style="width: {{ $chkProgress }}%;"></div>
                            </div>
                        </div>
                    @endif

                    @foreach($cartItems as $item)
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; padding-bottom:12px; border-bottom:1px solid var(--border-color);">
                            <div style="display:flex; align-items:center; gap:12px; flex:1;">
                                <div style="width:50px; height:50px; border-radius:8px; overflow:hidden; background:var(--bg-tertiary); flex-shrink:0;">
                                    @if(!empty($item['image_url']))
                                        <img src="{{ $item['image_url'] }}" alt="" style="width:100%; height:100%; object-fit:cover;">
                                    @else
                                        <div class="img-placeholder" style="font-size:1.2rem;">🛍️</div>
                                    @endif
                                </div>
                                <div style="min-width:0;">
                                    <div style="font-size:0.85rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $item['name'] }}</div>
                                    @if(!empty($item['subtitle']))
                                        <div style="font-size:0.72rem; color:var(--text-secondary);">{{ $item['subtitle'] }}</div>
                                    @endif
                                    @if(!empty($item['bottle_type']))
                                        <div style="margin:3px 0;">
                                            <span class="bottle-type-badge {{ $item['bottle_type'] === 'roll_on' ? 'is-roll-on' : 'is-spray' }}">
                                                {{ $item['bottle_type'] === 'roll_on' ? '🫧 ' . __('messages.bottle_type_roll_on') : '💨 ' . __('messages.bottle_type_spray') }}
                                            </span>
                                        </div>
                                    @endif
                                    <div style="font-size:0.75rem; color:var(--text-muted);">{{ __('messages.qty_short') }} {{ $item['quantity'] }}</div>
                                </div>
                            </div>
                            <div style="font-weight:600; white-space:nowrap;">৳{{ number_format($item['total'], 2) }}</div>
                        </div>
                    @endforeach

                    {{-- PROMO CODE BOX (AJAX to avoid nested form) --}}
                    <div style="margin: 12px 0 14px; padding: 10px 12px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color);">
                        <div style="font-size: 0.78rem; font-weight: 700; color: var(--text-secondary); margin-bottom: 6px;">🎟️ {{ __('messages.promo_code') }}</div>
                        @if(!empty($couponCode))
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 10px; border-radius:8px; background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.35);">
                                <span style="font-size:0.82rem; font-weight:700; color:#34d399;">✓ {{ $couponCode }} (-৳{{ number_format($discount ?? 0, 2) }})</span>
                                <button type="button" onclick="removeFullCheckoutCoupon()" style="background:none; border:none; color:#f87171; font-size:0.78rem; font-weight:700; cursor:pointer; text-decoration:underline;">{{ __('messages.remove') }}</button>
                            </div>
                        @else
                            <div style="display:flex; gap:8px;">
                                <input type="text" id="checkoutCouponCode" class="form-control" placeholder="{{ __('messages.promo_placeholder') }}" style="flex:1; padding:8px 10px; font-size:0.84rem; text-transform:uppercase;">
                                <button type="button" onclick="applyFullCheckoutCoupon(this)" class="btn btn-outline btn-sm" style="white-space:nowrap; font-weight:700;">{{ __('messages.apply') }}</button>
                            </div>
                            <div id="checkoutCouponMsg" style="font-size:0.76rem; margin-top:5px; display:none;"></div>
                        @endif
                    </div>

                    <div class="cart-summary-row">
                        <span>{{ __('messages.subtotal') }}</span>
                        <span>৳{{ number_format($subtotal, 2) }}</span>
                    </div>
                    @if(($discount ?? 0) > 0)
                        <div class="cart-summary-row" style="color: #34d399; font-weight: 700;">
                            <span>{{ __('messages.discount') }} ({{ $couponCode }})</span>
                            <span>-৳{{ number_format($discount, 2) }}</span>
                        </div>
                    @endif
                    <div class="cart-summary-row">
                        <span>{{ __('messages.shipping') }}</span>
                        <span>{{ $shipping == 0 ? __('messages.free') : '৳' . number_format($shipping, 2) }}</span>
                    </div>
                    <div class="cart-summary-row total">
                        <span>{{ __('messages.total') }}</span>
                        <span>৳{{ number_format($total, 2) }}</span>
                    </div>

                    <div class="payment-method-card" style="margin-top:20px;">
                        <div class="payment-icon">💰</div>
                        <div class="payment-info">
                            <h3>{{ __('messages.cash_on_delivery') }}</h3>
                            <p>{{ __('messages.cod_pay_when_receive', ['amount' => '৳' . number_format($total, 2)]) }}</p>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block btn-lg" style="font-weight: 800;">
                        {{ __('messages.confirm_order_cod') }} — ৳{{ number_format($total, 2) }}
                    </button>

                    <p style="text-align:center; margin-top:12px; font-size:0.75rem; color:var(--text-muted);">
                        {{ __('messages.checkout_terms') }}
                    </p>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@php
    $checkoutContents = collect($cartItems ?? [])->map(fn($item) => [
        'id' => (string) ($item['capi_id'] ?? ($item['product']->id ?? '')),
        'quantity' => (int) ($item['quantity'] ?? 1),
        'item_price' => (float) ($item['price'] ?? 0),
    ])->filter(fn($c) => $c['id'] !== '')->values()->toArray();
@endphp
<script>
    if (typeof fbq === 'function') {
        fbq('track', 'InitiateCheckout', {
            value: {{ (float) $total }},
            currency: 'BDT',
            content_ids: {!! json_encode(array_column($checkoutContents, 'id')) !!},
            contents: {!! json_encode($checkoutContents) !!},
            content_type: 'product',
            num_items: {{ (int) collect($cartItems ?? [])->sum('quantity') }}
        }, { eventID: '{{ $eventId }}' });
    }
    if (typeof gtag === 'function') {
        gtag('event', 'begin_checkout', {
            currency: 'BDT',
            value: {{ (float) $total }},
            items: {!! json_encode(array_map(fn($c) => ['item_id' => $c['id'], 'price' => $c['item_price'], 'quantity' => $c['quantity']], $checkoutContents)) !!}
        });
    }
    function applyFullCheckoutCoupon(btn) {
        const input = document.getElementById('checkoutCouponCode');
        const msg = document.getElementById('checkoutCouponMsg');
        const code = (input?.value || '').trim();
        if (!code) return;
        if (btn) btn.disabled = true;
        fetch('{{ route("cart.coupon.apply") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ code })
        })
        .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
        .then(({ ok, data }) => {
            if (ok && data.success) {
                window.location.reload();
            } else {
                if (msg) {
                    msg.style.display = 'block';
                    msg.style.color = '#f87171';
                    msg.textContent = data.message || 'Invalid coupon code.';
                }
                if (btn) btn.disabled = false;
            }
        })
        .catch(() => { if (btn) btn.disabled = false; });
    }

    function removeFullCheckoutCoupon() {
        fetch('{{ route("cart.coupon.remove") }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(() => window.location.reload());
    }

    document.addEventListener('DOMContentLoaded', function () {
        const checkoutForm = document.querySelector('.checkout-page form[action*="/checkout"]');
        if (!checkoutForm) return;

        // Auto-fill promo code copied from Popup Banner
        try {
            const savedPromo = sessionStorage.getItem('nawarika_saved_promo');
            const ckCouponInput = document.getElementById('checkoutCouponCode');
            if (savedPromo && ckCouponInput && !ckCouponInput.value) {
                ckCouponInput.value = savedPromo;
            }
        } catch (e) {}

        // Returning-buyer autofill (populates only empty fields)
        try {
            const saved = JSON.parse(localStorage.getItem('nawarika_buyer_v1') || 'null');
            if (saved && typeof saved === 'object') {
                ['name', 'phone', 'city', 'address'].forEach(field => {
                    const el = checkoutForm.querySelector(`[name="${field}"]`);
                    if (el && !el.value && saved[field]) el.value = saved[field];
                });
            }
        } catch (e) {}

        checkoutForm.addEventListener('submit', function () {
            try {
                const payload = {
                    name: checkoutForm.querySelector('[name="name"]')?.value || '',
                    phone: checkoutForm.querySelector('[name="phone"]')?.value || '',
                    city: checkoutForm.querySelector('[name="city"]')?.value || '',
                    address: checkoutForm.querySelector('[name="address"]')?.value || ''
                };
                if (payload.phone || payload.name) {
                    localStorage.setItem('nawarika_buyer_v1', JSON.stringify(payload));
                }
            } catch (e) {}
        });

        let matchTimer = null;
        checkoutForm.querySelectorAll('input[name="name"], input[name="phone"], input[name="email"], select[name="city"], textarea[name="address"]').forEach(el => {
            el.addEventListener('blur', () => {
                if (window.syncMetaCustomerMatch) window.syncMetaCustomerMatch(checkoutForm);
            });
            el.addEventListener('input', () => {
                clearTimeout(matchTimer);
                matchTimer = setTimeout(() => {
                    if (window.syncMetaCustomerMatch) window.syncMetaCustomerMatch(checkoutForm);
                }, 700);
            });
        });
    });
</script>
@endpush
