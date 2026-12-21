@extends('layouts.app')
@section('title', __('messages.my_orders'))

@section('content')
<div class="container account-page">
    <h1>{{ __('messages.my_orders') }}</h1>

    @if($orders->count() > 0)
        <div class="table-wrapper table-responsive-scroll">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('messages.order_hash') }}</th>
                        <th>{{ __('messages.date') }}</th>
                        <th>{{ __('messages.items') }}</th>
                        <th>{{ __('messages.total') }}</th>
                        <th>{{ __('messages.status') }}</th>
                        <th>{{ __('messages.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($orders as $order)
                        <tr>
                            <td style="font-weight:600;">{{ $order->order_number }}</td>
                            <td>{{ $order->created_at->format('M d, Y') }}</td>
                            <td>{{ $order->items->count() }} {{ $order->items->count() === 1 ? __('messages.item_singular') : __('messages.item_plural') }}</td>
                            <td style="font-weight:600;">৳{{ number_format($order->total, 2) }}</td>
                            <td><span class="badge {{ $order->status_badge }}">{{ \Illuminate\Support\Facades\Lang::has('messages.status_' . $order->status) ? __('messages.status_' . $order->status) : ucfirst($order->status) }}</span></td>
                            <td><a href="{{ route('account.order-detail', $order->order_number) }}" class="btn btn-outline btn-sm">{{ __('messages.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination-wrapper">
            {{ $orders->links() }}
        </div>
    @else
        <div class="empty-state">
            <div class="empty-icon">📦</div>
            <h3>{{ __('messages.no_orders_yet') }}</h3>
            <p>{{ __('messages.no_orders_desc') }}</p>
            <a href="{{ route('shop') }}" class="btn btn-primary">{{ __('messages.start_shopping') }}</a>
        </div>
    @endif
</div>
@endsection
