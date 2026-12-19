@extends('admin.layouts.app')
@section('title', 'Screenshot Reviews')
@section('page_title', 'Global Screenshot Reviews')

@section('content')
<div style="display: flex; flex-direction: column; gap: 24px;">

    {{-- INFO & RANDOM ORDER TOGGLE BANNER --}}
    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 12px; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div style="display: flex; align-items: center; gap: 12px; flex: 1; min-width: 260px;">
            <span style="font-size: 1.6rem;">📸</span>
            <div>
                <h4 style="margin: 0; color: #fff; font-size: 1rem;">Global Customer Screenshot Reviews</h4>
                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.85rem;">
                    Screenshots uploaded here are global and appear in the <strong>Screenshot Reviews</strong> tab on every product page in a thumbnail grid with Next/Prev lightbox preview.
                </p>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <form action="{{ route('admin.screenshot-reviews.toggle-random') }}" method="POST" style="margin: 0;">
                @csrf
                <input type="hidden" name="enabled" value="{{ $randomScreenshotOrder ? '0' : '1' }}">
                <button type="submit"
                        class="btn btn-sm"
                        style="display: inline-flex; align-items: center; gap: 8px; padding: 7px 14px; border-radius: 999px; font-weight: 700; font-size: 0.82rem; cursor: pointer; border: 1px solid {{ $randomScreenshotOrder ? 'rgba(16, 185, 129, 0.5)' : 'var(--border-color)' }}; background: {{ $randomScreenshotOrder ? 'rgba(16, 185, 129, 0.18)' : 'var(--bg-tertiary)' }}; color: {{ $randomScreenshotOrder ? '#34d399' : 'var(--text-secondary)' }};"
                        title="Toggle random shuffle order of Screenshot Reviews on product pages">
                    <span>🔀 Random Order on Product Page:</span>
                    <span style="padding: 2px 8px; border-radius: 999px; font-size: 0.75rem; background: {{ $randomScreenshotOrder ? '#10b981' : 'rgba(255,255,255,0.1)' }}; color: {{ $randomScreenshotOrder ? '#000' : '#cbd5e1' }};">
                        {{ $randomScreenshotOrder ? 'ON' : 'OFF' }}
                    </span>
                </button>
            </form>

            <div style="font-size: 0.85rem; color: #34d399; font-weight: 700; padding: 7px 14px; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 999px;">
                {{ $screenshots->where('is_active', true)->count() }} Active / {{ $screenshots->count() }} Total
            </div>
        </div>
    </div>

    {{-- UPLOAD FORM CARD (UP TO 100 IMAGES AT ONCE) --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <h3 style="margin: 0; font-size: 1.05rem;">Upload New Screenshot Reviews</h3>
            <span id="selectedFilesBadge" style="font-size: 0.78rem; font-weight: 700; color: #93c5fd; background: rgba(59, 130, 246, 0.14); border: 1px solid rgba(59, 130, 246, 0.3); padding: 4px 10px; border-radius: 999px;">
                Up to 100 images at once
            </span>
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

            <div id="uploadErrorAlert" style="display: none; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 0.88rem;"></div>

            <form id="screenshotUploadForm" action="{{ route('admin.screenshot-reviews.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="form-row">
                    <div class="form-group">
                        <label for="screenshots">Screenshot Images * <small style="color:var(--text-muted);">(Select 1 to 100 images at once)</small></label>
                        <input type="file" id="screenshots" name="screenshots[]" class="form-control" accept="image/*" multiple required onchange="previewScreenshotFiles(this)">
                        <small style="color: var(--text-muted); display: block; margin-top: 6px;">
                            Supports JPG, PNG, WEBP, GIF, AVIF (max 10MB each, up to 100 images per batch). Uploaded automatically in safe chunks.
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

                <div id="uploadPreviewGrid" style="display: none; grid-template-columns: repeat(auto-fill, minmax(76px, 1fr)); gap: 10px; margin-top: 12px; margin-bottom: 18px; padding: 12px; background: var(--bg-tertiary); border-radius: 8px; border: 1px dashed rgba(16, 185, 129, 0.4);"></div>

                <div id="uploadProgressWrap" style="display: none; margin-bottom: 16px; padding: 12px 14px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 8px;">
                    <div style="display: flex; justify-content: space-between; font-size: 0.84rem; font-weight: 600; color: #34d399; margin-bottom: 8px;">
                        <span id="uploadProgressText">Uploading screenshots...</span>
                        <span id="uploadProgressPercent">0%</span>
                    </div>
                    <div style="width: 100%; height: 8px; background: rgba(255,255,255,0.08); border-radius: 999px; overflow: hidden;">
                        <div id="uploadProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #10b981, #34d399); transition: width 0.2s ease;"></div>
                    </div>
                </div>

                <button type="submit" id="btnUploadScreenshots" class="btn btn-primary" style="margin-top: 8px;">
                    📤 Upload Screenshot Reviews
                </button>
            </form>
        </div>
    </div>

    {{-- UPLOADED SCREENSHOTS GRID WITH BULK SELECT & ACTIONS --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <h3 style="margin: 0; font-size: 1.05rem;">Uploaded Screenshot Reviews ({{ $screenshots->count() }})</h3>
                <span style="font-size: 0.8rem; color: var(--text-muted);">
                    {{ $randomScreenshotOrder ? '🔀 Random order is ON for storefront' : 'Ordered by Serial # (lowest number shows first)' }}
                </span>
            </div>

            @if($screenshots->count() > 0)
                <form id="bulkScreenshotForm" action="{{ route('admin.screenshot-reviews.bulk-action') }}" method="POST" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 0;">
                    @csrf
                    <input type="hidden" name="action" id="bulkActionInput" value="">
                    <div id="bulkSelectedHiddenIds"></div>

                    <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: var(--bg-tertiary); border: 1px solid var(--border-color); border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: 600; color: #cbd5e1;">
                        <input type="checkbox" id="selectAllScreenshots" onchange="toggleAllScreenshots(this)" style="width: 15px; height: 15px; accent-color: var(--accent-primary);">
                        <span>Select All</span>
                    </label>

                    <span id="bulkSelectedCountBadge" style="font-size: 0.8rem; font-weight: 700; color: #93c5fd; padding: 5px 10px; background: rgba(59, 130, 246, 0.12); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: 6px;">
                        0 selected
                    </span>

                    <button type="button" onclick="submitBulkScreenshotAction('activate')" class="btn btn-outline btn-sm" id="btnBulkActivate" disabled style="opacity: 0.5;">
                        👁️ Activate Selected
                    </button>
                    <button type="button" onclick="submitBulkScreenshotAction('deactivate')" class="btn btn-outline btn-sm" id="btnBulkDeactivate" disabled style="opacity: 0.5;">
                        🙈 Hide / Deactivate
                    </button>
                    <button type="button" onclick="submitBulkScreenshotAction('delete')" class="btn btn-danger btn-sm" id="btnBulkDelete" disabled style="opacity: 0.5;">
                        🗑️ Delete Selected
                    </button>
                </form>
            @endif
        </div>

        <div class="admin-card-body">
            @if($screenshots->count() > 0)
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 18px;">
                    @foreach($screenshots as $shot)
                        <div class="admin-shot-card" data-shot-id="{{ $shot->id }}" style="background: var(--bg-tertiary); border: 2px solid {{ $shot->is_active ? 'var(--border-color)' : 'rgba(239, 68, 68, 0.35)' }}; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; opacity: {{ $shot->is_active ? '1' : '0.68' }}; transition: border-color 0.15s ease, box-shadow 0.15s ease;">
                            <div style="position: relative; aspect-ratio: 4 / 5; background: #0b0f17; overflow: hidden;">
                                <img src="{{ asset('uploads/' . $shot->image) }}"
                                     alt="{{ $shot->caption ?? 'Screenshot Review' }}"
                                     onclick="openAdminPreview('{{ asset('uploads/' . $shot->image) }}')"
                                     style="width: 100%; height: 100%; object-fit: cover; display: block; cursor: pointer;">

                                {{-- Selection Checkbox --}}
                                <label onclick="event.stopPropagation()" style="position: absolute; top: 8px; left: 8px; display: inline-flex; align-items: center; gap: 5px; background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(255,255,255,0.25); padding: 4px 8px; border-radius: 999px; cursor: pointer; z-index: 2;">
                                    <input type="checkbox"
                                           class="shot-select-checkbox"
                                           value="{{ $shot->id }}"
                                           onchange="onShotCheckboxChange(this)"
                                           style="width: 15px; height: 15px; accent-color: #10b981; cursor: pointer;">
                                    <span style="font-size: 0.72rem; font-weight: 700; padding: 1px 6px; border-radius: 999px; background: {{ $shot->is_active ? 'rgba(16, 185, 129, 0.9)' : 'rgba(239, 68, 68, 0.9)' }}; color: #fff;">
                                        {{ $shot->is_active ? 'Active' : 'Hidden' }}
                                    </span>
                                </label>

                                <span style="position: absolute; top: 8px; right: 8px; font-size: 0.72rem; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: rgba(0,0,0,0.75); color: #fff;">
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
    const MAX_UPLOAD_FILES = 100;
    const UPLOAD_CHUNK_SIZE = 5;

    function previewScreenshotFiles(input) {
        const grid = document.getElementById('uploadPreviewGrid');
        const badge = document.getElementById('selectedFilesBadge');
        const errBox = document.getElementById('uploadErrorAlert');
        errBox.style.display = 'none';
        grid.innerHTML = '';

        const files = input.files ? Array.from(input.files) : [];
        if (files.length === 0) {
            grid.style.display = 'none';
            badge.textContent = 'Up to 100 images at once';
            badge.style.color = '#93c5fd';
            return;
        }

        if (files.length > MAX_UPLOAD_FILES) {
            errBox.textContent = `You selected ${files.length} images. Maximum allowed per upload is ${MAX_UPLOAD_FILES} images.`;
            errBox.style.display = 'block';
            badge.textContent = `${files.length} / 100 selected (Too many)`;
            badge.style.color = '#fca5a5';
            input.value = '';
            grid.style.display = 'none';
            return;
        }

        badge.textContent = `${files.length} / 100 selected`;
        badge.style.color = '#34d399';
        grid.style.display = 'grid';

        const previewLimit = 30;
        files.slice(0, previewLimit).forEach(file => {
            const reader = new FileReader();
            reader.onload = function (e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.style.width = '100%';
                img.style.aspectRatio = '1 / 1';
                img.style.objectFit = 'cover';
                img.style.borderRadius = '6px';
                img.style.border = '1px solid rgba(16, 185, 129, 0.5)';
                grid.appendChild(img);
            };
            reader.readAsDataURL(file);
        });

        if (files.length > previewLimit) {
            const moreCard = document.createElement('div');
            moreCard.style.cssText = 'aspect-ratio: 1 / 1; display: flex; align-items: center; justify-content: center; text-align: center; padding: 6px; border-radius: 6px; background: rgba(16, 185, 129, 0.14); border: 1px dashed rgba(16, 185, 129, 0.5); color: #34d399; font-size: 0.78rem; font-weight: 700;';
            moreCard.textContent = `+${files.length - previewLimit} more`;
            grid.appendChild(moreCard);
        }
    }

    // Chunked upload so up to 100 images succeed reliably even when server max_file_uploads is 20
    document.getElementById('screenshotUploadForm')?.addEventListener('submit', async function (e) {
        const input = document.getElementById('screenshots');
        const files = input && input.files ? Array.from(input.files) : [];
        if (files.length === 0) return;

        e.preventDefault();

        const errBox = document.getElementById('uploadErrorAlert');
        errBox.style.display = 'none';

        if (files.length > MAX_UPLOAD_FILES) {
            errBox.textContent = `Please select at most ${MAX_UPLOAD_FILES} images at once.`;
            errBox.style.display = 'block';
            return;
        }

        const btn = document.getElementById('btnUploadScreenshots');
        const progressWrap = document.getElementById('uploadProgressWrap');
        const progressText = document.getElementById('uploadProgressText');
        const progressPercent = document.getElementById('uploadProgressPercent');
        const progressBar = document.getElementById('uploadProgressBar');
        const caption = document.getElementById('caption')?.value || '';

        btn.disabled = true;
        btn.style.opacity = '0.7';
        btn.textContent = '⏳ Uploading...';
        progressWrap.style.display = 'block';

        let uploadedSoFar = 0;

        try {
            for (let i = 0; i < files.length; i += UPLOAD_CHUNK_SIZE) {
                const chunk = files.slice(i, i + UPLOAD_CHUNK_SIZE);
                const formData = new FormData();
                formData.append('_token', '{{ csrf_token() }}');
                if (caption.trim() !== '') {
                    formData.append('caption', caption);
                }
                chunk.forEach(file => formData.append('screenshots[]', file));

                const response = await fetch('{{ route("admin.screenshot-reviews.store") }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                });

                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.success) {
                    const msg = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : 'Upload failed.');
                    throw new Error(msg);
                }

                uploadedSoFar += chunk.length;
                const pct = Math.round((uploadedSoFar / files.length) * 100);
                progressText.textContent = `Uploaded ${uploadedSoFar} of ${files.length} screenshot(s)...`;
                progressPercent.textContent = pct + '%';
                progressBar.style.width = pct + '%';
            }

            window.location.reload();
        } catch (err) {
            errBox.textContent = '⚠️ Upload error: ' + err.message;
            errBox.style.display = 'block';
            btn.disabled = false;
            btn.style.opacity = '1';
            btn.textContent = '📤 Upload Screenshot Reviews';
        }
    });

    // Bulk Selection Controls
    function updateBulkSelectionUI() {
        const checkboxes = Array.from(document.querySelectorAll('.shot-select-checkbox'));
        const checked = checkboxes.filter(cb => cb.checked);
        const count = checked.length;

        const badge = document.getElementById('bulkSelectedCountBadge');
        const selectAll = document.getElementById('selectAllScreenshots');
        const btnActivate = document.getElementById('btnBulkActivate');
        const btnDeactivate = document.getElementById('btnBulkDeactivate');
        const btnDelete = document.getElementById('btnBulkDelete');

        if (badge) badge.textContent = `${count} selected`;
        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && count === checkboxes.length;
            selectAll.indeterminate = count > 0 && count < checkboxes.length;
        }

        [btnActivate, btnDeactivate, btnDelete].forEach(btn => {
            if (!btn) return;
            btn.disabled = count === 0;
            btn.style.opacity = count === 0 ? '0.5' : '1';
        });

        checkboxes.forEach(cb => {
            const card = cb.closest('.admin-shot-card');
            if (!card) return;
            if (cb.checked) {
                card.style.borderColor = '#10b981';
                card.style.boxShadow = '0 0 0 2px rgba(16, 185, 129, 0.25)';
            } else {
                card.style.borderColor = '';
                card.style.boxShadow = '';
            }
        });
    }

    function onShotCheckboxChange() {
        updateBulkSelectionUI();
    }

    function toggleAllScreenshots(masterCheckbox) {
        const checkboxes = document.querySelectorAll('.shot-select-checkbox');
        checkboxes.forEach(cb => {
            cb.checked = masterCheckbox.checked;
        });
        updateBulkSelectionUI();
    }

    function submitBulkScreenshotAction(action) {
        const checked = Array.from(document.querySelectorAll('.shot-select-checkbox:checked'));
        if (checked.length === 0) return;

        if (action === 'delete' && !confirm(`Delete ${checked.length} selected screenshot review(s) permanently?`)) {
            return;
        }

        const form = document.getElementById('bulkScreenshotForm');
        const actionInput = document.getElementById('bulkActionInput');
        const hiddenWrap = document.getElementById('bulkSelectedHiddenIds');
        if (!form || !actionInput || !hiddenWrap) return;

        actionInput.value = action;
        hiddenWrap.innerHTML = '';
        checked.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = cb.value;
            hiddenWrap.appendChild(input);
        });

        form.submit();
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
