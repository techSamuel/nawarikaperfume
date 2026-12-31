@php
    $popupBanners = $popupBanners ?? collect();
    $editingPopup = $editingPopup ?? null;
    $popupCoupons = $popupCoupons ?? collect();

    $isEditing = $editingPopup instanceof \App\Models\PopupBanner && $editingPopup->exists;
    $formAction = $isEditing
        ? route('admin.popup-banners.update', $editingPopup)
        : route('admin.popup-banners.store');

    $aiImg1Path = \App\Models\PopupBanner::AI_IMAGE_STOREFRONT_OFFERS;
    $aiImg2Path = \App\Models\PopupBanner::AI_IMAGE_OFFERS_PAGE;
    $aiImg1Url = file_exists(public_path($aiImg1Path)) ? asset($aiImg1Path) : '';
    $aiImg2Url = file_exists(public_path($aiImg2Path)) ? asset($aiImg2Path) : '';
    $aiImageUrlsMap = [
        $aiImg1Path => $aiImg1Url,
        $aiImg2Path => $aiImg2Url,
    ];

    $fName = old('name', $isEditing ? $editingPopup->name : '');
    $fActive = old('is_active', $isEditing ? ($editingPopup->is_active ? '1' : '0') : '1') == '1';
    $fSort = old('sort_order', $isEditing ? $editingPopup->sort_order : ($popupBanners->count() + 1));
    $fImagePath = $isEditing ? trim((string) ($editingPopup->image ?? '')) : '';
    $fImageUrl = $fImagePath !== '' ? asset('uploads/' . $fImagePath) : '';
    $fUseAi = old('use_ai_image', $isEditing ? ($editingPopup->use_ai_image ? '1' : '0') : '1') == '1';
    $fAiPath = old('ai_image_path', $isEditing ? ($editingPopup->ai_image_path ?: $aiImg1Path) : $aiImg1Path);
    $fCouponId = (string) old('coupon_id', $isEditing ? ($editingPopup->coupon_id ?? '') : '');
    $fBadge = (string) old('badge', $isEditing ? ($editingPopup->badge ?? '') : '');
    $fTitle = (string) old('title', $isEditing ? ($editingPopup->title ?? '') : '');
    $fText = (string) old('text', $isEditing ? ($editingPopup->text ?? '') : '');
    $fShowBtn = old('show_button', $isEditing ? ($editingPopup->show_button ? '1' : '0') : '1') == '1';
    $fBtnText = (string) old('button_text', $isEditing ? ($editingPopup->button_text ?? '') : '');
    $fBtnUrl = (string) old('button_url', $isEditing ? ($editingPopup->button_url ?? '') : '/offers');
    $fShowSecBtn = old('show_secondary_button', $isEditing ? ($editingPopup->show_secondary_button ? '1' : '0') : '1') == '1';
    $fSecBtnText = (string) old('secondary_button_text', $isEditing ? ($editingPopup->secondary_button_text ?? '') : '');
    $fSecBtnUrl = (string) old('secondary_button_url', $isEditing ? ($editingPopup->secondary_button_url ?? '') : '/offers#promo-codes');
    $fDelay = (string) old('delay_seconds', $isEditing ? $editingPopup->delay_seconds : 3);
    $fFreq = (string) old('frequency', $isEditing ? $editingPopup->frequency : 'once_session');
    $fPages = (string) old('pages', $isEditing ? $editingPopup->pages : 'all_except_offers');
    $fCloseCross = old('close_only_cross', $isEditing ? ($editingPopup->close_only_cross ? '1' : '0') : '1') == '1';

    $activeCount = $popupBanners->where('is_active', true)->count();
@endphp

@if($errors->any())
    <div class="alert alert-error" style="margin-bottom: 18px;">
        <strong>Please fix the following errors:</strong>
        <ul style="margin:6px 0 0 18px; padding:0;">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- 1. ALL POPUP BANNERS LIST --}}
