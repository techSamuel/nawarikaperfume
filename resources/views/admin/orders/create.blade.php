@extends('admin.layouts.app')
@section('title', 'Add WhatsApp / Messenger Order')
@section('page_title', 'Add WhatsApp / Messenger Purchase')
@section('header_actions')
    <a href="{{ route('admin.orders.index') }}" class="btn btn-outline btn-sm">← Back to Orders</a>
@endsection

@section('content')
@php
    $productsPayload = $products->map(function ($p) {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category?->name ?? '',
            'price' => (float) ($p->sale_price ?? $p->price),
            'regular_price' => (float) $p->price,
            'delivery_charge' => $p->delivery_charge !== null ? (float) $p->delivery_charge : null,
            'stock' => (int) $p->stock,
            'is_active' => (bool) $p->is_active,
        ];
    })->values()->all();

    $selectedSource = old('order_source', $defaultSource ?? 'whatsapp');
    $defaultActionSrc = old('capi_action_source', in_array($selectedSource, ['whatsapp', 'messenger'], true) ? 'chat' : ($selectedSource === 'phone' ? 'phone_call' : 'website'));
    $oldItems = old('items', [['product_id' => '', 'product_name' => '', 'price' => '', 'quantity' => 1]]);
@endphp

@if($errors->any())
    <div class="alert alert-error" style="margin-bottom: 18px;">
        <strong>Please fix the following errors:</strong>
        <ul style="margin: 6px 0 0 18px; padding: 0;">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ route('admin.orders.store') }}" method="POST" id="manualOrderForm">
    @csrf

    <div class="manual-order-grid">
        {{-- LEFT COLUMN: CHANNEL, SMART PASTE, CUSTOMER & ITEMS --}}
        <div style="display:flex; flex-direction:column; gap:20px; min-width:0;">

            {{-- 1. ORDER CHANNEL SELECTOR --}}
            <div class="admin-card">
                <div class="admin-card-header">
                    <h2>1. Order Channel</h2>
                    <span style="font-size:0.78rem; color:var(--text-muted);">Where did the customer purchase?</span>
                </div>
                <div class="admin-card-body">
                    <div class="channel-picker-grid">
                        <label class="channel-card channel-whatsapp {{ $selectedSource === 'whatsapp' ? 'is-selected' : '' }}">
                            <input type="radio" name="order_source" value="whatsapp" {{ $selectedSource === 'whatsapp' ? 'checked' : '' }} onchange="onChannelChange('whatsapp')">
                            <span class="channel-icon">💬</span>
                            <span class="channel-title">WhatsApp</span>
                            <span class="channel-sub">CAPI action_source: chat</span>
                        </label>
                        <label class="channel-card channel-messenger {{ $selectedSource === 'messenger' ? 'is-selected' : '' }}">
                            <input type="radio" name="order_source" value="messenger" {{ $selectedSource === 'messenger' ? 'checked' : '' }} onchange="onChannelChange('messenger')">
                            <span class="channel-icon">💙</span>
                            <span class="channel-title">Messenger</span>
                            <span class="channel-sub">CAPI action_source: chat</span>
                        </label>
                        <label class="channel-card channel-phone {{ $selectedSource === 'phone' ? 'is-selected' : '' }}">
                            <input type="radio" name="order_source" value="phone" {{ $selectedSource === 'phone' ? 'checked' : '' }} onchange="onChannelChange('phone')">
                            <span class="channel-icon">📞</span>
                            <span class="channel-title">Phone / Direct</span>
                            <span class="channel-sub">CAPI action_source: phone_call</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- 2. SMART CHAT PASTE + CUSTOMER DETAILS --}}
            <div class="admin-card">
                <div class="admin-card-header">
                    <h2>2. Customer Details</h2>
                    <button type="button" class="btn btn-outline btn-sm" onclick="toggleSmartPaste()" style="font-size:0.76rem;">
                        📋 Smart Paste from Chat
                    </button>
                </div>
                <div class="admin-card-body">
                    {{-- Smart Chat Paste Box --}}
                    <div id="smartPasteBox" style="display:none; margin-bottom:18px; padding:14px; border-radius:10px; background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3);">
                        <label style="display:block; font-size:0.8rem; font-weight:700; color:#34d399; margin-bottom:6px;">
                            Paste WhatsApp / Messenger customer message (Bangla or English)
                        </label>
                        <textarea id="smartPasteInput" rows="3" class="form-control" placeholder="নাম: রাকিব হাসান&#10;ঠিকানা: ধানমন্ডি ১৫, ঢাকা&#10;মোবাইল: ০১৭১২৩৪৫৬৭৮"></textarea>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-top:8px; flex-wrap:wrap;">
                            <span id="smartPasteStatus" style="font-size:0.76rem; color:var(--text-muted);">Detects Name, Phone (English/Bangla digits), and Address automatically.</span>
                            <button type="button" class="btn btn-primary btn-sm" onclick="parseSmartPaste()">✨ Auto-Fill Fields</button>
                        </div>
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="custName">Customer Name <span style="color:#ef4444;">*</span></label>
                            <input type="text" id="custName" name="name" value="{{ old('name') }}" required class="form-control" placeholder="e.g. Rakib Hasan">
                        </div>
                        <div class="form-group">
                            <label for="custPhone">Phone Number <span style="color:#ef4444;">*</span></label>
                            <input type="text" id="custPhone" name="phone" value="{{ old('phone') }}" required class="form-control" placeholder="01XXXXXXXXX (English or বাংলা)">
                            <small style="color:var(--text-muted); font-size:0.74rem;">Sent hashed (SHA-256 <code>8801...</code>) to Meta CAPI &amp; matched with prior orders.</small>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="custAddress">Full Delivery Address <span style="color:#ef4444;">*</span></label>
                        <textarea id="custAddress" name="address" rows="2" required class="form-control" placeholder="House, Road, Area, Thana, District...">{{ old('address') }}</textarea>
                    </div>

                    <div class="form-row-3">
                        <div class="form-group">
                            <label for="custCity">City / District <span style="color:var(--text-muted); font-weight:400;">(Optional)</span></label>
                            <input type="text" id="custCity" name="city" value="{{ old('city') }}" class="form-control" placeholder="Auto-detected from address">
                        </div>
                        <div class="form-group">
                            <label for="custZip">Postal / ZIP <span style="color:var(--text-muted); font-weight:400;">(Optional)</span></label>
                            <input type="text" id="custZip" name="zip" value="{{ old('zip') }}" class="form-control" placeholder="e.g. 1209">
                        </div>
                        <div class="form-group">
                            <label for="custEmail">Email <span style="color:var(--text-muted); font-weight:400;">(Optional)</span></label>
                            <input type="email" id="custEmail" name="email" value="{{ old('email') }}" class="form-control" placeholder="Improves Meta EMQ">
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label for="orderNotes">Order Notes / Selected Scents <span style="color:var(--text-muted); font-weight:400;">(Optional)</span></label>
                        <textarea id="orderNotes" name="notes" rows="2" class="form-control" placeholder="e.g. Custom combo perfumes: Sauvage, Bleu de Chanel, Hawas Fire...">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>

            {{-- 3. PRODUCTS / COMBO ITEMS --}}
            <div class="admin-card">
                <div class="admin-card-header" style="flex-wrap:wrap; gap:10px;">
                    <h2>3. Products &amp; Pricing</h2>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button type="button" class="btn btn-primary btn-sm" onclick="addOrderItemRow()">+ Add Product</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="addOrderItemRow({ custom: true })">+ Custom Item</button>
                    </div>
                </div>
                <div class="admin-card-body">
                    @if($comboPacks->count() > 0)
                        <div style="margin-bottom:16px;">
                            <div style="font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted); margin-bottom:8px;">
                                🧪 Quick-Add Custom Combo Pack
                            </div>
                            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                @foreach($comboPacks as $pack)
                                    <button type="button"
                                            class="btn btn-outline btn-sm"
                                            style="font-size:0.78rem; border-color:rgba(139,92,246,0.4); color:#c4b5fd;"
                                            onclick='addComboPackPreset(@json($pack->name . " (" . $pack->item_count . " × " . $pack->bottle_size . ")"), {{ (float) $pack->price }}, {{ $pack->delivery_charge !== null ? (float) $pack->delivery_charge : 0 }})'>
                                        + {{ $pack->name }} (৳{{ number_format((float) $pack->price, 0) }})
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div style="margin-bottom:12px;">
                        <input type="text" id="productCatalogFilter" class="form-control" placeholder="🔍 Quick filter product dropdowns by perfume name or ml (e.g. Sauvage, 15ml, Combo)..." oninput="filterProductDropdowns(this.value)" style="font-size:0.84rem; padding:8px 12px;">
                    </div>

                    <div id="orderItemsContainer" style="display:flex; flex-direction:column; gap:12px;">
                        {{-- Rows rendered by JS --}}
                    </div>
                </div>
            </div>

        </div>

        {{-- RIGHT COLUMN: SUMMARY, META CAPI & SUBMIT --}}
        <div style="display:flex; flex-direction:column; gap:20px; min-width:0;">

            {{-- ORDER TOTALS & STATUS --}}
            <div class="admin-card">
                <div class="admin-card-header">
                    <h2>Order Summary</h2>
                </div>
                <div class="admin-card-body">
                    <div class="summary-line">
                        <span>Subtotal</span>
                        <strong id="summarySubtotal">৳0.00</strong>
                    </div>

                    <div class="form-group" style="margin:14px 0;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                            <label for="shippingInput" style="margin:0;">Delivery Charge (৳)</label>
                            <div style="display:flex; gap:4px;">
                                <button type="button" class="quick-ship-btn" onclick="setShipping(0)">Free</button>
                                <button type="button" class="quick-ship-btn" onclick="setShipping(70)">৳70</button>
                                <button type="button" class="quick-ship-btn" onclick="setShipping(120)">৳120</button>
                            </div>
                        </div>
                        <input type="number" id="shippingInput" name="shipping" step="0.01" min="0" value="{{ old('shipping', $defaultShipping) }}" required class="form-control" oninput="recalcTotals()">
                    </div>

                    <div class="summary-line summary-total">
                        <span>Total (COD)</span>
                        <strong id="summaryTotal" style="color:var(--accent-primary);">৳0.00</strong>
                    </div>

                    <div class="form-group" style="margin-top:16px; margin-bottom:0;">
                        <label for="orderStatus">Initial Order Status</label>
                        <select id="orderStatus" name="status" class="form-control" required>
                            @php $oldStatus = old('status', 'confirm'); @endphp
                            <option value="confirm" {{ $oldStatus === 'confirm' ? 'selected' : '' }}>Confirm (Recommended)</option>
                            <option value="pending" {{ $oldStatus === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="processing" {{ $oldStatus === 'processing' ? 'selected' : '' }}>Processing</option>
                            <option value="shipped" {{ $oldStatus === 'shipped' ? 'selected' : '' }}>Shipped</option>
                            <option value="delivered" {{ $oldStatus === 'delivered' ? 'selected' : '' }}>Delivered</option>
                        </select>
                    </div>
                </div>
            </div>

            {{-- META CAPI PURCHASE SETTINGS --}}
            <div class="admin-card" style="border-color:rgba(99,102,241,0.38);">
                <div class="admin-card-header" style="background:rgba(99,102,241,0.08);">
                    <h2>📈 Meta CAPI Purchase</h2>
                    @if($capiConfigured)
                        <span class="badge badge-success" style="font-size:0.7rem;">{{ $capiTestMode ? 'TEST MODE' : 'LIVE READY' }}</span>
                    @else
                        <span class="badge badge-danger" style="font-size:0.7rem;">NOT CONFIGURED</span>
                    @endif
                </div>
                <div class="admin-card-body">
                    @if(!$capiConfigured)
                        <div style="padding:10px 12px; border-radius:8px; background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.35); color:#fca5a5; font-size:0.8rem; margin-bottom:14px;">
                            ⚠️ Meta Pixel ID or CAPI Access Token is missing. Configure them in <a href="{{ route('admin.settings.index', ['tab' => 'tracking']) }}" style="color:#fff; text-decoration:underline;">Settings → Tracking &amp; API</a> so Purchase events can be sent.
                        </div>
                    @endif

                    <label class="capi-toggle-row">
                        <input type="hidden" name="send_capi_purchase" value="0">
                        <input type="checkbox" id="sendCapiCheckbox" name="send_capi_purchase" value="1" {{ old('send_capi_purchase', '1') ? 'checked' : '' }} onchange="updateSubmitLabel()">
                        <div>
                            <div style="font-weight:700; color:var(--text-primary); font-size:0.9rem;">Send <code>Purchase</code> event to Meta CAPI now</div>
                            <div style="font-size:0.76rem; color:var(--text-muted); margin-top:2px;">
                                Sends value (BDT), items, SHA-256 phone, name, city/division, ZIP, country (BD), external_id, and any matched fbp/fbc from prior visits.
                            </div>
                        </div>
                    </label>

                    <div class="form-group" style="margin-top:14px;">
                        <label for="capiActionSource">Meta CAPI <code>action_source</code></label>
                        <select id="capiActionSource" name="capi_action_source" class="form-control">
                            <option value="chat" {{ $defaultActionSrc === 'chat' ? 'selected' : '' }}>chat — WhatsApp / Messenger Sale (Recommended)</option>
                            <option value="website" {{ $defaultActionSrc === 'website' ? 'selected' : '' }}>website — Website Attribution</option>
                            <option value="phone_call" {{ $defaultActionSrc === 'phone_call' ? 'selected' : '' }}>phone_call — Phone Order</option>
                            <option value="other" {{ $defaultActionSrc === 'other' ? 'selected' : '' }}>other — Offline / Other</option>
                        </select>
                        <small style="color:var(--text-muted); font-size:0.73rem;">
                            Meta's Conversions API uses <code>chat</code> for WhatsApp/Messenger orders without requiring browser UA/URL.
                        </small>
                    </div>

                    <div style="display:flex; flex-direction:column; gap:10px; padding-top:10px; border-top:1px solid var(--border-color);">
                        <label style="display:flex; align-items:center; gap:8px; font-size:0.84rem; cursor:pointer;">
                            <input type="hidden" name="decrement_stock" value="0">
                            <input type="checkbox" name="decrement_stock" value="1" {{ old('decrement_stock', '1') ? 'checked' : '' }}>
                            <span>Auto-deduct product stock for catalog items</span>
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:0.84rem; cursor:pointer;">
                            <input type="hidden" name="run_fraud_check" value="0">
                            <input type="checkbox" name="run_fraud_check" value="1" {{ old('run_fraud_check', $steadfastEnabled ? '1' : '0') ? 'checked' : '' }}>
                            <span>Run Steadfast / Store fraud risk check automatically</span>
                        </label>
                    </div>

                    {{-- OPTIONAL ADVANCED ATTRIBUTION --}}
                    <details style="margin-top:14px; padding-top:12px; border-top:1px solid var(--border-color);">
                        <summary style="cursor:pointer; font-size:0.8rem; font-weight:700; color:var(--text-secondary);">
                            ⚙️ Advanced Attribution &amp; Timestamp (Optional)
                        </summary>
                        <div style="margin-top:12px; display:flex; flex-direction:column; gap:10px;">
                            <div class="form-group" style="margin:0;">
                                <label for="orderDate" style="font-size:0.78rem;">Order Date &amp; Time (BD Time)</label>
                                <input type="datetime-local" id="orderDate" name="order_date" value="{{ old('order_date') }}" class="form-control">
                                <small style="color:var(--text-muted); font-size:0.71rem;">Leave blank for right now. Meta accepts timestamps up to 7 days back.</small>
                            </div>
                            <div class="form-group" style="margin:0;">
                                <label for="fbcInput" style="font-size:0.78rem;">Facebook Click ID (<code>fbclid</code> or <code>_fbc</code>)</label>
                                <input type="text" id="fbcInput" name="fbc" value="{{ old('fbc') }}" class="form-control" placeholder="Optional — auto-matched from prior orders if empty">
                            </div>
                            <div class="form-group" style="margin:0;">
                                <label for="fbpInput" style="font-size:0.78rem;">Meta Browser ID (<code>_fbp</code>)</label>
                                <input type="text" id="fbpInput" name="fbp" value="{{ old('fbp') }}" class="form-control" placeholder="Optional">
                            </div>
                        </div>
                    </details>

                    <button type="submit" id="manualOrderSubmitBtn" class="btn btn-primary" style="width:100%; margin-top:18px; padding:12px 16px; font-weight:800; font-size:0.95rem;">
                        ✅ Create Order &amp; Send CAPI Purchase
                    </button>
                </div>
            </div>

        </div>
    </div>
</form>

<style>
.manual-order-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(300px, 0.95fr);
    gap: 20px;
    align-items: start;
}
.channel-picker-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.channel-card {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 3px;
    padding: 14px 14px;
    border-radius: 12px;
    border: 1.5px solid var(--border-color);
    background: var(--bg-tertiary);
    cursor: pointer;
    transition: all 0.18s ease;
}
.channel-card input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}
.channel-icon { font-size: 1.35rem; line-height: 1; margin-bottom: 2px; }
.channel-title { font-weight: 800; font-size: 0.94rem; color: var(--text-primary); }
.channel-sub { font-size: 0.72rem; color: var(--text-muted); font-family: monospace; }
.channel-whatsapp.is-selected {
    border-color: #25D366;
    background: rgba(37, 211, 102, 0.12);
    box-shadow: 0 0 0 1px rgba(37, 211, 102, 0.25);
}
.channel-messenger.is-selected {
    border-color: #0084FF;
    background: rgba(0, 132, 255, 0.12);
    box-shadow: 0 0 0 1px rgba(0, 132, 255, 0.25);
}
.channel-phone.is-selected {
    border-color: #f59e0b;
    background: rgba(245, 158, 11, 0.12);
    box-shadow: 0 0 0 1px rgba(245, 158, 11, 0.25);
}
.form-row-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.form-row-3 {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.order-item-row {
    padding: 12px;
    border-radius: 10px;
    border: 1px solid var(--border-color);
    background: var(--bg-tertiary);
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.order-item-row-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.8fr) 115px 80px 95px 36px;
    gap: 8px;
    align-items: end;
}
.summary-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.92rem;
    color: var(--text-secondary);
}
.summary-total {
    font-size: 1.15rem;
    color: var(--text-primary);
    padding-top: 12px;
    border-top: 1px solid var(--border-color);
}
.quick-ship-btn {
    padding: 2px 8px;
    border-radius: 6px;
    border: 1px solid var(--border-color);
    background: var(--bg-tertiary);
    color: var(--text-secondary);
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
}
.quick-ship-btn:hover {
    border-color: var(--accent-primary);
    color: var(--text-primary);
}
.capi-toggle-row {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px;
    border-radius: 10px;
    background: rgba(16, 185, 129, 0.08);
    border: 1px solid rgba(16, 185, 129, 0.3);
    cursor: pointer;
}
.capi-toggle-row input[type="checkbox"] {
    margin-top: 3px;
    width: 17px;
    height: 17px;
    accent-color: #10b981;
    flex-shrink: 0;
}
@media (max-width: 960px) {
    .manual-order-grid { grid-template-columns: 1fr; }
}
@media (max-width: 680px) {
    .channel-picker-grid, .form-row-2, .form-row-3 { grid-template-columns: 1fr; }
    .order-item-row-grid { grid-template-columns: 1fr 1fr; }
    .order-item-row-grid > :first-child { grid-column: 1 / -1; }
}
</style>

