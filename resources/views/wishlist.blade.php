@extends('layouts.app')

@section('title', __('messages.my_wishlist'))
@section('meta_robots', 'noindex, nofollow')

@section('content')
<div class="container" style="padding: 40px 20px; min-height: 60vh;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">
        <div>
            <h1 style="font-size: clamp(1.5rem, 4vw, 2rem); font-weight: 700; color: var(--text-primary); margin: 0 0 6px 0;">{{ __('messages.my_wishlist') }}</h1>
            <p style="color: var(--text-secondary); margin: 0; font-size: 0.92rem;">{{ __('messages.wishlist_subtitle') }}</p>
        </div>
        <a href="{{ route('shop') }}" class="btn btn-outline btn-sm">{{ __('messages.continue_shopping') }} →</a>
    </div>

    @if($wishlistItems->count() > 0)
        <div class="product-grid">
            @foreach($wishlistItems as $item)
                @php $product = $item->product; @endphp
                @if($product)
                    <div class="product-card" id="wishlist-item-{{ $product->id }}" style="display: flex; flex-direction: column; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); overflow: hidden; position: relative;">
                        <button type="button" onclick="removeFromWishlist({{ $product->id }})" title="Remove from wishlist" 
                                style="position: absolute; top: 12px; right: 12px; z-index: 10; background: rgba(0,0,0,0.5); border: none; border-radius: 50%; width: 34px; height: 34px; display: flex; align-items: center; justify-content: center; color: #fff; cursor: pointer; transition: all 0.2s ease;">
                            ✕
                        </button>

                        <a href="{{ route('product.show', $product->slug) }}" style="display: flex; align-items: center; justify-content: center; width: 100%; aspect-ratio: 1; flex-shrink: 0; background: var(--bg-secondary); overflow: hidden;">
                            @if($product->image)
                                <img src="{{ asset('uploads/' . $product->image) }}" alt="{{ $product->name }}" style="width: 100%; height: 100%; object-fit: contain; display: block; transition: transform 0.3s ease;">
                            @else
                                <div style="display: flex; align-items: center; justify-content: center; height: 100%; font-size: 3rem; color: var(--text-muted);">🛍️</div>
                            @endif
                        </a>

                        <div class="product-card-body product-card-body-pad">
                            <div style="font-size: 0.72rem; color: var(--accent-primary); text-transform: uppercase; font-weight: 700; margin-bottom: 5px;">
                                {{ $product->category->name ?? 'General' }}
                            </div>
                            <h3 class="product-card-title" style="font-size: 1rem; font-weight: 600; margin: 0 0 8px 0; line-height: 1.3;">
                                <a href="{{ route('product.show', $product->slug) }}" style="color: var(--text-primary); text-decoration: none;">
                                    {{ $product->translated_name }}
                                </a>
                            </h3>
                            <div class="product-card-price" style="display: flex; align-items: center; gap: 6px; margin-bottom: 14px;">
                                <span class="price-current" style="font-size: 1.1rem; font-weight: 700; color: var(--accent-primary);">৳{{ number_format($product->display_price, 2) }}</span>
                                @if($product->isOnSale())
                                    <span class="price-original" style="font-size: 0.85rem; text-decoration: line-through; color: var(--text-muted);">৳{{ number_format($product->price, 2) }}</span>
                                @endif
                            </div>

                            <div style="margin-top: auto; display: flex; gap: 6px;">
                                @if($product->isInStock())
                                    <form action="{{ route('cart.add', $product->id) }}" method="POST" style="flex: 1;">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-block product-card-cta-btn" style="border-radius: var(--radius-sm);">
                                            {{ __('messages.buy') }}
                                        </button>
                                    </form>
                                @else
                                    <button disabled class="btn btn-outline btn-block product-card-cta-btn" style="opacity: 0.6;">
                                        {{ __('messages.out_of_stock') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @else
        <div style="text-align: center; padding: 80px 20px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); margin-top: 20px;">
            <div style="font-size: 3.5rem; margin-bottom: 16px;">🤍</div>
            <h2 style="font-size: 1.5rem; color: var(--text-primary); margin-bottom: 10px;">{{ __('messages.wishlist_empty_title') }}</h2>
            <p style="color: var(--text-secondary); max-width: 450px; margin: 0 auto 24px auto;">
                {{ __('messages.wishlist_empty_desc') }}
            </p>
            <a href="{{ route('shop') }}" class="btn btn-primary" style="padding: 12px 28px; font-size: 1rem;">
                {{ __('messages.start_exploring') }}
            </a>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    function removeFromWishlist(productId) {
        fetch(`/wishlist/remove/${productId}`, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const el = document.getElementById(`wishlist-item-${productId}`);
                if (el) el.remove();

                const badge = document.getElementById('navWishlistBadge');
                if (badge) {
                    badge.textContent = data.count;
                    badge.style.display = data.count > 0 ? 'inline-flex' : 'none';
                }

                showToast(data.message || @json(__('messages.removed_from_wishlist')), 'info');

                if (data.count === 0) {
                    location.reload();
                }
            }
        })
        .catch(() => {
            showToast(@json(__('messages.failed_remove_item')), 'error');
        });
    }
</script>
@endpush