<div style="margin-bottom: 28px; padding-bottom: 24px; border-bottom: 1px solid var(--border-color);">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
        <div>
            <h3 style="margin:0; font-size:1.15rem; color:var(--text-primary);">
                🪟 Popup Banners ({{ $popupBanners->count() }})
                <span class="badge badge-success" style="font-size:0.72rem; margin-left:6px; vertical-align:middle;">{{ $activeCount }} Active</span>
            </h3>
            <p style="margin:4px 0 0; font-size:0.82rem; color:var(--text-muted);">
                Create multiple popup banners and activate or pause any one (or multiple) independently. When multiple active popups match the same page, they display smoothly one after another in sort order.
            </p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            @if($isEditing)
                <a href="{{ route('admin.settings.index', ['tab' => 'popup']) }}#popupBannerEditor" class="btn btn-primary btn-sm" style="font-weight:700;">➕ Add New Popup</a>
            @else
                <button type="button" onclick="document.getElementById('popupBannerEditor')?.scrollIntoView({behavior:'smooth'}); document.getElementById('popup_name')?.focus();" class="btn btn-primary btn-sm" style="font-weight:700;">➕ Add New Popup</button>
            @endif
        </div>
    </div>

    @if($popupBanners->isEmpty())
        <div style="padding:28px 18px; text-align:center; border-radius:12px; background:var(--bg-secondary); border:1px dashed var(--border-color);">
            <div style="font-size:2rem; margin-bottom:6px;">🪟</div>
            <p style="margin:0; color:var(--text-secondary); font-size:0.88rem;">No popup banners yet. Create your first one below!</p>
        </div>
    @else
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Popup Banner</th>
                        <th>Target Pages</th>
                        <th>Promo / Links</th>
                        <th>Timing &amp; Close</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($popupBanners as $pb)
                        @php $pbImg = $pb->resolvedImageUrl(); @endphp
                        <tr style="{{ $isEditing && $editingPopup->id === $pb->id ? 'background: rgba(124,58,237,0.1);' : '' }}">
                            <td>
                                <div class="table-product">
                                    <div class="table-product-image" style="width:64px; height:40px; border-radius:6px;">
                                        @if($pbImg !== '')
                                            <img src="{{ $pbImg }}" alt="{{ $pb->name }}" style="width:100%; height:100%; object-fit:cover;">
                                        @else
                                            <div class="img-placeholder" style="font-size:1rem;">🪟</div>
                                        @endif
                                    </div>
                                    <div>
                                        <div style="font-weight:700; color:var(--text-primary);">{{ $pb->name }}</div>
                                        <div style="font-size:0.73rem; color:var(--text-muted); display:flex; gap:6px; flex-wrap:wrap; margin-top:2px;">
                                            <span>Order #{{ $pb->sort_order }}</span>
                                            @if($pb->hasCustomUploadedImage())
                                                <span>· 🖼️ Custom Image</span>
                                            @elseif($pb->use_ai_image)
                                                <span>· ✨ AI Image</span>
                                            @else
                                                <span>· 📝 Text Card</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td style="font-size:0.8rem;">
                                <span style="display:inline-flex; padding:3px 9px; border-radius:999px; font-weight:700; font-size:0.72rem; {{ $pb->pages === 'offers_only' ? 'background:rgba(249,115,22,0.16); color:#fb923c; border:1px solid rgba(249,115,22,0.4);' : 'background:rgba(99,102,241,0.14); color:#a5b4fc; border:1px solid rgba(99,102,241,0.32);' }}">
                                    {{ $pb->page_scope_label }}
                                </span>
                            </td>
                            <td style="font-size:0.78rem;">
                                @if($pb->coupon)
                                    <div style="color:#34d399; font-weight:700; font-family:monospace;">🎟️ {{ $pb->coupon->code }}</div>
                                @endif
                                @if($pb->show_button)
                                    <div style="color:var(--text-muted);">{{ $pb->button_url ?: ($pb->pages === 'offers_only' ? '#special-offers' : '/offers') }}</div>
                                @else
                                    <div style="color:var(--text-muted);">No button</div>
                                @endif
                            </td>
                            <td style="font-size:0.76rem; color:var(--text-secondary); white-space:nowrap;">
                                <div>⏱️ {{ (int) $pb->delay_seconds }}s · {{ \App\Models\PopupBanner::FREQUENCIES[$pb->frequency] ?? $pb->frequency }}</div>
                                <div style="color:var(--text-muted); margin-top:2px;">{{ $pb->close_only_cross ? '🔒 Cross (×) only' : '🔓 Click outside / Esc' }}</div>
                            </td>
                            <td>
                                @if($pb->is_active)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-secondary">Inactive</span>
                                @endif
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; align-items:center; justify-content:flex-end;">
                                    <form action="{{ route('admin.popup-banners.toggle', $pb) }}" method="POST" style="margin:0;">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-outline btn-sm" style="padding:5px 9px; font-size:0.74rem; font-weight:700; {{ $pb->is_active ? 'border-color:rgba(245,158,11,0.45); color:#fbbf24;' : 'border-color:rgba(16,185,129,0.45); color:#34d399;' }}">
                                            {{ $pb->is_active ? '⏸ Pause' : '▶ Activate' }}
                                        </button>
                                    </form>
                                    <a href="{{ route('admin.settings.index', ['tab' => 'popup', 'edit_popup' => $pb->id]) }}#popupBannerEditor" class="btn btn-outline btn-sm" style="padding:5px 9px; font-size:0.74rem;">✏️ Edit</a>
                                    <form action="{{ route('admin.popup-banners.destroy', $pb) }}" method="POST" style="margin:0;" onsubmit="return confirm('Delete popup banner {{ e($pb->name) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm" style="padding:5px 8px; font-size:0.74rem; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);">🗑️</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- 2. CREATE OR EDIT POPUP BANNER FORM + LIVE PREVIEW --}}