<script>
const CATALOG_PRODUCTS = @json($productsPayload);
const INITIAL_ITEMS = @json($oldItems);
let itemRowCounter = 0;

function onChannelChange(source) {
    document.querySelectorAll('.channel-card').forEach(el => el.classList.remove('is-selected'));
    const active = document.querySelector(`.channel-${source}`);
    if (active) active.classList.add('is-selected');

    const actionSelect = document.getElementById('capiActionSource');
    if (actionSelect) {
        if (source === 'whatsapp' || source === 'messenger') {
            actionSelect.value = 'chat';
        } else if (source === 'phone') {
            actionSelect.value = 'phone_call';
        }
    }
}

function updateSubmitLabel() {
    const chk = document.getElementById('sendCapiCheckbox');
    const btn = document.getElementById('manualOrderSubmitBtn');
    if (!btn || !chk) return;
    btn.textContent = chk.checked
        ? '✅ Create Order & Send CAPI Purchase'
        : '💾 Create Order (Without CAPI)';
}

function toggleSmartPaste() {
    const box = document.getElementById('smartPasteBox');
    if (!box) return;
    const isHidden = box.style.display === 'none';
    box.style.display = isHidden ? 'block' : 'none';
    if (isHidden) document.getElementById('smartPasteInput')?.focus();
}

