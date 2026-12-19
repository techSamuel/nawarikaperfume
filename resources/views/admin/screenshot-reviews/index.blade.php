@extends('admin.layouts.app')
@section('title', 'Screenshot Reviews')
@section('page_title', 'Global Screenshot Reviews')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">

    {{-- INFO BANNER --}}
    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 12px; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <span style="font-size: 1.6rem;">📸</span>
            <div>
                <h4 style="margin: 0; color: #fff; font-size: 1rem;">Global Customer Screenshot Reviews</h4>
                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.85rem;">
                    Screenshots uploaded here are global and appear in the <strong>Screenshot Reviews</strong> tab on every product page in a grid view with Next/Prev lightbox preview.
                </p>
            </div>
        </div>
        <div style="font-size: 0.85rem; color: #34d399; font-weight: 700; padding: 6px 14px; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 999px;">
            {{ $screenshots->where('is_active', true)->count() }} Active / {{ $screenshots->count() }} Total
        </div>
    </div>

    {{-- UPLOAD FORM CARD --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color);">
            <h3 style="margin: 0; font-size: 1.05rem;">Upload New Screenshot Reviews</h3>
        </div>
        <div class="admin-card-body">
            @if($errors->any())
                <div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 0.88rem;">
                    <strong>⚠️ Please fix the following errors:</strong>
                    <ul style="margin: 6px 0 0 18px; padding: 0;">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('admin.screenshot-reviews.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="form-row">
                    <div class="form-group">
                        <label for="screenshots">Screenshot Images * <small style="color:var(--text-muted);">(Select one or multiple)</small></label>
                        <input type="file" id="screenshots" name="screenshots[]" class="form-control" accept="image/*" multiple required onchange="previewScreenshotFiles(this)">
                        <small style="color: var(--text-muted); display: block; margin-top: 6px;">
                            Supports JPG, PNG, WEBP, GIF, AVIF (max 10MB each). You can select multiple screenshots at once.
                        </small>
                        @error('screenshots') <div class="form-error">{{ $message }}</div> @enderror
                        @error('screenshots.*') <div class="form-error">{{ $message }}</div> @enderror
                    </div>

                    <div class="form-group">
                        <label for="caption">Caption / Label <small style="color:var(--text-muted);">(Optional)</small></label>
                        <input type="text" id="caption" name="caption" class="form-control" value="{{ old('caption') }}" placeholder="e.g. Messenger / WhatsApp / Facebook Review">
                        <small style="color: var(--text-muted); display: block; margin-top: 6px;">
                            Optional short label applied to the uploaded batch (can also be edited per screenshot below).
                        </small>
                        @error('caption') <div class="form-error">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div id="uploadPreviewGrid" style="display: none; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 12px; margin-top: 12px; margin-bottom: 18px; padding: 12px; background: var(--bg-tertiary); border-radius: 8px; border: 1px dashed rgba(16, 185, 129, 0.4);"></div>

                <button type="submit" class="btn btn-primary" style="margin-top: 8px;">
                    📤 Upload Screenshot Reviews
                </button>
            </form>
        </div>
    </div>

    {{-- UPLOADED SCREENSHOTS GRID --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <h3 style="margin: 0; font-size: 1.05rem;">Uploaded Screenshot Reviews ({{ $screenshots->count() }})</h3>
            <span style="font-size: 0.8rem; color: var(--text-muted);">Ordered by Serial # (lowest number shows first)</span>
        </div>
        <div class="admin-card-body">
            @if($screenshots->count() > 0)
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 18px;">
                    @foreach($screenshots as $shot)
                        <div style="background: var(--bg-tertiary); border: 1px solid {{ $shot->is_active ? 'var(--border-color)' : 'rgba(239, 68, 68, 0.35)' }}; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; opacity: {{ $shot->is_active ? '1' : '0.65' }};">
                            <div style="position: relative; aspect-ratio: 4 / 5; background: #0b0f17; overflow: hidden; cursor: pointer;" onclick="openAdminPreview('{{ asset('uploads/' . $shot->image) }}')">
                                <img src="{{ asset('uploads/' . $shot->image) }}" alt="{{ $shot->caption ?? 'Screenshot Review' }}" style="width: 100%; height: 100%; object-fit: cover; display: block;">
                                <span style="position: absolute; top: 8px; left: 8px; font-size: 0.72rem; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: {{ $shot->is_active ? 'rgba(16, 185, 129, 0.9)' : 'rgba(239, 68, 68, 0.9)' }}; color: #fff;">
                                    {{ $shot->is_active ? 'Active' : 'Hidden' }}
                                </span>
                                <span style="position: absolute; top: 8px; right: 8px; font-size: 0.72rem; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: rgba(0,0,0,0.7); color: #fff;">
                                    #{{ $shot->sort_order }}
                                </span>
                            </div>

                            <div style="padding: 12px; display: flex; flex-direction: column; gap: 10px; flex: 1;">
                                <form action="{{ route('admin.screenshot-reviews.update', $shot) }}" method="POST" style="display: flex; flex-direction: column; gap: 8px;">
                                    @csrf
                                    @method('PUT')
                                    <div>
                                        <input type="text" name="caption" value="{{ $shot->caption }}" placeholder="Optional caption..." class="form-control" style="padding: 6px 10px; font-size: 0.82rem;">
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <label style="font-size: 0.75rem; color: var(--text-muted); white-space: nowrap;">Serial:</label>
                                        <input type="number" name="sort_order" value="{{ $shot->sort_order }}" min="0" class="form-control" style="padding: 5px 8px; font-size: 0.82rem; width: 70px;">
                                        <label style="display: flex; align-items: center; gap: 4px; font-size: 0.78rem; color: #cbd5e1; cursor: pointer; margin-left: auto;">
                                            <input type="checkbox" name="is_active" value="1" {{ $shot->is_active ? 'checked' : '' }} style="accent-color: var(--accent-primary);">
                                            Active
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-outline btn-sm" style="width: 100%; font-size: 0.78rem;">
                                        💾 Save Changes
                                    </button>
                                </form>

                                <div style="display: flex; gap: 8px; border-top: 1px solid var(--border-color); padding-top: 8px; margin-top: auto;">
                                    <form action="{{ route('admin.screenshot-reviews.toggle-active', $shot) }}" method="POST" style="flex: 1;">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm" style="width: 100%; font-size: 0.75rem;">
                                            {{ $shot->is_active ? '🙈 Hide' : '👁️ Show' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.screenshot-reviews.destroy', $shot) }}" method="POST" onsubmit="return confirm('Delete this screenshot review permanently?');" style="flex: 1;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm" style="width: 100%; font-size: 0.75rem;">
                                            🗑️ Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="empty-state">
                    <div class="empty-icon">📸</div>
                    <h3>No screenshot reviews yet</h3>
                    <p>Upload customer chat or social media review screenshots above to display them across all product pages.</p>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- SIMPLE ADMIN PREVIEW MODAL --}}
<div id="adminShotModal" onclick="if(event.target===this) closeAdminPreview()" style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(0,0,0,0.88); align-items: center; justify-content: center; padding: 24px;">
    <button type="button" onclick="closeAdminPreview()" style="position: absolute; top: 20px; right: 24px; background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.25); color: #fff; width: 42px; height: 42px; border-radius: 50%; font-size: 1.4rem; cursor: pointer;">&times;</button>
    <img id="adminShotModalImg" src="" alt="Preview" style="max-width: 92vw; max-height: 88vh; border-radius: 10px; object-fit: contain;">
</div>

<script>
    function previewScreenshotFiles(input) {
        const grid = document.getElementById('uploadPreviewGrid');
        grid.innerHTML = '';
        if (input.files && input.files.length > 0) {
            grid.style.display = 'grid';
            Array.from(input.files).forEach(file => {
                const reader = new FileReader();
                reader.onload = function (e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.style.width = '100%';
                    img.style.aspectRatio = '4 / 5';
                    img.style.objectFit = 'cover';
                    img.style.borderRadius = '6px';
                    img.style.border = '1px solid rgba(16, 185, 129, 0.5)';
                    grid.appendChild(img);
                };
                reader.readAsDataURL(file);
            });
        } else {
            grid.style.display = 'none';
        }
    }

    function openAdminPreview(url) {
        document.getElementById('adminShotModalImg').src = url;
        document.getElementById('adminShotModal').style.display = 'flex';
    }

    function closeAdminPreview() {
        document.getElementById('adminShotModal').style.display = 'none';
        document.getElementById('adminShotModalImg').src = '';
    }
</script>
@endsection
