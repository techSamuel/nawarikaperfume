@extends('admin.layouts.app')
@section('title', 'Contact Messages')
@section('page_title', 'Contact Messages')

@section('content')
<div class="admin-card">
    <div class="admin-card-header">
        <h2>Inbox ({{ $messages->total() }})</h2>
    </div>
    <div class="admin-card-body no-padding">
        @if($messages->count() > 0)
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Sender</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($messages as $msg)
                        <tr style="{{ $msg->is_read ? '' : 'background: rgba(124, 58, 237, 0.06);' }}">
                            <td style="white-space: nowrap; font-size: 0.82rem; color: var(--text-muted);">
                                {{ $msg->created_at->format('M d, Y h:i A') }}
                            </td>
                            <td>
                                <div style="font-weight: {{ $msg->is_read ? '600' : '800' }}; color: var(--text-primary);">{{ $msg->name }}</div>
                                <div style="font-size: 0.76rem; color: var(--text-muted);">{{ $msg->email }}</div>
                            </td>
                            <td style="font-weight: {{ $msg->is_read ? '500' : '700' }};">
                                {{ Str::limit($msg->subject, 50) }}
                            </td>
                            <td>
                                @if($msg->is_read)
                                    <span class="badge badge-secondary">Read</span>
                                @else
                                    <span class="badge badge-info">New</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="{{ route('admin.contact-messages.show', $msg->id) }}" class="btn btn-outline btn-sm">View</a>
                                    <form action="{{ route('admin.contact-messages.destroy', $msg->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this message?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty-state">
                <div class="empty-icon">✉️</div>
                <h3>No contact messages yet</h3>
                <p>Messages submitted from your storefront Contact page will appear here.</p>
            </div>
        @endif
    </div>
</div>

<div class="pagination-wrapper">
    {{ $messages->links() }}
</div>
@endsection