function bnToEnDigits(str) {
    const map = { '০':'0','১':'1','২':'2','৩':'3','৪':'4','৫':'5','৬':'6','৭':'7','৮':'8','৯':'9' };
    return String(str || '').replace(/[০-৯]/g, d => map[d] || d);
}

function parseSmartPaste() {
    const raw = (document.getElementById('smartPasteInput')?.value || '').trim();
    const statusEl = document.getElementById('smartPasteStatus');
    if (!raw) return;

    const normalized = bnToEnDigits(raw);
    const lines = normalized.split(/\r?\n/).map(l => l.trim()).filter(Boolean);

    let name = '';
    let phone = '';
    let addressParts = [];

    const phoneMatch = normalized.match(/(?:\+?88)?0?1[3-9]\d{8}/);
    if (phoneMatch) {
        phone = phoneMatch[0].replace(/^\+?88/, '');
        if (phone.length === 10 && phone.startsWith('1')) phone = '0' + phone;
    }

    lines.forEach(line => {
        const cleanLine = line.replace(/^[\p{Emoji}\u200d\ufe0f\s•\-*]+/gu, '').trim();
        if (/^(?:নাম|name)\s*[:：\-]/i.test(cleanLine)) {
            name = cleanLine.replace(/^(?:নাম|name)\s*[:：\-]\s*/i, '').trim();
        } else if (/^(?:ঠিকানা|সম্পূর্ণ ঠিকানা|address|location|বাসা)\s*[:：\-]/i.test(cleanLine)) {
            addressParts.push(cleanLine.replace(/^(?:ঠিকানা|সম্পূর্ণ ঠিকানা|address|location|বাসা)\s*[:：\-]\s*/i, '').trim());
        } else if (/^(?:মোবাইল|ফোন|নাম্বার|নম্বর|phone|mobile|cell|contact)\s*[:：\-]/i.test(cleanLine)) {
            const p = cleanLine.replace(/^(?:মোবাইল|ফোন|নাম্বার|নম্বর|phone|mobile|cell|contact)\s*[:：\-]\s*/i, '').trim();
            if (!phone && p) phone = p;
        } else if (phone && cleanLine.includes(phone) && cleanLine.length <= phone.length + 8) {
            // phone-only line
        } else {
            if (!name) {
                name = cleanLine;
            } else {
                addressParts.push(cleanLine);
            }
        }
    });

    if (name) document.getElementById('custName').value = name;
    if (phone) document.getElementById('custPhone').value = phone;
    if (addressParts.length > 0) document.getElementById('custAddress').value = addressParts.join(', ');

    if (statusEl) {
        statusEl.style.color = '#34d399';
        statusEl.textContent = '✓ Auto-filled customer fields! Please double-check before saving.';
    }
}

