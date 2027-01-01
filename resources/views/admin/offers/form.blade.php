@extends('admin.layouts.app')
@section('title', $offer->exists ? 'Edit Offer' : 'Create Offer')
@section('page_title', $offer->exists ? '✏️ Edit Offer' : '➕ Create Special Offer')
@section('header_actions')
    <a href="{{ route('admin.offers.index') }}" class="btn btn-outline btn-sm">← Back to Offers</a>
@endsection

@section('content')
@php
    $isEdit = $offer->exists;
    $catalogData = $products->map(function ($p) {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category?->name ?? '',
            'size' => $p->bottle_size ?: ($p->ml_label ?? ''),
            'price' => (float) $p->display_price,
            'stock' => (int) $p->stock,
            'image' => $p->image ? asset('uploads/' . $p->image) : '',
            'is_active' => (bool) $p->is_active,
        ];
    })->values()->all();

    $categoryOptions = $categories->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values()->all();

    $initialFixed = old('fixed_products');
    if ($initialFixed === null) {
        $initialFixed = $isEdit
            ? $offer->products->map(fn($p) => [
                'product_id' => $p->id,
                'quantity' => max(1, (int) ($p->pivot->quantity ?? 1)),
            ])->values()->all()
            : [];
    }

    $initialSlots = old('blank_slots');
    if ($initialSlots === null) {
        $initialSlots = $isEdit ? $offer->normalized_blank_slots : [];
    }

    $startsAtVal = old('starts_at', $offer->starts_at ? $offer->starts_at->timezone(config('app.timezone', 'Asia/Dhaka'))->format('Y-m-d\TH:i') : '');
    $expiresAtVal = old('expires_at', $offer->expires_at ? $offer->expires_at->timezone(config('app.timezone', 'Asia/Dhaka'))->format('Y-m-d\TH:i') : '');
@endphp

