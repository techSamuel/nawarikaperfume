@extends('layouts.app')
@section('title', 'Checkout')
@section('meta_robots', 'noindex, nofollow')

@section('content')
<div class="container checkout-page">
    <h1>Checkout</h1>

    <form action="{{ route('checkout.store') }}" method="POST" id="fullCheckoutForm" onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Placing Order...';}">
        @csrf
        <div class="checkout-layout">
            {{-- SHIPPING FORM --}}
            <div>
                <div class="form-card">
                    <h2>Delivery Details / ডেলিভারি তথ্য</h2>
                    <div style="display:flex; align-items:center; gap:10px; padding:10px 14px; margin-bottom:18px; border-radius:8px; background:rgba(16, 185, 129, 0.08); border:1px solid rgba(16, 185, 129, 0.28); font-size:0.82rem; color:#d1fae5;">
                        <span style="font-size:1.25rem;">💵</span>
                        <div>
                            <strong>Cash on Delivery (Pay ৳0 Now)</strong><br>
                            <span style="color:var(--text-secondary); font-size:0.76rem;">অগ্রিম পেমেন্ট লাগবে না • পণ্য হাতে পেয়ে চেক করে টাকা পরিশোধ করুন</span>
                        </div>
                    </div>
                    @if(!empty($settings['checkout_warning_text']))
                        <div class="alert alert-warning" style="margin-bottom: 24px; font-size: 0.85rem;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            <div>{{ $settings['checkout_warning_text'] }}</div>
                        </div>
                    @endif
                    <div class="form-group">
                        <label for="name">Full Name / আপনার নাম *</label>
                        <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $user->name ?? '') }}" placeholder="আপনার সম্পূর্ণ নাম লিখুন" autocomplete="name" required>
                        @error('name') <div class="form-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number / মোবাইল নম্বর *</label>
                        <input type="tel" inputmode="tel" id="phone" name="phone" class="form-control" value="{{ old('phone', $user->phone ?? '') }}" placeholder="01XXXXXXXXX" autocomplete="tel" required>
                        @error('phone') <div class="form-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="address">Full Address / সম্পূর্ণ ঠিকানা *</label>
                        <textarea id="address" name="address" class="form-control" rows="3" placeholder="বাসা/ফ্ল্যাট, রোড, এলাকা, থানা, জেলা..." autocomplete="street-address" required>{{ old('address', $user->address ?? '') }}</textarea>
                        @error('address') <div class="form-error">{{ $message }}</div> @enderror
                    </div>

                    <div class="form-group">
                        <label for="notes">Order Notes (Optional)</label>
                        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="যেকোনো নির্দেশনা (ঐচ্ছিক)...">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>

            {{-- ORDER SUMMARY --}}
            <div>
                <div class="cart-summary">
                    <h2>Order Summary</h2>

                    @if(!empty($freeDeliveryThreshold) && $freeDeliveryThreshold > 0 && $subtotal > 0)
                        @php
                            $chkRemaining = max(0, $freeDeliveryThreshold - $subtotal);
                            $chkProgress = min(100, round(($subtotal / $freeDeliveryThreshold) * 100));
                        @endphp
                        <div style="margin-bottom: 14px; padding: 10px 12px; border-radius: 8px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3);">
                            <div style="font-size: 0.79rem; font-weight: 700; color: {{ $chkRemaining <= 0 ? '#34d399' : 'var(--text-primary)' }}; margin-bottom: 6px;">
                                @if($chkRemaining <= 0)
                                    🎉 FREE Delivery Unlocked!
                                @else
                                    🚚 Add <strong>৳{{ number_format($chkRemaining, 0) }}</strong> more to unlock <strong>FREE Delivery</strong>!
                                @endif
                            </div>
                            <div style="height: 6px; border-radius: 999px; background: rgba(255,255,255,0.1); overflow: hidden;">
                                <div style="width: {{ $chkProgress }}%; height: 100%; background: linear-gradient(90deg, #10b981, #34d399);"></div>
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
                                    <div style="font-size:0.75rem; color:var(--text-muted);">Qty: {{ $item['quantity'] }}</div>
                                </div>
                            </div>
                            <div style="font-weight:600; white-space:nowrap;">৳{{ number_format($item['total'], 2) }}</div>
                        </div>
                    @endforeach

                    <div class="cart-summary-row">
                        <span>Subtotal</span>
                        <span>৳{{ number_format($subtotal, 2) }}</span>
                    </div>
                    <div class="cart-summary-row">
                        <span>Shipping</span>
                        <span>{{ $shipping == 0 ? 'Free' : '৳' . number_format($shipping, 2) }}</span>
                    </div>
                    <div class="cart-summary-row total">
                        <span>Total</span>
                        <span>৳{{ number_format($total, 2) }}</span>
                    </div>

                    <div class="payment-method-card" style="margin-top:20px;">
                        <div class="payment-icon">💰</div>
                        <div class="payment-info">
                            <h3>Cash on Delivery</h3>
                            <p>Pay ৳{{ number_format($total, 2) }} when you receive your order</p>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block btn-lg" style="font-weight: 800;">
                        ✅ Confirm Order (COD) — ৳{{ number_format($total, 2) }}
                    </button>

                    <p style="text-align:center; margin-top:12px; font-size:0.75rem; color:var(--text-muted);">
                        By placing your order, you agree to our terms and conditions.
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
    document.addEventListener('DOMContentLoaded', function () {
        const checkoutForm = document.querySelector('.checkout-page form[action*="/checkout"]');
        if (!checkoutForm) return;
        let matchTimer = null;
        checkoutForm.querySelectorAll('input[name="name"], input[name="phone"], input[name="email"], textarea[name="address"]').forEach(el => {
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
