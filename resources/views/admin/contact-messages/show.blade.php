@extends('admin.layouts.app')
@section('title', 'View Message')
@section('page_title', 'Contact Message')

@section('header_actions')
    <a href="{{ route('admin.contact-messages.index') }}" class="btn btn-outline btn-sm">← Back to Messages</a>
@endsection

@section('content')
<div class="admin-card">
    <div class="admin-card-header">
        <h2>{{ $message->subject }}</h2>
        <span class="badge {{ $message->is_read ? 'badge-secondary' : 'badge-info' }}">
            {{ $message->is_read ? 'Read' : 'New' }}
        </span>
    </div>
    <div class="admin-card-body">
        <div class="order-detail-grid" style="margin-bottom: 20px;">
            <div class="order-info-card">
                <h3>Sender</h3>
                <div class="order-info-row"><span>Name</span><span>{{ $message->name }}</span></div>
                <div class="order-info-row">
                    <span>Email</span>
                    <span><a href="mailto:{{ $message->email }}" style="color: var(--accent-primary);">{{ $message->email }}</a></span>
                </div>
                @if($message->phone)
                    <div class="order-info-row"><span>Phone</span><span>{{ $message->phone }}</span></div>
                @endif
            </div>
            <div class="order-info-card">
                <h3>Details</h3>
                <div class="order-info-row"><span>Received</span><span>{{ $message->created_at->format('M d, Y h:i A') }}</span></div>
                <div class="order-info-row"><span>Subject</span><span>{{ $message->subject }}</span></div>
            </div>
        </div>

        <div style="padding: 18px; border-radius: var(--radius-md); background: var(--bg-tertiary); border: 1px solid var(--border-color); line-height: 1.7; color: var(--text-primary); word-break: break-word;">
            {!! nl2br(e($message->message)) !!}
        </div>

        <div style="margin-top: 20px; display: flex; flex-wrap: wrap; gap: 10px;">
            <a href="mailto:{{ $message->email }}?subject={{ rawurlencode('Re: ' . $message->subject) }}" class="btn btn-primary btn-sm">
                ✉️ Reply via Email
            </a>
            <form action="{{ route('admin.contact-messages.destroy', $message->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this message?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">🗑️ Delete Message</button>
            </form>
        </div>
    </div>
</div>
@endsection