@if($errors->any())
    <div class="alert alert-error" style="margin-bottom:18px;">
        <strong>Please fix the following errors:</strong>
        <ul style="margin:6px 0 0 18px; padding:0;">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ $isEdit ? route('admin.offers.update', $offer) : route('admin.offers.store') }}" method="POST" enctype="multipart/form-data" id="adminOfferForm">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    <div class="admin-grid-main-side">
        {{-- LEFT MAIN COLUMN --}}
        <div style="display:flex; flex-direction:column; gap:20px; min-width:0;">

            {{-- 1. OFFER DETAILS --}}
            <div class="admin-card">
                <div class="admin-card-header">
                    <h2>1. Offer Details</h2>
                </div>
                <div class="admin-card-body">
                    <div class="form-row">
                        <div class="form-group" style="flex:2;">
                            <label for="offerTitle">Offer Title <span style="color:#ef4444;">*</span></label>
                            <input type="text" id="offerTitle" name="title" value="{{ old('title', $offer->title) }}" required class="form-control" placeholder="e.g. Eid Flash Combo: Buy 2 Get 1 Custom Choice!">
                        </div>
                        <div class="form-group" style="flex:1;">
                            <label for="offerBadge">Badge Label <small style="color:var(--text-muted);">(Optional)</small></label>
                            <input type="text" id="offerBadge" name="badge_text" value="{{ old('badge_text', $offer->badge_text) }}" class="form-control" placeholder="e.g. 🔥 Flash Deal">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="offerDescription">Description <small style="color:var(--text-muted);">(Optional — shown on the Offers page)</small></label>
                        <textarea id="offerDescription" name="description" rows="3" class="form-control" placeholder="Highlight what makes this offer special...">{{ old('description', $offer->description) }}</textarea>
                    </div>

                    <div class="admin-modal-grid-2" style="gap:16px; align-items:start;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="offerImage">Custom Offer Banner / Image <small style="color:var(--text-muted);">(Wide 16:9 · Offers Page)</small></label>
                            @if($isEdit && $offer->image)
                                <div style="display:flex; align-items:center; gap:12px; margin-bottom:10px; flex-wrap:wrap;">
                                    <img src="{{ asset('uploads/' . $offer->image) }}" alt="{{ $offer->title }}" style="width:112px; height:64px; object-fit:cover; border-radius:8px; border:1px solid var(--border-color);">
                                    <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.8rem; color:#fca5a5; cursor:pointer;">
                                        <input type="checkbox" name="remove_image" value="1" style="accent-color:#ef4444;">
                                        Remove banner
                                    </label>
                                </div>
                            @endif
                            <input type="file" id="offerImage" name="image" accept="image/*" class="form-control">
                            <small style="color:var(--text-muted); font-size:0.72rem; display:block; margin-top:4px;">Shown on the Offers page &amp; single offer hero banner.</small>
                        </div>

                        <div class="form-group" style="margin-bottom:0; padding:12px; border-radius:10px; background:rgba(16,185,129,0.06); border:1px solid rgba(16,185,129,0.28);">
                            <label for="offerProductImage" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <span>🖼️ Product Main Image</span>
                                <span style="font-size:0.68rem; font-weight:800; padding:1px 7px; border-radius:999px; background:rgba(16,185,129,0.18); color:#10b981; border:1px solid rgba(16,185,129,0.35);">1:1 Square</span>
                            </label>
                            <div style="display:flex; align-items:center; gap:12px; margin-bottom:10px; flex-wrap:wrap;">
                                <img id="offerProductImagePreview"
                                     src="{{ ($isEdit && $offer->product_image) ? asset('uploads/' . $offer->product_image) : '' }}"
                                     alt="{{ $offer->title ?: '1:1 Preview' }}"
                                     style="width:76px; height:76px; aspect-ratio:1/1; object-fit:cover; border-radius:8px; border:1.5px solid rgba(16,185,129,0.45); {{ ($isEdit && $offer->product_image) ? 'display:block;' : 'display:none;' }}">
                                @if($isEdit && $offer->product_image)
                                    <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.8rem; color:#fca5a5; cursor:pointer;">
                                        <input type="checkbox" name="remove_product_image" value="1" style="accent-color:#ef4444;">
                                        Remove 1:1 image
                                    </label>
                                @endif
                            </div>
                            <input type="file" id="offerProductImage" name="product_image" accept="image/*" class="form-control" onchange="previewOfferSquareImage(this)">
                            <small style="color:var(--text-muted); font-size:0.72rem; display:block; margin-top:5px; line-height:1.45;">
                                Shown in <strong>Shop products</strong>, <strong>Facebook Catalog XML</strong> &amp; <strong>Google Merchant XML</strong> at exact <strong>1:1</strong> ratio (auto-formatted to square WebP on upload). Falls back to Offer Banner if blank.
                            </small>
                        </div>
                    </div>
                    <script>
                        function previewOfferSquareImage(input) {
                            const img = document.getElementById('offerProductImagePreview');
                            if (!img) return;
                            if (input.files && input.files[0]) {
                                const reader = new FileReader();
                                reader.onload = function (e) {
                                    img.src = e.target.result;
                                    img.style.display = 'block';
                                };
                                reader.readAsDataURL(input.files[0]);
                            }
                        }
                    </script>
                </div>
            </div>

            {{-- 2. FIXED INCLUDED PRODUCTS --}}
            <div class="admin-card">
                <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div>
                        <h2 style="margin:0;">2. Included Fixed Products</h2>
                        <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">Select one or multiple products bundled automatically in this offer.</div>
                    </div>
                    <span id="fixedProductsSumBadge" class="badge badge-info" style="font-size:0.78rem;">Regular Sum: ৳0</span>
                </div>
                <div class="admin-card-body">
                    <div class="admin-modal-grid-2" style="margin-bottom:12px; align-items:end;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="offerProductSearch">Quick Filter Products</label>
                            <input type="text" id="offerProductSearch" class="form-control" placeholder="🔍 Type perfume name, ml, or category..." oninput="filterOfferProductPicker(this.value)">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="offerProductSelect">Choose Product to Add</label>
                            <div style="display:flex; gap:8px;">
                                <select id="offerProductSelect" class="form-control" style="flex:1; min-width:0;"></select>
                                <button type="button" onclick="addSelectedFixedProduct()" class="btn btn-primary btn-sm" style="white-space:nowrap; font-weight:700;">➕ Add</button>
                            </div>
                        </div>
                    </div>

                    <div id="fixedProductsList" style="display:flex; flex-direction:column; gap:8px;"></div>
                    <div id="fixedProductsEmpty" style="padding:14px; border-radius:8px; border:1px dashed var(--border-color); text-align:center; font-size:0.82rem; color:var(--text-muted);">
                        No fixed products added yet. Select products above (or use Custom Blank Slots below so customers pick their own products!).
                    </div>
                </div>
            </div>

            {{-- 3. CUSTOM BLANK PRODUCT SLOTS --}}
            <div class="admin-card" style="border-color:rgba(139,92,246,0.35);">
                <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; background:rgba(139,92,246,0.08);">
                    <div>
                        <h2 style="margin:0;">3. Custom Blank Product Slots 🧩</h2>
                        <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">Add blank slots where customers visit the Offers page and pick ANY product (or filter by size/category/price) to fill the slot!</div>
                    </div>
                    <button type="button" onclick="addBlankSlotRow()" class="btn btn-primary btn-sm" style="font-weight:700;">➕ Add Blank Slot</button>
                </div>
                <div class="admin-card-body">
                    <div id="blankSlotsList" style="display:flex; flex-direction:column; gap:12px;"></div>
                    <div id="blankSlotsEmpty" style="padding:16px; border-radius:8px; border:1px dashed var(--border-color); text-align:center; font-size:0.82rem; color:var(--text-muted);">
                        No custom blank slots added. Click <strong>➕ Add Blank Slot</strong> if you want customers to choose a product themselves inside this offer (e.g. "Pick Any 15ml Perfume").
                    </div>
                </div>
            </div>

        </div>

        {{-- RIGHT SIDEBAR COLUMN: PRICING, DELIVERY, EXPIRY & SAVE --}}
        <div style="display:flex; flex-direction:column; gap:20px; min-width:0;">

            <div class="admin-card">
                <div class="admin-card-header">
                    <h2>Pricing &amp; Delivery</h2>
                </div>
                <div class="admin-card-body">
                    <div class="form-group">
                        <label for="offerPrice">Offer Price (৳) <span style="color:#ef4444;">*</span></label>
                        <input type="number" id="offerPrice" name="offer_price" step="0.01" min="0" required value="{{ old('offer_price', $offer->offer_price) }}" class="form-control" placeholder="e.g. 799">
                    </div>

                    <div class="form-group">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
                            <label for="originalPrice" style="margin:0;">Regular / Original Price (৳)</label>
                            <button type="button" onclick="fillOriginalFromFixed()" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.7rem;">Use Fixed Sum</button>
                        </div>
                        <input type="number" id="originalPrice" name="original_price" step="0.01" min="0" value="{{ old('original_price', $offer->original_price) }}" class="form-control" placeholder="Optional strike-through price">
                        <small style="color:var(--text-muted); font-size:0.74rem; display:block; margin-top:4px;">Used to display savings &amp; % OFF badge. Auto-calculates from fixed products if blank.</small>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
                            <label for="deliveryCharge" style="margin:0;">Delivery Charge (৳)</label>
                            <div style="display:flex; gap:4px;">
                                <button type="button" onclick="document.getElementById('deliveryCharge').value='0'" class="btn btn-outline btn-sm" style="padding:2px 7px; font-size:0.7rem;">Free (৳0)</button>
                                <button type="button" onclick="document.getElementById('deliveryCharge').value='70'" class="btn btn-outline btn-sm" style="padding:2px 7px; font-size:0.7rem;">৳70</button>
                                <button type="button" onclick="document.getElementById('deliveryCharge').value=''" class="btn btn-outline btn-sm" style="padding:2px 7px; font-size:0.7rem;">Default</button>
                            </div>
                        </div>
                        <input type="number" id="deliveryCharge" name="delivery_charge" step="0.01" min="0" value="{{ old('delivery_charge', $offer->delivery_charge) }}" class="form-control" placeholder="Leave blank for universal (৳{{ number_format($globalDelivery, 0) }})">
                        <small style="color:var(--text-muted); font-size:0.74rem; display:block; margin-top:4px;">Set <strong>0</strong> for Free Home Delivery, or leave blank for Universal Delivery Charge (৳{{ number_format($globalDelivery, 0) }}).</small>
                    </div>
                </div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header">
                    <h2>Schedule &amp; Status</h2>
                </div>
                <div class="admin-card-body">
                    <div class="form-group">
                        <label for="startsAt">Start Date &amp; Time <small style="color:var(--text-muted);">(Optional · BD Time)</small></label>
                        <input type="datetime-local" id="startsAt" name="starts_at" value="{{ $startsAtVal }}" class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="expiresAt">Expiry Date &amp; Time <small style="color:var(--text-muted);">(Optional · Shows Countdown)</small></label>
                        <input type="datetime-local" id="expiresAt" name="expires_at" value="{{ $expiresAtVal }}" class="form-control">
                        <small style="color:var(--text-muted); font-size:0.74rem; display:block; margin-top:4px;">Offer automatically hides once expired. Shows a live countdown timer while active!</small>
                    </div>

                    <div class="form-group">
                        <label for="sortOrder">Display Priority / Sort Order</label>
                        <input type="number" id="sortOrder" name="sort_order" value="{{ old('sort_order', $offer->sort_order ?? 0) }}" class="form-control">
                        <small style="color:var(--text-muted); font-size:0.74rem;">Lower number displays first (e.g. 0, 1, 2).</small>
                    </div>

                    <label style="display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); cursor:pointer; margin-bottom:12px;">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $offer->is_active ?? true) ? 'checked' : '' }} style="accent-color:var(--accent-primary);">
                        <span style="font-weight:700; color:var(--text-primary); font-size:0.88rem;">Active (Visible on Offers Page)</span>
                    </label>

                    <div style="padding:12px; border-radius:10px; background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3); margin-bottom:16px;">
                        <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; margin-bottom:10px;">
                            <input type="hidden" name="show_in_shop" value="0">
                            <input type="checkbox" id="showInShopToggle" name="show_in_shop" value="1" {{ old('show_in_shop', $offer->show_in_shop ?? false) ? 'checked' : '' }} style="accent-color:#10b981; margin-top:3px;">
                            <span>
                                <strong style="display:block; color:var(--text-primary); font-size:0.88rem;">🛍️ Also Show Directly in Shop Page</strong>
                                <small style="color:var(--text-muted); font-size:0.74rem; line-height:1.4; display:block;">Lists this offer (Fixed OR Custom Blank-Slot) directly inside the main <code>/shop</code> product grid &amp; instant search.</small>
                            </span>
                        </label>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="shopCategoryId" style="font-size:0.78rem; margin-bottom:4px;">Shop Category <small style="color:var(--text-muted);">(Optional)</small></label>
                            <select id="shopCategoryId" name="shop_category_id" class="form-control" style="font-size:0.82rem;">
                                <option value="">All Shop Products (No specific category)</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ (int) old('shop_category_id', $offer->shop_category_id ?? 0) === (int) $cat->id ? 'selected' : '' }}>
                                        {{ $cat->name }}
                                    </option>
                                @endforeach
                            </select>
                            <small style="color:var(--text-muted); font-size:0.72rem; display:block; margin-top:3px;">If chosen, shoppers filtering by this category on /shop will also see this offer.</small>
                        </div>
                    </div>

                    @if($isEdit)
                        @php $directOfferUrl = route('offers.show', $offer->slug); @endphp
                        <div style="padding:11px 12px; border-radius:10px; background:var(--bg-tertiary); border:1px solid var(--border-color); margin-bottom:16px;">
                            <div style="font-size:0.74rem; font-weight:700; color:var(--text-muted); margin-bottom:6px;">🔗 Direct Shareable Offer Link</div>
                            <div style="display:flex; gap:6px; align-items:center;">
                                <input type="text" readonly value="{{ $directOfferUrl }}" id="adminOfferDirectLink" class="form-control" style="font-size:0.75rem; padding:6px 8px; flex:1; min-width:0;">
                                <button type="button" class="btn btn-outline btn-sm" style="padding:6px 9px; font-size:0.74rem; white-space:nowrap;" onclick="navigator.clipboard?.writeText(document.getElementById('adminOfferDirectLink').value); this.textContent='✓ Copied'; setTimeout(() => this.textContent='📋 Copy', 1600);">📋 Copy</button>
                                <a href="{{ $directOfferUrl }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="padding:6px 9px; font-size:0.74rem; white-space:nowrap;">↗</a>
                            </div>
                        </div>
                    @endif

                    <button type="submit" class="btn btn-primary btn-block" style="padding:12px; font-weight:800;">
                        {{ $isEdit ? '💾 Update Special Offer' : '🚀 Publish Special Offer' }}
                    </button>
                </div>
            </div>

        </div>
    </div>