function buildProductOptionsHtml(selectedId, filterText = '') {
    const q = (filterText || '').trim().toLowerCase();
    let html = '<option value="">-- Custom / Free-Text Item --</option>';
    CATALOG_PRODUCTS.forEach(p => {
        const isSelected = String(p.id) === String(selectedId);
        if (q && !isSelected) {
            const hay = (p.name + ' ' + p.category).toLowerCase();
            if (!hay.includes(q)) return;
        }
        const label = `${p.name} — ৳${p.price.toFixed(0)}${p.category ? ' [' + p.category + ']' : ''} (Stock: ${p.stock})`;
        html += `<option value="${p.id}" ${isSelected ? 'selected' : ''}>${escapeHtml(label)}</option>`;
    });
    return html;
}

function escapeHtml(str) {
    const d = document.createElement('div');
    d.textContent = String(str ?? '');
    return d.innerHTML;
}

function addOrderItemRow(preset = {}) {
    const container = document.getElementById('orderItemsContainer');
    const idx = itemRowCounter++;
    const filterVal = document.getElementById('productCatalogFilter')?.value || '';

    const pid = preset.product_id ? String(preset.product_id) : '';
    const pname = preset.product_name || '';
    const price = preset.price !== undefined && preset.price !== '' ? preset.price : '';
    const qty = preset.quantity ? parseInt(preset.quantity, 10) : 1;

    const row = document.createElement('div');
    row.className = 'order-item-row';
    row.dataset.rowIdx = String(idx);
    row.innerHTML = `
        <div>
            <label style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:4px;">Select Catalog Product (Optional)</label>
            <select name="items[${idx}][product_id]" class="form-control item-product-select" onchange="onProductSelectChange(this)" style="font-size:0.86rem;">
                ${buildProductOptionsHtml(pid, filterVal)}
            </select>
        </div>
        <div class="order-item-row-grid">
            <div>
                <label style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:4px;">Item Name <span style="color:#ef4444;">*</span></label>
                <input type="text" name="items[${idx}][product_name]" value="${escapeHtml(pname)}" required class="form-control item-name-input" placeholder="Product or Combo name">
            </div>
            <div>
                <label style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:4px;">Unit Price (৳)</label>
                <input type="number" step="0.01" min="0" name="items[${idx}][price]" value="${escapeHtml(price)}" required class="form-control item-price-input" placeholder="0" oninput="recalcTotals()">
            </div>
            <div>
                <label style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:4px;">Qty</label>
                <input type="number" min="1" max="999" name="items[${idx}][quantity]" value="${qty}" required class="form-control item-qty-input" oninput="recalcTotals()">
            </div>
            <div>
                <label style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:4px;">Line Total</label>
                <div class="item-line-total" style="padding:9px 8px; font-weight:700; font-size:0.9rem; color:var(--accent-primary);">৳0</div>
            </div>
            <div>
                <button type="button" onclick="removeOrderItemRow(this)" class="btn btn-sm" title="Remove row" style="background:rgba(239,68,68,0.15); color:#f87171; border:1px solid rgba(239,68,68,0.35); padding:8px 10px;">✕</button>
            </div>
        </div>
    `;

    container.appendChild(row);
    if (preset.custom) {
        row.querySelector('.item-name-input')?.focus();
    }
    recalcTotals();
}

