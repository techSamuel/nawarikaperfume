@extends('layouts.app')
@section('title', __('messages.shopping_cart'))
@section('meta_robots', 'noindex, nofollow')

@section('content')
@php $cartTotalQty = array_sum(array_column($cartItems, 'quantity')); @endphp
<div class="container cart-page">
    <h1>{{ __('messages.shopping_cart') }} <span style="font-size: 1.1rem; color: var(--accent-primary); font-weight: 600; margin-left: 8px;">({{ $cartTotalQty }} {{ $cartTotalQty === 1 ? __('messages.item_singular') : __('messages.item_plural') }})</span></h1>

    @if(count($cartItems) > 0)
        <div class="cart-layout">
            <div class="cart-items">
                @foreach($cartItems as $item)
                    <div class="cart-item">
                        <div class="cart-item-image">
                            @if(!empty($item['image_url']))
                                <img src="{{ $item['image_url'] }}" alt="{{ $item['name'] }}">
                            @else
                                <div class="img-placeholder">🛍️</div>
                            @endif
                        </div>
                        <div class="cart-item-info">
                            <h3><a href="{{ $item['url'] }}">{{ $item['name'] }}</a></h3>
                            @if(!empty($item['subtitle']))
                                <div style="font-size:0.8rem; color:var(--text-secondary); margin: 4px 0;">
                                    {{ $item['subtitle'] }}
                                </div>
                            @endif
                            <div class="cart-item-price">৳{{ number_format($item['price'], 2) }}</div>
                        </div>
                        <div class="cart-item-quantity">
                            <form action="{{ route('cart.update', $item['key']) }}" method="POST" style="display:flex; align-items:center; gap:8px;">
                                @csrf
                                @method('PATCH')
                                <input type="number" name="quantity" value="{{ $item['quantity'] }}" min="1" max="{{ $item['max_qty'] }}" onchange="this.form.submit()">
                            </form>
                        </div>
                        <div class="cart-item-total">৳{{ number_format($item['total'], 2) }}</div>
                        <form action="{{ route('cart.remove', $item['key']) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="cart-item-remove" title="Remove">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                            </button>
                        </form>
                    </div>
                @endforeach

                <div style="display:flex; justify-content:space-between; margin-top:8px;">
                    <form action="{{ route('cart.clear') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">{{ __('messages.clear_cart') }}</button>
                    </form>
                    <a href="{{ route('shop') }}" class="btn btn-outline btn-sm">{{ __('messages.continue_shopping_arrow') }}</a>
                </div>
            </div>

            <div class="cart-summary">
                <h2>{{ __('messages.order_summary') }}</h2>
                <div class="cart-summary-row">
                    <span>{{ __('messages.subtotal') }}</span>
                    <span>৳{{ number_format($subtotal, 2) }}</span>
                </div>
                <div class="cart-summary-row">
                    <span>{{ __('messages.shipping') }}</span>
                    <span>{{ $shipping == 0 ? __('messages.free') : '৳' . number_format($shipping, 2) }}</span>
                </div>
                @if(!empty($freeDeliveryThreshold) && $freeDeliveryThreshold > 0 && $subtotal > 0)
                    @php
                        $cartRemaining = max(0, $freeDeliveryThreshold - $subtotal);
                        $cartProgress = min(100, round(($subtotal / $freeDeliveryThreshold) * 100));
                    @endphp
                    <div class="cro-free-delivery-box" style="margin: 12px 0;">
                        <div class="cro-free-delivery-text {{ $cartRemaining <= 0 ? 'is-unlocked' : '' }}">
                            @if($cartRemaining <= 0)
                                {!! __('messages.free_delivery_unlocked_short') !!}
                            @else
                                {!! __('messages.free_delivery_add_more_short', ['amount' => number_format($cartRemaining, 0)]) !!}
                            @endif
                        </div>
                        <div class="cro-free-delivery-track">
                            <div class="cro-free-delivery-fill" style="width: {{ $cartProgress }}%;"></div>
                        </div>
                    </div>
                @endif
                <div class="cart-summary-row total">
                    <span>{{ __('messages.total_cod') }}</span>
                    <span>৳{{ number_format($total, 2) }}</span>
                </div>
                <div class="cod-badge" style="margin-top:14px; margin-bottom:16px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                    {{ __('messages.cod_pay_zero_cart') }}
                </div>
                <button type="button" onclick="if(typeof openCheckoutSidebar==='function'){openCheckoutSidebar();}else{window.location.href='{{ route('checkout.index') }}';}" class="btn btn-primary btn-block btn-lg" style="margin-bottom: 10px; font-weight: 800;">
                    {{ __('messages.quick_checkout_1step') }} — ৳{{ number_format($total, 2) }}
                </button>
                <a href="{{ route('checkout.index') }}" class="btn btn-outline btn-block">{{ __('messages.full_checkout_page') }}</a>
            </div>
        </div>
    @else
        <div class="cart-empty">
            <div style="font-size:4rem; margin-bottom:16px;">🛒</div>
            <h2>{{ __('messages.cart_empty_title') }}</h2>
            <p style="color:var(--text-secondary);">{{ __('messages.cart_empty_sub') }}</p>
            <a href="{{ route('shop') }}" class="btn btn-primary btn-lg">{{ __('messages.start_shopping') }}</a>
        </div>
    @endif
</div>
@endsection