<form id="popupBannerEditor" action="{{ $formAction }}" method="POST" enctype="multipart/form-data">
    @csrf
    @if($isEditing)
        @method('PUT')
    @endif

    <div class="admin-grid-2" style="gap: 32px;">
        {{-- LEFT COLUMN: EDITOR --}}
        <div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom: 14px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 style="margin:0; font-size:1.05rem;">
                    {{ $isEditing ? '✏️ Edit Popup: ' . $editingPopup->name : '➕ Create New Popup Banner' }}
                </h3>
                @if($isEditing)
                    <a href="{{ route('admin.settings.index', ['tab' => 'popup']) }}" class="btn btn-outline btn-sm" style="font-size:0.74rem;">✕ Cancel Edit</a>
                @endif
            </div>

            {{-- ONE-CLICK PRESETS --}}
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
                <button type="button" onclick="loadPopupPreset('storefront_offers')" class="btn btn-outline btn-sm" style="font-size:0.75rem; border-color:rgba(249,115,22,0.5); color:#fb923c; font-weight:700;">
                    🔥 Preset: Storefront → Offers
                </button>
                <button type="button" onclick="loadPopupPreset('offers_page')" class="btn btn-outline btn-sm" style="font-size:0.75rem; border-color:rgba(16,185,129,0.5); color:#34d399; font-weight:700;">
                    🎁 Preset: New Offers Page Popup
                </button>
            </div>

            <div class="admin-grid-2-compact" style="margin-bottom: 14px;">
                <div class="form-group" style="margin:0;">
                    <label for="popup_name" style="display:block; margin-bottom:5px; font-weight:600;">Popup Name (Internal Label) *</label>
                    <input type="text" name="name" id="popup_name" required class="form-control" value="{{ $fName }}" placeholder="e.g. Eid Flash Offer Popup" style="width:100%; padding:10px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="popup_sort_order" style="display:block; margin-bottom:5px; font-weight:600;">Display Order</label>
                    <input type="number" name="sort_order" id="popup_sort_order" class="form-control" value="{{ $fSort }}" style="width:100%; padding:10px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 16px; padding: 12px 14px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 10px;">
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:700; color:var(--text-primary); margin:0;">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="popup_is_active" value="1" {{ $fActive ? 'checked' : '' }} style="width:18px; height:18px; accent-color:#10b981;">
                    <span>Active (Show this popup on targeted pages)</span>
                </label>
            </div>

            {{-- IMAGE & AI BANNER PICKER --}}
            <div class="form-group" style="margin-bottom: 16px; padding: 14px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color);">
                <label for="popup_image" style="display:block; margin-bottom: 6px; font-weight: 700;">
                    🖼️ Popup Banner Image <span style="font-weight:400; color:var(--text-muted);">(Custom upload or Built-in AI image)</span>
                </label>
                @if($fImageUrl !== '')
                    <div style="display:flex; align-items:center; gap:12px; margin-bottom: 10px; flex-wrap:wrap;">
                        <img src="{{ $fImageUrl }}" alt="Current Popup" style="height: 70px; max-width: 140px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                        <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.82rem; color:#fca5a5; cursor:pointer;">
                            <input type="checkbox" name="remove_image" id="popup_remove_image" value="1" style="accent-color:#ef4444;" onchange="updatePopupLivePreview()">
                            Remove custom image
                        </label>
                    </div>
                @endif
                <input type="file" name="image" id="popup_image" class="form-control" accept="image/*" onchange="onPopupImagePicked(this)" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">

                <div style="margin-top: 12px;">
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-size:0.84rem; font-weight:700; color:var(--text-primary); margin-bottom: 8px;">
                        <input type="hidden" name="use_ai_image" value="0">
                        <input type="checkbox" name="use_ai_image" id="popup_use_ai_image" value="1" {{ $fUseAi ? 'checked' : '' }} onchange="updatePopupLivePreview()" style="width:17px; height:17px; accent-color:#f97316;">
                        <span>✨ Use Built-in AI Banner Image <small style="color:var(--text-muted); font-weight:400;">(when no custom upload)</small></span>
                    </label>
                    <div class="admin-grid-2-compact" id="aiImagePickerRow">
                        @if($aiImg1Url !== '')
                            <label style="display:flex; flex-direction:column; gap:6px; padding:8px; border-radius:8px; border:1.5px solid var(--border-color); background:var(--bg-card); cursor:pointer;">
                                <div style="display:flex; align-items:center; gap:6px; font-size:0.76rem; font-weight:700;">
                                    <input type="radio" name="ai_image_path" value="{{ $aiImg1Path }}" {{ $fAiPath === $aiImg1Path ? 'checked' : '' }} onchange="updatePopupLivePreview()" style="accent-color:#f97316;">
                                    <span>🔥 Storefront Offers AI</span>
                                </div>
                                <img src="{{ $aiImg1Url }}" alt="Storefront Offers AI" style="width:100%; height:64px; object-fit:cover; border-radius:6px;">
                            </label>
                        @endif
                        @if($aiImg2Url !== '')
                            <label style="display:flex; flex-direction:column; gap:6px; padding:8px; border-radius:8px; border:1.5px solid var(--border-color); background:var(--bg-card); cursor:pointer;">
                                <div style="display:flex; align-items:center; gap:6px; font-size:0.76rem; font-weight:700;">
                                    <input type="radio" name="ai_image_path" value="{{ $aiImg2Path }}" {{ $fAiPath === $aiImg2Path ? 'checked' : '' }} onchange="updatePopupLivePreview()" style="accent-color:#10b981;">
                                    <span>🎁 Offers Page Gift Box AI</span>
                                </div>
                                <img src="{{ $aiImg2Url }}" alt="Offers Page Gift Box AI" style="width:100%; height:64px; object-fit:cover; border-radius:6px;">
                            </label>
                        @endif
                    </div>
                </div>
            </div>

            {{-- EXISTING PROMO CODE SELECTOR --}}
            <div class="form-group" style="margin-bottom: 16px; padding: 12px 14px; background: rgba(124, 58, 237, 0.08); border: 1px solid rgba(124, 58, 237, 0.3); border-radius: 10px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom: 6px;">
                    <label for="popup_coupon_id" style="margin:0; font-weight: 700;">🎟️ Attach Existing Promo Code <span style="font-weight:400; color:var(--text-muted);">(Optional)</span></label>
                    <a href="{{ route('admin.coupons.index') }}" style="font-size:0.76rem; color:#c4b5fd; text-decoration:underline; font-weight:600;">Manage Promo Codes</a>
                </div>
                <select name="coupon_id" id="popup_coupon_id" class="form-control" onchange="updatePopupLivePreview()" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                    <option value="">— No Promo Code —</option>
                    @foreach($popupCoupons as $c)
                        @php
                            $cDiscText = $c->type === 'percent' ? (number_format((float) $c->value, 0) . '% OFF') : ('৳' . number_format((float) $c->value, 0) . ' OFF');
                            $cMinText = $c->min_order_amount ? ('Min ৳' . number_format((float) $c->min_order_amount, 0)) : '';
                        @endphp
                        <option value="{{ $c->id }}" data-code="{{ $c->code }}" data-discount="{{ $cDiscText }}" data-min="{{ $cMinText }}" {{ $fCouponId === (string) $c->id ? 'selected' : '' }}>
                            {{ $c->code }} — {{ $cDiscText }}{{ $cMinText ? ' (' . $cMinText . ')' : '' }}{{ !$c->is_active ? ' [Paused]' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- OPTIONAL CUSTOM TEXT --}}
            <div class="form-group" style="margin-bottom: 12px;">
                <label for="popup_badge" style="display:block; margin-bottom:5px; font-weight:600;">Top Badge Pill <span style="font-weight:400; color:var(--text-muted);">(Optional — auto if blank)</span></label>
                <input type="text" name="badge" id="popup_badge" class="form-control" value="{{ $fBadge }}" oninput="updatePopupLivePreview()" placeholder="Leave blank for smart bilingual auto badge" style="width:100%; padding:9px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
            </div>
            <div class="form-group" style="margin-bottom: 12px;">
                <label for="popup_title" style="display:block; margin-bottom:5px; font-weight:600;">Custom Headline <span style="font-weight:400; color:var(--text-muted);">(Optional — auto if blank)</span></label>
                <input type="text" name="title" id="popup_title" class="form-control" value="{{ $fTitle }}" oninput="updatePopupLivePreview()" placeholder="Leave blank for smart bilingual auto headline" style="width:100%; padding:9px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
            </div>
            <div class="form-group" style="margin-bottom: 16px;">
                <label for="popup_text" style="display:block; margin-bottom:5px; font-weight:600;">Custom Body Text <span style="font-weight:400; color:var(--text-muted);">(Optional)</span></label>
                <textarea name="text" id="popup_text" rows="2" class="form-control" oninput="updatePopupLivePreview()" placeholder="Leave blank for auto promotional message..." style="width:100%; padding:9px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">{{ $fText }}</textarea>
            </div>

            {{-- BUTTONS --}}
            <div style="padding: 14px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color); margin-bottom: 16px;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:700; margin-bottom: 10px;">
                    <input type="hidden" name="show_button" value="0">
                    <input type="checkbox" name="show_button" id="popup_show_button" value="1" {{ $fShowBtn ? 'checked' : '' }} onchange="updatePopupLivePreview()" style="width:17px; height:17px; accent-color:var(--accent-primary);">
                    <span>Show Primary Action Button</span>
                </label>
                <div class="admin-grid-2-compact" style="margin-bottom: 8px;">
                    <div class="form-group" style="margin:0;">
                        <label for="popup_button_text" style="font-size:0.8rem;">Primary Button Text</label>
                        <input type="text" name="button_text" id="popup_button_text" class="form-control" value="{{ $fBtnText }}" oninput="updatePopupLivePreview()" placeholder="Auto based on target" style="width:100%; padding:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="popup_button_url" style="font-size:0.8rem;">Primary Link URL</label>
                        <input type="text" name="button_url" id="popup_button_url" class="form-control" value="{{ $fBtnUrl }}" oninput="updatePopupLivePreview()" placeholder="/offers" style="width:100%; padding:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                    </div>
                </div>
                <div style="display:flex; gap:5px; flex-wrap:wrap; margin-bottom: 12px;">
                    <button type="button" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.7rem;" onclick="setPopupBtnUrl('/offers')">🔥 /offers</button>
                    <button type="button" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.7rem;" onclick="setPopupBtnUrl('#special-offers')">🎁 #special-offers</button>
                    <button type="button" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.7rem;" onclick="setPopupBtnUrl('/custom-combo')">🧪 /custom-combo</button>
                    <button type="button" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.7rem;" onclick="setPopupBtnUrl('/shop')">🛍️ /shop</button>
                </div>

                <div style="padding-top:10px; border-top:1px dashed var(--border-color);">
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:700; margin-bottom: 8px; font-size:0.84rem;">
                        <input type="hidden" name="show_secondary_button" value="0">
                        <input type="checkbox" name="show_secondary_button" id="popup_show_secondary_button" value="1" {{ $fShowSecBtn ? 'checked' : '' }} onchange="updatePopupLivePreview()" style="width:16px; height:16px; accent-color:var(--accent-primary);">
                        <span>Show Secondary Button</span>
                    </label>
                    <div class="admin-grid-2-compact">
                        <div class="form-group" style="margin:0;">
                            <label for="popup_secondary_button_text" style="font-size:0.78rem;">Secondary Text</label>
                            <input type="text" name="secondary_button_text" id="popup_secondary_button_text" class="form-control" value="{{ $fSecBtnText }}" oninput="updatePopupLivePreview()" placeholder="Auto: 🎟️ View Promo Codes" style="width:100%; padding:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label for="popup_secondary_button_url" style="font-size:0.78rem;">Secondary URL</label>
                            <input type="text" name="secondary_button_url" id="popup_secondary_button_url" class="form-control" value="{{ $fSecBtnUrl }}" oninput="updatePopupLivePreview()" placeholder="/offers#promo-codes" style="width:100%; padding:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                        </div>
                    </div>
                </div>
            </div>

            {{-- TARGETING, TIMING & CLOSE BEHAVIOR --}}
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px;">
                <div class="form-group" style="margin:0;">
                    <label for="popup_pages" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Target Pages</label>
                    <select name="pages" id="popup_pages" class="form-control" onchange="updatePopupLivePreview()" style="width:100%; padding:9px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                        @foreach(\App\Models\PopupBanner::PAGE_SCOPES as $pKey => $pLbl)
                            <option value="{{ $pKey }}" {{ $fPages === $pKey ? 'selected' : '' }}>{{ $pLbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="popup_delay_seconds" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Popup Delay</label>
                    <select name="delay_seconds" id="popup_delay_seconds" class="form-control" style="width:100%; padding:9px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                        @foreach([0 => 'Instant (0s)', 2 => '2 Seconds', 3 => '3 Seconds', 5 => '5 Seconds', 8 => '8 Seconds', 12 => '12 Seconds'] as $sec => $sLbl)
                            <option value="{{ $sec }}" {{ (string) $fDelay === (string) $sec ? 'selected' : '' }}>{{ $sLbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="popup_frequency" style="display:block; margin-bottom:5px; font-size:0.82rem; font-weight:600;">Show Frequency</label>
                    <select name="frequency" id="popup_frequency" class="form-control" style="width:100%; padding:9px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                        @foreach(\App\Models\PopupBanner::FREQUENCIES as $frKey => $frLbl)
                            <option value="{{ $frKey }}" {{ $fFreq === $frKey ? 'selected' : '' }}>{{ $frLbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 18px; padding: 12px 14px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color);">
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:700; color:var(--text-primary); margin:0;">
                    <input type="hidden" name="close_only_cross" value="0">
                    <input type="checkbox" name="close_only_cross" id="popup_close_only_cross" value="1" {{ $fCloseCross ? 'checked' : '' }} style="width:18px; height:18px; accent-color:var(--accent-primary);">
                    <span>Close Only on Cross (×) Button</span>
                </label>
                <small style="color: var(--text-muted); display:block; margin-top: 4px;">
                    When ON, clicking outside or pressing Escape will not dismiss this popup.
                </small>
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="padding:12px 20px; font-weight:800; font-size:0.95rem;">
                {{ $isEditing ? '💾 Save Popup Changes' : '🚀 Create Popup Banner' }}
            </button>
        </div>

        {{-- RIGHT COLUMN: LIVE INTERACTIVE PREVIEW --}}
        <div>
            <h3 style="margin-bottom: 14px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px; font-size:1.05rem;">👁️ Live Storefront Preview</h3>

            <div style="background: radial-gradient(circle at top, rgba(124, 58, 237, 0.16), rgba(10, 10, 18, 0.92)); border: 1px solid var(--border-color); border-radius: 16px; padding: 24px 16px; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 440px;">
                <div id="popupPreviewCard" style="position: relative; width: 100%; max-width: 390px; border-radius: 18px; overflow: hidden; background: var(--bg-card); border: 1px solid rgba(168, 85, 247, 0.35); box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);">
                    <span style="position: absolute; top: 10px; right: 10px; z-index: 5; width: 32px; height: 32px; border-radius: 50%; background: rgba(0, 0, 0, 0.65); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; border: 1px solid rgba(255,255,255,0.2);">&times;</span>

                    <div id="prevPopupImgWrap" style="display: none; width: 100%; background: #09090f;">
                        <img id="prevPopupImg" src="{{ $fImageUrl }}" alt="Popup preview" style="width: 100%; max-height: 220px; object-fit: cover; display: block;">
                    </div>

                    <div id="prevPopupAutoHeader" style="display: none; padding: 20px 20px 10px; background: linear-gradient(135deg, rgba(124, 58, 237, 0.25), rgba(16, 185, 129, 0.16)); text-align: center;">
                        <div style="font-size: 2rem; line-height: 1;">🔥</div>
                    </div>

                    <div id="prevPopupBody" style="padding: 20px 22px 22px; text-align: center;">
                        <div id="prevPopupBadge" style="display: inline-block; font-size: 0.7rem; font-weight: 800; letter-spacing: 0.8px; text-transform: uppercase; padding: 4px 12px; border-radius: 999px; background: rgba(249, 115, 22, 0.18); color: #fb923c; border: 1px solid rgba(249, 115, 22, 0.38); margin-bottom: 10px;"></div>
                        <h4 id="prevPopupTitle" style="margin: 0 0 8px; font-size: 1.2rem; font-weight: 800; color: var(--text-primary); line-height: 1.3;"></h4>
                        <p id="prevPopupText" style="margin: 0 0 14px; font-size: 0.85rem; color: var(--text-secondary); line-height: 1.5;"></p>

                        <div id="prevPopupCouponBox" style="display: none; margin: 0 0 14px; padding: 11px 14px; border-radius: 12px; background: rgba(16, 185, 129, 0.1); border: 1.5px dashed rgba(16, 185, 129, 0.55);">
                            <div id="prevPopupCouponMeta" style="font-size: 0.72rem; font-weight: 700; color: #34d399; margin-bottom: 6px;"></div>
                            <div style="display: flex; align-items: center; justify-content: center; gap: 10px; flex-wrap: wrap;">
                                <span id="prevPopupCouponCode" style="font-family: monospace; font-size: 1.15rem; font-weight: 900; letter-spacing: 2px; color: var(--text-primary);"></span>
                                <span style="padding: 4px 10px; border-radius: 6px; background: #10b981; color: #041f14; font-size: 0.72rem; font-weight: 800;">📋 Copy</span>
                            </div>
                        </div>

                        <div id="prevPopupBtnWrap" style="display:flex; flex-direction:column; gap:8px;">
                            <span id="prevPopupBtn" style="display: inline-block; width: 100%; padding: 12px 18px; border-radius: 10px; background: linear-gradient(135deg, #f97316, #ef4444); color: #fff; font-weight: 800; font-size: 0.9rem;"></span>
                            <span id="prevPopupSecondaryBtn" style="display: none; width: 100%; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border-color); color: var(--text-primary); font-weight: 700; font-size: 0.8rem;"></span>
                        </div>
                    </div>
                </div>

                <div id="prevPopupModeNote" style="margin-top: 14px; font-size: 0.78rem; color: #cbd5e1; text-align: center; max-width: 380px;"></div>
            </div>
        </div>
    </div>
</form>

<script>
    let popupPickedDataUrl = '';
    const existingPopupImageUrl = @json($fImageUrl);
    const aiImageUrls = @json($aiImageUrlsMap);
    const aiPath1 = @json($aiImg1Path);
    const aiPath2 = @json($aiImg2Path);

    function setPopupBtnUrl(url) {
        const el = document.getElementById('popup_button_url');
        if (el) { el.value = url; updatePopupLivePreview(); }
    }

    function loadPopupPreset(kind) {
        document.getElementById('popup_is_active').checked = true;
        document.getElementById('popup_use_ai_image').checked = true;
        document.getElementById('popup_badge').value = '';
        document.getElementById('popup_title').value = '';
        document.getElementById('popup_text').value = '';
        document.getElementById('popup_show_button').checked = true;
        document.getElementById('popup_button_text').value = '';
        document.getElementById('popup_show_secondary_button').checked = true;
        document.getElementById('popup_secondary_button_text').value = '';

        if (kind === 'offers_page') {
            if (!document.getElementById('popup_name').value) {
                document.getElementById('popup_name').value = 'Offers Page VIP Welcome Popup';
            }
            document.getElementById('popup_pages').value = 'offers_only';
            document.getElementById('popup_button_url').value = '#special-offers';
            document.getElementById('popup_secondary_button_url').value = '#promo-codes';
            const r2 = document.querySelector(`input[name="ai_image_path"][value="${aiPath2}"]`);
            if (r2) r2.checked = true;
        } else {
            if (!document.getElementById('popup_name').value) {
                document.getElementById('popup_name').value = 'Storefront Special Offers Popup';
            }
            document.getElementById('popup_pages').value = 'all_except_offers';
            document.getElementById('popup_button_url').value = '/offers';
            document.getElementById('popup_secondary_button_url').value = '/offers#promo-codes';
            const r1 = document.querySelector(`input[name="ai_image_path"][value="${aiPath1}"]`);
            if (r1) r1.checked = true;
        }
        updatePopupLivePreview();
    }

    function onPopupImagePicked(input) {
        const file = input.files && input.files[0];
        if (!file) { popupPickedDataUrl = ''; updatePopupLivePreview(); return; }
        const rm = document.getElementById('popup_remove_image');
        if (rm) rm.checked = false;
        const reader = new FileReader();
        reader.onload = function(e) { popupPickedDataUrl = e.target.result || ''; updatePopupLivePreview(); };
        reader.readAsDataURL(file);
    }

    function updatePopupLivePreview() {
        const rm = document.getElementById('popup_remove_image');
        const customImg = popupPickedDataUrl || ((rm && rm.checked) ? '' : existingPopupImageUrl);
        const useAi = !!document.getElementById('popup_use_ai_image')?.checked;
        const selectedAiPath = document.querySelector('input[name="ai_image_path"]:checked')?.value || aiPath1;
        const selectedAiUrl = aiImageUrls[selectedAiPath] || aiImageUrls[aiPath1] || '';

        const hasCustomImg = customImg !== '';
        const activeImg = hasCustomImg ? customImg : (useAi && selectedAiUrl ? selectedAiUrl : '');
        const hasImg = activeImg !== '';

        const pagesVal = document.getElementById('popup_pages')?.value || 'all_except_offers';
        const isOffersPageMode = pagesVal === 'offers_only';

        const rawBadge = (document.getElementById('popup_badge')?.value || '').trim();
        const rawTitle = (document.getElementById('popup_title')?.value || '').trim();
        const rawText = (document.getElementById('popup_text')?.value || '').trim();
        const showBtn = !!document.getElementById('popup_show_button')?.checked;
        const rawBtnText = (document.getElementById('popup_button_text')?.value || '').trim();
        const showSecBtn = showBtn && !!document.getElementById('popup_show_secondary_button')?.checked;
        const rawSecBtnText = (document.getElementById('popup_secondary_button_text')?.value || '').trim();

        const couponSel = document.getElementById('popup_coupon_id');
        const couponOpt = couponSel && couponSel.value ? couponSel.options[couponSel.selectedIndex] : null;
        const hasCoupon = !!(couponOpt && couponOpt.dataset.code);
        const cCode = hasCoupon ? couponOpt.dataset.code : '';
        const cDisc = hasCoupon ? (couponOpt.dataset.discount || '') : '';
        const cMin = hasCoupon ? (couponOpt.dataset.min || '') : '';

        const hasCustomText = rawBadge !== '' || rawTitle !== '' || rawText !== '';
        const isImageOnly = hasCustomImg && !hasCustomText && !hasCoupon && !showBtn;
        const shouldAutoDesign = (!hasCustomText && !hasCustomImg) || (!hasCustomText && hasCoupon);

        let dispBadge = rawBadge, dispTitle = rawTitle, dispText = rawText;
        if (shouldAutoDesign) {
            if (isOffersPageMode) {
                dispBadge = dispBadge || '🎁 EXCLUSIVE OFFERS PAGE VIP';
                dispTitle = dispTitle || (hasCoupon ? `Unlock ${cDisc} + Custom Offer Slots!` : 'Build Your Custom Deal & Unlock Promo Codes!');
                dispText = dispText || 'Pick your own perfumes in Custom Blank Offer Slots & tap any Promo Code below for extra savings — Cash on Delivery!';
            } else if (hasCoupon) {
                dispBadge = dispBadge || '🔥 SPECIAL OFFERS & PROMO CODE';
                dispTitle = dispTitle || `Unlock ${cDisc} on Your Order!`;
                dispText = dispText || `Use code ${cCode} at checkout${cMin ? ' (' + cMin + ')' : ''} or explore all live deals on our Offers page.`;
            } else {
                dispBadge = dispBadge || '🔥 SPECIAL OFFERS & PROMOS';
                dispTitle = dispTitle || 'Exclusive Perfume Offers & Promo Deals!';
                dispText = dispText || 'Grab curated perfume bundles, build-your-own offer slots, and active discount promo codes — Pay ৳0 Now with Cash on Delivery!';
            }
        }

        const dispBtn = rawBtnText || (isOffersPageMode ? '🎁 Jump to Live Offers ↓' : (hasCoupon ? '🔥 Claim Code & View Offers →' : '🔥 Explore Special Offers →'));
        const dispSecBtn = rawSecBtnText || (isOffersPageMode ? '🎟️ Jump to Promo Codes ↓' : '🎟️ View Promo Codes');

        const imgWrap = document.getElementById('prevPopupImgWrap');
        const imgEl = document.getElementById('prevPopupImg');
        const autoHeader = document.getElementById('prevPopupAutoHeader');
        if (hasImg) {
            imgEl.src = activeImg;
            imgWrap.style.display = 'block';
            imgEl.style.maxHeight = isImageOnly ? '420px' : '210px';
            autoHeader.style.display = 'none';
        } else {
            imgWrap.style.display = 'none';
            autoHeader.style.display = 'block';
        }

        document.getElementById('prevPopupBody').style.display = isImageOnly ? 'none' : 'block';
        const badgeEl = document.getElementById('prevPopupBadge');
        badgeEl.textContent = dispBadge;
        badgeEl.style.display = dispBadge !== '' ? 'inline-block' : 'none';
        const titleEl = document.getElementById('prevPopupTitle');
        titleEl.textContent = dispTitle;
        titleEl.style.display = dispTitle !== '' ? 'block' : 'none';
        const textEl = document.getElementById('prevPopupText');
        textEl.textContent = dispText;
        textEl.style.display = dispText !== '' ? 'block' : 'none';

        const couponBox = document.getElementById('prevPopupCouponBox');
        if (hasCoupon) {
            document.getElementById('prevPopupCouponCode').textContent = cCode;
            document.getElementById('prevPopupCouponMeta').textContent = cDisc + (cMin ? ' • ' + cMin : '');
            couponBox.style.display = 'block';
        } else {
            couponBox.style.display = 'none';
        }

        document.getElementById('prevPopupBtnWrap').style.display = showBtn ? 'flex' : 'none';
        document.getElementById('prevPopupBtn').textContent = dispBtn;
        const secBtnEl = document.getElementById('prevPopupSecondaryBtn');
        secBtnEl.style.display = showSecBtn ? 'inline-block' : 'none';
        secBtnEl.textContent = dispSecBtn;

        const modeNote = document.getElementById('prevPopupModeNote');
        if (isImageOnly) {
            modeNote.innerHTML = 'Mode: <strong style="color:#34d399;">Image-Only Poster Popup</strong>';
        } else if (isOffersPageMode) {
            modeNote.innerHTML = 'Target: <strong style="color:#34d399;">Offers Page Only (/offers)</strong>' + (!hasCustomImg && useAi ? ' with AI Gift Box Image' : '');
        } else if (!hasCustomImg && useAi) {
            modeNote.innerHTML = 'Mode: <strong style="color:#fb923c;">Built-in AI Banner + Smart Bilingual Copy</strong>';
        } else {
            modeNote.innerHTML = 'Mode: <strong style="color:#60a5fa;">Custom Popup Layout</strong>';
        }
    }

    document.addEventListener('DOMContentLoaded', updatePopupLivePreview);
</script>