function onProductSelectChange(selectEl) {
    const row = selectEl.closest('.order-item-row');
    if (!row) return;
    const pid = selectEl.value;
    if (!pid) return;
    const prod = CATALOG_PRODUCTS.find(p => String(p.id) === String(pid));
    if (!prod) return;

    const nameInput = row.querySelector('.item-name-input');
    const priceInput = row.querySelector('.item-price-input');
    if (nameInput) nameInput.value = prod.name;
    if (priceInput) priceInput.value = prod.price;

    if (prod.delivery_charge !== null && document.querySelectorAll('.order-item-row').length === 1) {
        setShipping(prod.delivery_charge);
    }
    recalcTotals();
}

function addComboPackPreset(name, price, shippingFee) {
    const rows = document.querySelectorAll('.order-item-row');
    if (rows.length === 1) {
        const onlyRow = rows[0];
        const isBlank = !onlyRow.querySelector('.item-name-input')?.value.trim() && !onlyRow.querySelector('.item-price-input')?.value;
        if (isBlank) {
            onlyRow.querySelector('.item-product-select').value = '';
            onlyRow.querySelector('.item-name-input').value = name;
            onlyRow.querySelector('.item-price-input').value = price;
            onlyRow.querySelector('.item-qty-input').value = 1;
            setShipping(shippingFee);
            recalcTotals();
            return;
        }
    }
    addOrderItemRow({ product_id: '', product_name: name, price: price, quantity: 1 });
    if (shippingFee === 0) setShipping(0);
}

