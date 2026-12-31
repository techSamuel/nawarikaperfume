@extends('layouts.app')
@section('title', __('messages.order_word') . ' ' . $order->order_number)

@section('content')
<div class="container account-page">
    <div style="display:flex; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:24px;">
        <a href="{{ route('account.orders') }}" class="btn btn-outline btn-sm">{{ __('messages.back_to_orders') }}</a>
        <h1 style="margin:0; font-size:clamp(1.35rem, 4vw, 2rem);">{{ __('messages.order_word') }} {{ $order->order_number }}</h1>
        <span class="badge {{ $order->status_badge }}">{{ \Illuminate\Support\Facades\Lang::has('messages.status_' . $order->status) ? __('messages.status_' . $order->status) : ucfirst($order->status) }}</span>
    </div>

    <div class="responsive-two-col" style="margin-bottom:24px;">
        <div class="form-card">
            <h2>{{ __('messages.order_info') }}</h2>
            <div class="product-meta" style="margin:0;">
                <div class="product-meta-item"><span>{{ __('messages.order_date') }}</span><span>{{ $order->created_at->format('M d, Y h:i A') }}</span></div>
                <div class="product-meta-item"><span>{{ __('messages.payment') }}</span><span style="color:var(--success);">{{ __('messages.cash_on_delivery') }}</span></div>
                <div class="product-meta-item"><span>{{ __('messages.subtotal') }}</span><span>৳{{ number_format($order->subtotal, 2) }}</span></div>
                <div class="product-meta-item"><span>{{ __('messages.shipping') }}</span><span>{{ $order->shipping == 0 ? __('messages.free') : '৳' . number_format($order->shipping, 2) }}</span></div>
                <div class="product-meta-item"><span>{{ __('messages.total') }}</span><span style="font-size:1.1rem;">৳{{ number_format($order->total, 2) }}</span></div>
            </div>
        </div>
        <div class="form-card">
            <h2>{{ __('messages.shipping_address') }}</h2>
            <p style="color:var(--text-secondary); line-height:1.9;">
                <strong>{{ $order->name }}</strong><br>
                📞 {{ $order->phone }}<br>
                📧 {{ $order->email }}<br>
                📍 {{ $order->address }}<br>
                {{ $order->city }}{{ $order->state ? ', ' . $order->state : '' }}{{ $order->zip ? ' - ' . $order->zip : '' }}
            </p>
            @if($order->notes)
                <p style="margin-top:12px; padding-top:12px; border-top:1px solid var(--border-color); color:var(--text-muted); font-size:0.85rem;">
                    <strong>{{ __('messages.notes') }}</strong> {{ $order->notes }}
                </p>
            @endif
        </div>
    </div>

    <div class="form-card">
        <h2>{{ __('messages.items') }}</h2>
        <div class="table-wrapper table-responsive-scroll" style="border:none;">
            <table>
                <thead>
                    <tr><th>{{ __('messages.product') }}</th><th>{{ __('messages.price') }}</th><th>{{ __('messages.quantity_col') }}</th><th>{{ __('messages.total') }}</th></tr>
                </thead>
                <tbody>
                    @foreach($order->items as $item)
                        <tr>
                            <td>
                                <div style="display:flex; align-items:center; gap:12px;">
                                    @if($item->product && $item->product->image)
                                        <div style="width:45px; height:45px; border-radius:8px; overflow:hidden; background:var(--bg-tertiary);">
                                            <img src="{{ asset('uploads/' . $item->product->image) }}" alt="" style="width:100%; height:100%; object-fit:cover;">
                                        </div>
                                    @endif
                                    <div>
                                        <span style="font-weight:600;">{{ $item->product_name }}</span>
                                        @if($item->resolved_bottle_type)
                                            <div style="margin-top:4px;">
                                                <span class="bottle-type-badge {{ $item->resolved_bottle_type === 'roll_on' ? 'is-roll-on' : 'is-spray' }}">
                                                    {{ $item->resolved_bottle_type === 'roll_on' ? '🫧 ' . __('messages.bottle_type_roll_on') : '💨 ' . __('messages.bottle_type_spray') }}
                                                </span>
                                            </div>
                                        @endif
                                        @if($item->resolved_share_url)
                                            <div style="margin-top:4px;">
                                                <a href="{{ $item->resolved_share_url }}" target="_blank" rel="noopener" style="font-size:0.74rem; font-weight:700; color:var(--accent-primary); text-decoration:none;">
                                                    🔗 {{ __('messages.offers_share_link') }} ↗
                                                </a>
                                            </div>
                                        @endif
                                    </div>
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
</div>
@endsection
