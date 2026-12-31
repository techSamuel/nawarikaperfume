@php $sidebarItemCount = array_sum(array_column($cartItems, 'quantity')); @endphp
<div class="sidebar-checkout-header">
    <h2>{{ __('messages.quick_checkout') }} <span
            style="font-size: 0.85rem; color: var(--accent-primary); background: var(--bg-primary); border: 1px solid var(--border-color); padding: 2px 10px; border-radius: var(--radius-full); font-weight: 700; margin-left: 8px; vertical-align: middle;">({{ $sidebarItemCount }}
            {{ $sidebarItemCount === 1 ? __('messages.item_singular') : __('messages.item_plural') }})</span></h2>
    <button type="button" class="close-sidebar-btn" onclick="closeCheckoutSidebar()">&times;</button>
</div>

<div class="sidebar-checkout-content" style="position: relative;">
    @if(empty($cartItems))
        <div style="text-align:center; padding: 40px 20px;">
            <div style="font-size:3rem; margin-bottom:16px;">🛒</div>
            <p style="color:var(--text-secondary); margin-bottom: 24px;">{{ __('messages.cart_empty') }}</p>
            <button type="button" class="btn btn-outline" onclick="closeCheckoutSidebar()">{{ __('messages.continue_shopping') }}</button>
        </div>
    @else
        <form action="{{ route('checkout.store') }}" method="POST" id="quickCheckoutForm" style="height: 100%; width: 100%;"
            onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent={{ json_encode(__('messages.placing_order')) }};}">
            @csrf

            <div style="height: 100%; overflow-y: auto; padding-bottom: 110px; -webkit-overflow-scrolling: touch;">

                {{-- FREE DELIVERY PROGRESS BAR --}}
                @if(!empty($freeDeliveryThreshold) && $freeDeliveryThreshold > 0)
                    @php
                        $remainingForFree = max(0, (float) $freeDeliveryThreshold - (float) $subtotal);
                        $freePct = min(100, round(((float) $subtotal / (float) $freeDeliveryThreshold) * 100));
                    @endphp
                    <div class="cro-free-delivery-box">
                        <div class="cro-free-delivery-text {{ $remainingForFree <= 0 ? 'is-unlocked' : '' }}">
                            @if($remainingForFree <= 0)
                                {!! __('messages.free_delivery_unlocked_congrats') !!}
                            @else
                                {!! __('messages.free_delivery_add_more', ['amount' => number_format($remainingForFree, 0)]) !!}
                            @endif
                        </div>
                        <div class="cro-free-delivery-track">
                            <div class="cro-free-delivery-fill" style="width: {{ $freePct }}%;"></div>
                        </div>
                    </div>
                @endif

                {{-- CART ITEMS SUMMARY --}}
                <div class="sidebar-cart-items">
                    @foreach($cartItems as $item)
                        <div class="sidebar-cart-item">
                            <div class="sidebar-cart-item-img">
                                @if(!empty($item['image_url']))
                                    <img src="{{ $item['image_url'] }}" alt="">
                                @else
                                    🛍️
                                @endif
                            </div>
                            <div class="sidebar-cart-item-info">
                                <div class="sidebar-cart-item-title">{{ $item['name'] }}</div>
                                @if(!empty($item['subtitle']))
                                    <div
                                        style="font-size: 0.72rem; color: var(--text-secondary); margin-top: 2px; line-height: 1.35;">
                                        {{ $item['subtitle'] }}</div>
                                @endif
                                @if(!empty($item['supports_roll_on']))
                                    @php $curBottle = ($item['bottle_type'] ?? 'spray') === 'roll_on' ? 'roll_on' : 'spray'; @endphp
                                    <div class="cart-bottle-switcher" role="group" aria-label="{{ __('messages.bottle_type_label') }}">
                                        <button type="button"
                                            class="cart-bottle-pill {{ $curBottle === 'spray' ? 'is-active' : '' }}"
                                            onclick="if('{{ $curBottle }}' !== 'spray') updateCartBottleType('{{ $item['key'] }}', 'spray')">
                                            💨 {{ __('messages.bottle_type_spray') }}
                                        </button>
                                        <button type="button"
                                            class="cart-bottle-pill is-roll-on {{ $curBottle === 'roll_on' ? 'is-active' : '' }}"
                                            onclick="if('{{ $curBottle }}' !== 'roll_on') updateCartBottleType('{{ $item['key'] }}', 'roll_on')">
                                            🫧 {{ __('messages.bottle_type_roll_on') }}
                                        </button>
                                    </div>
                                @elseif(($item['bottle_type'] ?? null) === 'roll_on')
                                    <div style="margin-top:4px;">
                                        <span class="bottle-type-badge is-roll-on">🫧 {{ __('messages.bottle_type_roll_on') }}</span>
                                    </div>
                                @endif
                                <div class="sidebar-cart-item-controls"
                                    style="display: flex; align-items: center; gap: 8px; margin-top: 6px;">
                                    <div
                                        style="display: flex; align-items: center; border: 1px solid var(--border-color); border-radius: 4px; overflow: hidden; background: var(--bg-card);">
                                        <button type="button"
                                            onclick="updateCartItem('{{ $item['key'] }}', {{ $item['quantity'] - 1 }})"
                                            style="padding: 2px 10px; background: none; border: none; cursor: pointer; font-weight: bold; color: var(--text-primary);">-</button>
                                        <span
                                            style="padding: 2px 8px; font-size: 0.85rem; font-weight: 600; min-width: 20px; text-align: center;">{{ $item['quantity'] }}</span>
                                        <button type="button"
                                            onclick="updateCartItem('{{ $item['key'] }}', {{ $item['quantity'] + 1 }})"
                                            style="padding: 2px 10px; background: none; border: none; cursor: pointer; font-weight: bold; color: var(--text-primary);">+</button>
                                    </div>
                                    <button type="button" onclick="removeCartItem('{{ $item['key'] }}')"
                                        style="color: #ef4444; background: none; border: none; cursor: pointer; padding: 4px; display: flex; align-items: center;"
                                        title="Remove Item">
                                        <svg viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2"
                                            fill="none">
                                            <polyline points="3 6 5 6 21 6"></polyline>
                                            <path
                                                d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2">
                                            </path>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <div class="sidebar-cart-item-price">
                                ৳{{ number_format($item['total'], 2) }}
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="sidebar-cart-totals">
                    {{-- PROMO CODE BOX (AJAX, no nested form) --}}
                    <div style="margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px dashed var(--border-color);">
                        @if(!empty($couponCode))
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 9px; border-radius:7px; background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.35);">
                                <span style="font-size:0.78rem; font-weight:700; color:#34d399;">🎟️ {{ $couponCode }} (-৳{{ number_format($discount ?? 0, 0) }})</span>
                                <button type="button" onclick="removeSidebarCoupon()" style="background:none; border:none; color:#f87171; font-size:0.75rem; font-weight:700; cursor:pointer; text-decoration:underline;">{{ __('messages.remove') }}</button>
                            </div>
                        @else
                            <div style="display:flex; gap:6px;">
                                <input type="text" id="sidebarCouponCode" class="form-control" placeholder="{{ __('messages.promo_placeholder') }}" style="flex:1; padding:6px 10px; font-size:0.8rem; text-transform:uppercase;">
                                <button type="button" onclick="applySidebarCoupon(this)" class="btn btn-outline btn-sm" style="padding:6px 12px; font-size:0.78rem; font-weight:700;">{{ __('messages.apply') }}</button>
                            </div>
                            <div id="sidebarCouponMsg" style="font-size:0.74rem; margin-top:4px; display:none;"></div>
                        @endif
                    </div>

                    <div class="sidebar-cart-row">
                        <span>{{ __('messages.subtotal') }}</span>
                        <span>৳{{ number_format($subtotal, 2) }}</span>
                    </div>
                    @if(($discount ?? 0) > 0)
                        <div class="sidebar-cart-row" style="color: #34d399; font-weight: 700;">
                            <span>{{ __('messages.discount') }} ({{ $couponCode }})</span>
                            <span>-৳{{ number_format($discount, 2) }}</span>
                        </div>
                    @endif
                    <div class="sidebar-cart-row">
                        <span>{{ __('messages.shipping') }}</span>
                        <span
                            style="{{ $shipping == 0 ? 'color:#34d399; font-weight:700;' : '' }}">{{ $shipping == 0 ? __('messages.free_upper') : '৳' . number_format($shipping, 2) }}</span>
                    </div>
                    <div class="sidebar-cart-row total">
                        <span>{{ __('messages.total_cash_on_delivery') }}</span>
                        <span>৳{{ number_format($total, 2) }}</span>
                    </div>
                </div>

                {{-- ONE-CLICK MINI UPSELL STRIP --}}
                @if(isset($upsellProducts) && $upsellProducts->count() > 0)
                    <div class="cro-upsell-box">
                        <div class="cro-upsell-title">
                            {{ __('messages.upsell_title') }}
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 8px;">
                            @foreach($upsellProducts as $up)
                                <div
                                    style="display: flex; align-items: center; gap: 10px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; padding: 6px 8px;">
                                    <div
                                        style="width: 36px; height: 36px; border-radius: 6px; overflow: hidden; background: var(--bg-secondary); flex-shrink: 0; display: flex; align-items: center; justify-content: center;">
                                        @if($up->image)
                                            <img src="{{ asset('uploads/' . $up->image) }}" alt="{{ $up->name }}"
                                                style="width: 100%; height: 100%; object-fit: cover;">
                                        @else
                                            🧴
                                        @endif
                                    </div>
                                    <div style="flex: 1; min-width: 0;">
                                        <div
                                            style="font-size: 0.78rem; font-weight: 700; color: var(--text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                            {{ $up->translated_name }}</div>
                                        <div style="font-size: 0.72rem; color: var(--accent-primary); font-weight: 700;">
                                            ৳{{ number_format($up->display_price, 0) }}</div>
                                    </div>
                                    <button type="button" onclick="quickUpsellAdd({{ $up->id }}, this)" class="cro-upsell-btn">
                                        {{ __('messages.upsell_add') }}
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- ZERO-RISK COD TRUST BADGE --}}
                <div class="cro-cod-banner">
                    <span style="font-size: 1.2rem; flex-shrink: 0;">💵</span>
                    <div>
                        <strong>{{ __('messages.cod_pay_zero_banner') }}</strong><br>
                        <span style="color: var(--text-secondary); font-size: 0.72rem;">{{ __('messages.cod_pay_zero_sub') }}</span>
                    </div>
                </div>

                {{-- SHIPPING FORM --}}
                <div class="sidebar-shipping-form">
                    <h3
                        style="margin-bottom: 14px; font-size: 1.05rem; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                        {{ __('messages.delivery_details') }}</h3>

                    @if(isset($settings['checkout_warning_text']) && !empty($settings['checkout_warning_text']))
                        <div class="alert alert-warning" style="margin-bottom: 14px; font-size: 0.8rem; padding: 10px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                style="flex-shrink:0;">
                                <path
                                    d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z">
                                </path>
                                <line x1="12" y1="9" x2="12" y2="13"></line>
                                <line x1="12" y1="17" x2="12.01" y2="17"></line>
                            </svg>
                            <div>{{ $settings['checkout_warning_text'] }}</div>
                        </div>
                    @endif

                    <div class="form-group">
                        <label for="sidebar_name">{{ __('messages.full_name') }} *</label>
                        <input type="text" id="sidebar_name" name="name" class="form-control"
                            value="{{ auth()->user()?->name }}" placeholder="{{ __('messages.full_name_placeholder') }}" autocomplete="name"
                            required>
                    </div>
                    <div class="form-group">
                        <label for="sidebar_phone">{{ __('messages.phone_number') }} *</label>
                        <input type="tel" inputmode="tel" id="sidebar_phone" name="phone" class="form-control"
                            value="{{ auth()->user()?->phone }}" placeholder="01XXXXXXXXX" autocomplete="tel" required>
                    </div>
                    <div class="form-group">
                        <label for="sidebar_city">{{ __('messages.district_label') }}</label>
                        <select id="sidebar_city" name="city" class="form-control">
                            <option value="">{{ __('messages.select_district') }}</option>
                            @foreach(($bdDistricts ?? \App\Services\CartService::bdDistricts()) as $dist)
                                <option value="{{ $dist }}" {{ (auth()->user()?->city ?? '') === $dist ? 'selected' : '' }}>{{ $dist }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="sidebar_address">{{ __('messages.full_address') }} *</label>
                        <textarea id="sidebar_address" name="address" class="form-control" rows="2"
                            placeholder="{{ __('messages.full_address_placeholder') }}" autocomplete="street-address"
                            required>{{ auth()->user()?->address }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="sidebar_notes">{{ __('messages.order_notes') }}</label>
                        <textarea id="sidebar_notes" name="notes" class="form-control" rows="2"
                            placeholder="{{ __('messages.order_notes_placeholder') }}"></textarea>
                    </div>
                </div>
            </div>

            <div class="sidebar-checkout-footer"
                style="position: absolute; bottom: 0; left: 0; right: 0; background: var(--bg-secondary); z-index: 10; box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.25);">
                <button type="submit" class="btn btn-primary btn-block btn-lg"
                    style="border-radius: 0; margin: 0; padding: 17px; box-shadow: none; font-weight: 800;">
                    {{ __('messages.confirm_order_cod') }} — ৳{{ number_format($total, 2) }}
                </button>
            </div>
        </form>
    @endif
</div>

@if(!empty($eventId) && !empty($cartItems))
    @php
        $sidebarContents = array_values(array_map(fn($item) => [
            'id' => (string) $item['capi_id'],
            'quantity' => (int) $item['quantity'],
            'item_price' => (float) $item['price'],
        ], $cartItems));
    @endphp
    <div id="sidebar-capi-meta" data-event-id="{{ $eventId }}" data-total="{{ (float) $total }}"
        data-content-ids='{!! json_encode(array_values(array_map(fn($item) => (string) $item["capi_id"], $cartItems))) !!}'
        data-contents='{!! json_encode($sidebarContents) !!}'
        data-num-items="{{ (int) array_sum(array_column($cartItems, 'quantity')) }}" style="display:none;"></div>
@endif