function removeOrderItemRow(btn) {
    const rows = document.querySelectorAll('.order-item-row');
    if (rows.length <= 1) {
        alert('At least one item is required.');
        return;
    }
    btn.closest('.order-item-row')?.remove();
    recalcTotals();
}

function filterProductDropdowns(query) {
    document.querySelectorAll('.item-product-select').forEach(sel => {
        const current = sel.value;
        sel.innerHTML = buildProductOptionsHtml(current, query);
    });
}

function setShipping(val) {
    const input = document.getElementById('shippingInput');
    if (input) {
        input.value = val;
        recalcTotals();
    }
}

function recalcTotals() {
    let subtotal = 0;
    document.querySelectorAll('.order-item-row').forEach(row => {
        const price = parseFloat(row.querySelector('.item-price-input')?.value || '0') || 0;
        const qty = Math.max(1, parseInt(row.querySelector('.item-qty-input')?.value || '1', 10) || 1);
        const lineTotal = price * qty;
        subtotal += lineTotal;
        const lineEl = row.querySelector('.item-line-total');
        if (lineEl) lineEl.textContent = '৳' + lineTotal.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    });

    const shipping = Math.max(0, parseFloat(document.getElementById('shippingInput')?.value || '0') || 0);
    const total = subtotal + shipping;

    const subEl = document.getElementById('summarySubtotal');
    const totEl = document.getElementById('summaryTotal');
    if (subEl) subEl.textContent = '৳' + subtotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (totEl) totEl.textContent = '৳' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

document.addEventListener('DOMContentLoaded', function () {
    const list = Array.isArray(INITIAL_ITEMS) && INITIAL_ITEMS.length > 0
        ? INITIAL_ITEMS
        : [{ product_id: '', product_name: '', price: '', quantity: 1 }];
    list.forEach(item => addOrderItemRow(item));
    updateSubmitLabel();
});
</script>
@endsection
