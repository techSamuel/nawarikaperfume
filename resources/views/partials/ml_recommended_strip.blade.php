@if(isset($personalizedProducts) && $personalizedProducts->count() > 0)
@php $isCompactMl = !empty($compact); @endphp
<section class="{{ $isCompactMl ? 'ml-reco-compact-wrap' : 'section ml-reco-section' }}" id="mlRecommendedSection">
    @if(!$isCompactMl)<div class="container">@endif
        <div style="display:flex; align-items:flex-end; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:{{ $isCompactMl ? '14px' : '22px' }};">
            <div>
                <span style="display:inline-flex; align-items:center; gap:5px; font-size:0.72rem; font-weight:800; letter-spacing:0.5px; text-transform:uppercase; padding:3px 10px; border-radius:999px; background:rgba(139,92,246,0.14); color:#a78bfa; border:1px solid rgba(139,92,246,0.32); margin-bottom:6px;">
                    ✨ {{ __('messages.ml_picked_for_you_title') }}
                </span>
                @if(!$isCompactMl)
                    <h2 style="margin:0; font-size:clamp(1.3rem, 3vw, 1.8rem); font-weight:900; color:var(--text-primary); line-height:1.28;">
                        {{ __('messages.ml_picked_for_you_title') }}
                    </h2>
                @endif
                <p style="margin:3px 0 0; font-size:0.84rem; color:var(--text-secondary);">
                    {{ __('messages.ml_picked_for_you_sub') }}
                </p>
            </div>
        </div>

        <div class="product-grid {{ $isCompactMl ? 'ml-reco-compact-grid' : '' }}">
            @foreach($personalizedProducts as $recProduct)
                <div class="product-card animate-fade-in-up" style="border-color: color-mix(in srgb, var(--accent-primary) 28%, var(--border-color));">
                    <a href="{{ route('product.show', $recProduct->slug) }}" class="product-card-image">
                        @if($recProduct->image)
                            <img src="{{ asset('uploads/' . $recProduct->image) }}" alt="{{ $recProduct->translated_name }}" width="400" height="400" loading="lazy" decoding="async">
                        @else
                            <div class="img-placeholder">🧴</div>
                        @endif
                        @if($recProduct->isOnSale())
                            <span class="product-card-badge badge-sale">-{{ $recProduct->discount_percent }}%</span>
                        @endif
                        @if($recProduct->getAttribute('ml_reason'))
                            <span style="position:absolute; left:8px; bottom:8px; max-width:calc(100% - 16px); padding:3px 8px; border-radius:999px; font-size:0.66rem; font-weight:800; background:rgba(15,23,42,0.84); color:#f8fafc; backdrop-filter:blur(6px); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                ✨ {{ $recProduct->getAttribute('ml_reason') }}
                            </span>
                        @endif
                    </a>
                    <div class="product-card-body product-card-body-pad">
                        @if($recProduct->gender_label || $recProduct->ml_label)
                            <div class="shop-card-meta-row" style="display:flex; flex-wrap:wrap; gap:4px; margin-bottom:6px;">
                                @if($recProduct->gender_label)
                                    <span class="pill-badge {{ $recProduct->gender === 'male' ? 'pill-male' : ($recProduct->gender === 'female' ? 'pill-female' : 'pill-unisex') }}" style="font-size:0.66rem; padding:2px 7px;">
                                        {{ $recProduct->gender === 'male' ? '♂' : ($recProduct->gender === 'female' ? '♀' : '⚧') }} {{ __('messages.' . strtolower($recProduct->gender)) }}
                                    </span>
                                @endif
                                @if($recProduct->ml_label)
                                    <span class="pill-badge pill-size" style="font-size:0.66rem; padding:2px 7px;">🧴 {{ $recProduct->ml_label }}</span>
                                @endif
                            </div>
                        @endif
                        <h3 class="product-card-title" style="margin-bottom:6px; font-size:0.98rem; font-weight:700;">
                            <a href="{{ route('product.show', $recProduct->slug) }}">{{ $recProduct->translated_name }}</a>
                        </h3>
                        <div class="product-card-price" style="margin-bottom:12px; display:flex; gap:6px; align-items:center;">
                            <span class="price-current" style="font-weight:800; font-size:1.05rem; color:var(--accent-primary);">৳{{ number_format($recProduct->display_price, 2) }}</span>
                            @if($recProduct->isOnSale())
                                <span class="price-original" style="text-decoration:line-through; color:var(--text-muted); font-size:0.82rem;">৳{{ number_format($recProduct->price, 2) }}</span>
                            @endif
                        </div>
                        <div class="product-card-actions" style="margin-top:auto; display:flex; gap:6px;">
                            <form action="{{ route('cart.add', $recProduct->id) }}" method="POST" style="flex:1; min-width:0;">
                                @csrf
                                <input type="hidden" name="quantity" value="1">
                                <button type="submit" class="btn btn-primary btn-block product-card-cta-btn">
                                    {{ __('messages.buy') }}
                                </button>
                            </form>
                            <button type="button" onclick="toggleWishlist({{ $recProduct->id }}, this)" class="btn btn-outline product-card-wish-btn" title="{{ __('messages.wishlist') }}" aria-label="{{ __('messages.add_to_wishlist') }}">
                                <svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @if(!$isCompactMl)</div>@endif
</section>
@endif