</form>

<script>
(function() {
    const CATALOG = @json($catalogData);
    const CATEGORIES = @json($categoryOptions);
    const INITIAL_FIXED = @json($initialFixed);
    const INITIAL_SLOTS = @json($initialSlots);

    const fixedMap = new Map(); // productId -> quantity
    let blankSlots = [];

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function getProductById(id) {
        return CATALOG.find(p => Number(p.id) === Number(id)) || null;
    }

    window.filterOfferProductPicker = function(query) {
        const sel = document.getElementById('offerProductSelect');
        if (!sel) return;
        const term = (query || '').trim().toLowerCase();
        const prev = sel.value;
        sel.innerHTML = '';

        const filtered = CATALOG.filter(p => {
            if (!term) return true;
            const hay = (p.name + ' ' + p.category + ' ' + p.size).toLowerCase();
            return hay.includes(term);
        });

        if (filtered.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'No matching products found';
            sel.appendChild(opt);
            return;
        }

        filtered.forEach(p => {
            const opt = document.createElement('option');
            opt.value = String(p.id);
            opt.textContent = `${p.name} — ৳${Math.round(p.price)} (Stock: ${p.stock})${p.is_active ? '' : ' [Inactive]'}`;
            if (String(p.id) === prev) opt.selected = true;
            sel.appendChild(opt);
        });
    };

    window.addSelectedFixedProduct = function() {
        const sel = document.getElementById('offerProductSelect');
        if (!sel || !sel.value) return;
        const pid = Number(sel.value);
        if (!pid) return;
        fixedMap.set(pid, Math.min(99, (fixedMap.get(pid) || 0) + 1));
        renderFixedProducts();
    };

    window.updateFixedProductQty = function(pid, qty) {
        const n = Math.max(1, Math.min(99, parseInt(qty, 10) || 1));
        fixedMap.set(Number(pid), n);
        updateFixedSumBadge();
    };

    window.removeFixedProduct = function(pid) {
        fixedMap.delete(Number(pid));
        renderFixedProducts();
    };

    function computeFixedSum() {
        let sum = 0;
        fixedMap.forEach((qty, pid) => {
            const p = getProductById(pid);
            if (p) sum += (Number(p.price) * Number(qty));
        });
        return sum;
    }

    function updateFixedSumBadge() {
        const el = document.getElementById('fixedProductsSumBadge');
        if (el) el.textContent = 'Regular Sum: ৳' + computeFixedSum().toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    }

    window.fillOriginalFromFixed = function() {
        const sum = computeFixedSum();
        if (sum > 0) {
            document.getElementById('originalPrice').value = sum.toFixed(2);
        }
    };

    function renderFixedProducts() {
        const list = document.getElementById('fixedProductsList');
        const empty = document.getElementById('fixedProductsEmpty');
        if (!list) return;
        list.innerHTML = '';

        const entries = Array.from(fixedMap.entries());
        if (empty) empty.style.display = entries.length === 0 ? 'block' : 'none';

        entries.forEach(([pid, qty], idx) => {
            const p = getProductById(pid);
            if (!p) return;
            const row = document.createElement('div');
            row.style.cssText = 'display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); flex-wrap:wrap;';
            row.innerHTML = `
                <input type="hidden" name="fixed_products[${idx}][product_id]" value="${p.id}">
                <div style="width:40px; height:40px; border-radius:6px; overflow:hidden; background:var(--bg-card); flex-shrink:0; display:flex; align-items:center; justify-content:center;">
                    ${p.image ? `<img src="${esc(p.image)}" alt="" style="width:100%; height:100%; object-fit:cover;">` : '🧴'}
                </div>
                <div style="flex:1; min-width:150px;">
                    <div style="font-weight:700; font-size:0.86rem; color:var(--text-primary);">${esc(p.name)}</div>
                    <div style="font-size:0.74rem; color:var(--text-muted);">৳${Math.round(p.price)} · Stock: ${p.stock}</div>
                </div>
                <div style="display:flex; align-items:center; gap:6px;">
                    <label style="font-size:0.75rem; color:var(--text-muted); margin:0;">Qty</label>
                    <input type="number" name="fixed_products[${idx}][quantity]" value="${qty}" min="1" max="99" onchange="updateFixedProductQty(${p.id}, this.value)" class="form-control" style="width:66px; padding:5px 8px; text-align:center;">
                    <button type="button" onclick="removeFixedProduct(${p.id})" class="btn btn-sm" style="padding:5px 9px; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);">✕</button>
                </div>
            `;
            list.appendChild(row);
        });

        updateFixedSumBadge();
    }

    window.addBlankSlotRow = function(preset) {
        const nextNum = blankSlots.length + 1;
        blankSlots.push({
            label: preset?.label || `Choose Product #${nextNum}`,
            allowed_category_id: preset?.allowed_category_id ? String(preset.allowed_category_id) : '',
            allowed_bottle_size: preset?.allowed_bottle_size || '',
            max_price: preset?.max_price !== null && preset?.max_price !== undefined && preset?.max_price !== '' ? String(preset.max_price) : '',
        });
        renderBlankSlots();
    };

    window.removeBlankSlotRow = function(idx) {
        blankSlots.splice(idx, 1);
        renderBlankSlots();
    };

    window.updateBlankSlotField = function(idx, field, val) {
        if (blankSlots[idx]) blankSlots[idx][field] = val;
    };

    function renderBlankSlots() {
        const list = document.getElementById('blankSlotsList');
        const empty = document.getElementById('blankSlotsEmpty');
        if (!list) return;
        list.innerHTML = '';

        if (empty) empty.style.display = blankSlots.length === 0 ? 'block' : 'none';

        const catOptsHtml = (selected) => {
            let html = '<option value="">Any Category</option>';
            CATEGORIES.forEach(c => {
                html += `<option value="${c.id}" ${String(selected) === String(c.id) ? 'selected' : ''}>${esc(c.name)}</option>`;
            });
            return html;
        };

        const sizeOptsHtml = (selected) => {
            const sizes = [
                ['', 'Any Size'],
                ['5ml', '5ml'],
                ['6ml', '6ml'],
                ['15ml', '15ml'],
                ['30ml', '30ml'],
                ['combo', 'Combo'],
            ];
            return sizes.map(([val, lbl]) => `<option value="${val}" ${String(selected) === val ? 'selected' : ''}>${lbl}</option>`).join('');
        };

        blankSlots.forEach((slot, idx) => {
            const card = document.createElement('div');
            card.style.cssText = 'padding:12px 14px; border-radius:10px; background:var(--bg-tertiary); border:1px dashed rgba(139,92,246,0.5);';
            card.innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
                    <strong style="font-size:0.84rem; color:#c4b5fd;">🧩 Custom Blank Slot #${idx + 1}</strong>
                    <button type="button" onclick="removeBlankSlotRow(${idx})" class="btn btn-sm" style="padding:3px 9px; font-size:0.74rem; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);">Remove Slot</button>
                </div>
                <div class="admin-modal-grid-2" style="margin-bottom:8px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="font-size:0.78rem;">Slot Title / Prompt for Customer</label>
                        <input type="text" name="blank_slots[${idx}][label]" value="${esc(slot.label)}" oninput="updateBlankSlotField(${idx}, 'label', this.value)" class="form-control" placeholder="e.g. Pick Any 6ml Perfume">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="font-size:0.78rem;">Restrict by Bottle Size <small style="color:var(--text-muted);">(Optional)</small></label>
                        <select name="blank_slots[${idx}][allowed_bottle_size]" onchange="updateBlankSlotField(${idx}, 'allowed_bottle_size', this.value)" class="form-control">${sizeOptsHtml(slot.allowed_bottle_size)}</select>
                    </div>
                </div>
                <div class="admin-modal-grid-2">
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="font-size:0.78rem;">Restrict by Category <small style="color:var(--text-muted);">(Optional)</small></label>
                        <select name="blank_slots[${idx}][allowed_category_id]" onchange="updateBlankSlotField(${idx}, 'allowed_category_id', this.value)" class="form-control">${catOptsHtml(slot.allowed_category_id)}</select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="font-size:0.78rem;">Max Product Price ৳ <small style="color:var(--text-muted);">(Optional)</small></label>
                        <input type="number" step="0.01" min="0" name="blank_slots[${idx}][max_price]" value="${esc(slot.max_price)}" oninput="updateBlankSlotField(${idx}, 'max_price', this.value)" class="form-control" placeholder="No limit">
                    </div>
                </div>
            `;
            list.appendChild(card);
        });
    }

    // Initialize
    window.filterOfferProductPicker('');
    (INITIAL_FIXED || []).forEach(row => {
        if (row && row.product_id) {
            fixedMap.set(Number(row.product_id), Math.max(1, parseInt(row.quantity || '1', 10) || 1));
        }
    });
    renderFixedProducts();

    (INITIAL_SLOTS || []).forEach(slot => {
        addBlankSlotRow(slot);
    });
    if (blankSlots.length === 0) renderBlankSlots();
})();
</script>
@endsection
