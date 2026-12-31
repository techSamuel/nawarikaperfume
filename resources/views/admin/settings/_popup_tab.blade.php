@php
    $popupEnabled = ($settings['popup_banner_enabled'] ?? '0') === '1';
    $popupImage = trim((string) ($settings['popup_banner_image'] ?? ''));
    $popupImageUrl = $popupImage !== '' ? asset('uploads/' . $popupImage) : '';
    $popupBadge = (string) ($settings['popup_banner_badge'] ?? '');
    $popupTitle = (string) ($settings['popup_banner_title'] ?? '');
    $popupText = (string) ($settings['popup_banner_text'] ?? '');
    $popupCouponId = (string) ($settings['popup_banner_coupon_id'] ?? '');
    $popupShowButton = ($settings['popup_banner_show_button'] ?? '1') === '1';
    $popupButtonText = (string) ($settings['popup_banner_button_text'] ?? '');
    $popupButtonUrl = (string) ($settings['popup_banner_button_url'] ?? '');
    $popupDelay = (string) ($settings['popup_banner_delay_seconds'] ?? '3');
    $popupFrequency = (string) ($settings['popup_banner_frequency'] ?? 'once_session');
    $popupPages = (string) ($settings['popup_banner_pages'] ?? 'all');
    $popupCloseOnlyCross = ($settings['popup_banner_close_only_cross'] ?? '1') === '1';
    $popupCoupons = $popupCoupons ?? collect();
@endphp

{{-- LEFT COLUMN: POPUP CONFIGURATION --}}
<div>
    <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">🪟 Popup Banner Settings</h3>

    <div class="form-group" style="margin-bottom: 18px; padding: 14px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 10px;">
        <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:700; color:var(--text-primary);">
            <input type="hidden" name="popup_banner_enabled" value="0">
            <input type="checkbox" name="popup_banner_enabled" id="popup_banner_enabled" value="1" {{ $popupEnabled ? 'checked' : '' }} style="width:19px; height:19px; accent-color:#10b981;">
            <span>Enable Storefront Popup Banner</span>
        </label>
        <small style="color: var(--text-muted); display:block; margin-top: 6px; line-height: 1.45;">
            All fields below are optional! Mix &amp; match Image, Custom Text, Promo Code, and Button — or leave text/image blank to auto-apply a luxury promotional design. (Never interrupts Cart or Checkout pages.)
        </small>
    </div>

    {{-- IMAGE UPLOAD (OPTIONAL) --}}
    <div class="form-group" style="margin-bottom: 18px;">
        <label for="popup_banner_image" style="display:block; margin-bottom: 6px; font-weight: 600;">
            🖼️ Banner Image <span style="font-weight:400; color:var(--text-muted);">(Optional — auto-converted to WebP)</span>
        </label>
        @if($popupImageUrl !== '')
            <div style="display:flex; align-items:center; gap:12px; margin-bottom: 10px; flex-wrap:wrap;">
                <img src="{{ $popupImageUrl }}" alt="Popup Banner" style="height: 82px; max-width: 160px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.82rem; color:#fca5a5; cursor:pointer;">
                    <input type="checkbox" name="remove_popup_banner_image" id="remove_popup_banner_image" value="1" style="accent-color:#ef4444;" onchange="updatePopupLivePreview()">
                    Remove current image
                </label>
            </div>
        @endif
        <input type="file" name="popup_banner_image" id="popup_banner_image" class="form-control" accept="image/*" onchange="onPopupImagePicked(this)" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
        <small style="color: var(--text-muted); display:block; margin-top: 4px;">
            Upload only an image (with text blank &amp; button off) for a clean full-bleed poster popup, or pair with text/promo code.
        </small>
    </div>

    {{-- EXISTING PROMO CODE SELECTOR (OPTIONAL) --}}
    <div class="form-group" style="margin-bottom: 18px; padding: 14px; background: rgba(124, 58, 237, 0.08); border: 1px solid rgba(124, 58, 237, 0.3); border-radius: 10px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom: 8px;">
            <label for="popup_banner_coupon_id" style="margin:0; font-weight: 700;">🎟️ Attach Existing Promo Code <span style="font-weight:400; color:var(--text-muted);">(Optional)</span></label>
            <a href="{{ route('admin.coupons.index') }}" style="font-size:0.78rem; color:#c4b5fd; text-decoration:underline; font-weight:600;">+ Manage / Create Promo Codes</a>
        </div>
        <select name="popup_banner_coupon_id" id="popup_banner_coupon_id" class="form-control" onchange="updatePopupLivePreview()" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
            <option value="">— No Promo Code —</option>
            @foreach($popupCoupons as $c)
                @php
                    $cDiscText = $c->type === 'percent'
                        ? (number_format((float) $c->value, 0) . '% OFF')
                        : ('৳' . number_format((float) $c->value, 0) . ' OFF');
                    $cMinText = $c->min_order_amount ? ('Min ৳' . number_format((float) $c->min_order_amount, 0)) : '';
                    $cExpired = $c->expires_at && $c->expires_at->isPast();
                    $cState = !$c->is_active ? ' [Paused]' : ($cExpired ? ' [Expired]' : '');
                @endphp
                <option value="{{ $c->id }}"
                        data-code="{{ $c->code }}"
                        data-discount="{{ $cDiscText }}"
                        data-min="{{ $cMinText }}"
                        {{ $popupCouponId === (string) $c->id ? 'selected' : '' }}>
                    {{ $c->code }} — {{ $cDiscText }}{{ $cMinText ? ' (' . $cMinText . ')' : '' }}{{ $cState }}
                </option>
            @endforeach
        </select>
        <small style="color: var(--text-muted); display:block; margin-top: 6px;">
            Displays an interactive 1-click Copy ticket inside the popup and auto-fills the code at checkout! If you leave Title &amp; Message blank, stylish discount text is auto-generated from this promo code.
        </small>
    </div>

    {{-- CUSTOM TEXT FIELDS (OPTIONAL — AUTO DESIGN IF BLANK) --}}
    <div class="form-group" style="margin-bottom: 14px;">
        <label for="popup_banner_badge" style="display:block; margin-bottom: 6px; font-weight: 600;">Top Badge Pill <span style="font-weight:400; color:var(--text-muted);">(Optional)</span></label>
        <input type="text" name="popup_banner_badge" id="popup_banner_badge" class="form-control" value="{{ $popupBadge }}" oninput="updatePopupLivePreview()" placeholder="Leave blank for auto badge (e.g. ✨ EXCLUSIVE OFFER)" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
    </div>

    <div class="form-group" style="margin-bottom: 14px;">
        <label for="popup_banner_title" style="display:block; margin-bottom: 6px; font-weight: 600;">Custom Headline / Title <span style="font-weight:400; color:var(--text-muted);">(Optional)</span></label>
        <input type="text" name="popup_banner_title" id="popup_banner_title" class="form-control" value="{{ $popupTitle }}" oninput="updatePopupLivePreview()" placeholder="Leave blank for auto headline (or pure image mode)" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
    </div>

    <div class="form-group" style="margin-bottom: 18px;">
        <label for="popup_banner_text" style="display:block; margin-bottom: 6px; font-weight: 600;">Custom Body Text <span style="font-weight:400; color:var(--text-muted);">(Optional)</span></label>
        <textarea name="popup_banner_text" id="popup_banner_text" rows="3" class="form-control" oninput="updatePopupLivePreview()" placeholder="Optional message (Bangla or English)..." style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">{{ $popupText }}</textarea>
    </div>

    {{-- CTA BUTTON OPTIONS --}}
    <div style="padding: 14px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color); margin-bottom: 18px;">
        <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:700; margin-bottom: 12px;">
            <input type="hidden" name="popup_banner_show_button" value="0">
            <input type="checkbox" name="popup_banner_show_button" id="popup_banner_show_button" value="1" {{ $popupShowButton ? 'checked' : '' }} onchange="updatePopupLivePreview()" style="width:18px; height:18px; accent-color:var(--accent-primary);">
            <span>Show Action Button (CTA)</span>
        </label>

        <div class="admin-grid-2-compact" style="margin-bottom: 10px;">
            <div class="form-group" style="margin:0;">
                <label for="popup_banner_button_text" style="display:block; margin-bottom: 5px; font-size:0.82rem;">Button Text</label>
                <input type="text" name="popup_banner_button_text" id="popup_banner_button_text" class="form-control" value="{{ $popupButtonText }}" oninput="updatePopupLivePreview()" placeholder="Auto: Shop Now →" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="popup_banner_button_url" style="display:block; margin-bottom: 5px; font-size:0.82rem;">Button / Image Link URL</label>
                <input type="text" name="popup_banner_button_url" id="popup_banner_button_url" class="form-control" value="{{ $popupButtonUrl }}" oninput="updatePopupLivePreview()" placeholder="/custom-combo" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
        </div>
        <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
            <span style="font-size:0.74rem; color:var(--text-muted);">Quick links:</span>
            <button type="button" class="btn btn-outline btn-sm" style="padding:3px 9px; font-size:0.72rem;" onclick="setPopupBtnUrl('/custom-combo')">🧪 Custom Combo</button>
            <button type="button" class="btn btn-outline btn-sm" style="padding:3px 9px; font-size:0.72rem;" onclick="setPopupBtnUrl('/shop')">🛍️ Shop All</button>
            <button type="button" class="btn btn-outline btn-sm" style="padding:3px 9px; font-size:0.72rem;" onclick="setPopupBtnUrl('/shop?gender=male')">♂ Men</button>
            <button type="button" class="btn btn-outline btn-sm" style="padding:3px 9px; font-size:0.72rem;" onclick="setPopupBtnUrl('/shop?gender=female')">♀ Women</button>
        </div>
    </div>

    {{-- TIMING & TARGETING --}}
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px;">
        <div class="form-group" style="margin:0;">
            <label for="popup_banner_delay_seconds" style="display:block; margin-bottom: 6px; font-size:0.84rem; font-weight:600;">Popup Delay</label>
            <select name="popup_banner_delay_seconds" id="popup_banner_delay_seconds" class="form-control" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                <option value="0" {{ $popupDelay === '0' ? 'selected' : '' }}>Instant (0s)</option>
                <option value="2" {{ $popupDelay === '2' ? 'selected' : '' }}>2 Seconds</option>
                <option value="3" {{ $popupDelay === '3' ? 'selected' : '' }}>3 Seconds (Recommended)</option>
                <option value="5" {{ $popupDelay === '5' ? 'selected' : '' }}>5 Seconds</option>
                <option value="8" {{ $popupDelay === '8' ? 'selected' : '' }}>8 Seconds</option>
                <option value="12" {{ $popupDelay === '12' ? 'selected' : '' }}>12 Seconds</option>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label for="popup_banner_frequency" style="display:block; margin-bottom: 6px; font-size:0.84rem; font-weight:600;">Show Frequency</label>
            <select name="popup_banner_frequency" id="popup_banner_frequency" class="form-control" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                <option value="once_session" {{ $popupFrequency === 'once_session' ? 'selected' : '' }}>Once per Session</option>
                <option value="once_day" {{ $popupFrequency === 'once_day' ? 'selected' : '' }}>Once per 24 Hours</option>
                <option value="always" {{ $popupFrequency === 'always' ? 'selected' : '' }}>Every Page Load (Test)</option>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label for="popup_banner_pages" style="display:block; margin-bottom: 6px; font-size:0.84rem; font-weight:600;">Show On Pages</label>
            <select name="popup_banner_pages" id="popup_banner_pages" class="form-control" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                <option value="all" {{ $popupPages === 'all' ? 'selected' : '' }}>All Storefront Pages</option>
                <option value="home_only" {{ $popupPages === 'home_only' ? 'selected' : '' }}>Homepage Only (/)</option>
                <option value="home_and_shop" {{ $popupPages === 'home_and_shop' ? 'selected' : '' }}>Home, Shop &amp; Products</option>
            </select>
        </div>
    </div>

    {{-- CLOSE BEHAVIOR TOGGLE --}}
    <div class="form-group" style="margin-top: 14px; margin-bottom: 0; padding: 12px 14px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color);">
        <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:700; color:var(--text-primary);">
            <input type="hidden" name="popup_banner_close_only_cross" value="0">
            <input type="checkbox" name="popup_banner_close_only_cross" id="popup_banner_close_only_cross" value="1" {{ $popupCloseOnlyCross ? 'checked' : '' }} style="width:18px; height:18px; accent-color:var(--accent-primary);">
            <span>Close Only on Cross (×) Button</span>
        </label>
        <small style="color: var(--text-muted); display:block; margin-top: 5px;">
            When ON, clicking outside the popup or pressing Escape will not dismiss it — visitors can only close it via the × button. Turn OFF to also allow outside-click / Escape dismissal.
        </small>
    </div>
</div>

{{-- RIGHT COLUMN: LIVE INTERACTIVE PREVIEW --}}
<div>
    <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">👁️ Live Storefront Preview</h3>

    <div style="background: radial-gradient(circle at top, rgba(124, 58, 237, 0.16), rgba(10, 10, 18, 0.92)); border: 1px solid var(--border-color); border-radius: 16px; padding: 24px 16px; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 420px;">
        <div id="popupPreviewCard" style="position: relative; width: 100%; max-width: 390px; border-radius: 18px; overflow: hidden; background: var(--bg-card); border: 1px solid rgba(168, 85, 247, 0.35); box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);">
            <span style="position: absolute; top: 10px; right: 10px; z-index: 5; width: 32px; height: 32px; border-radius: 50%; background: rgba(0, 0, 0, 0.65); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; border: 1px solid rgba(255,255,255,0.2);">&times;</span>

            {{-- Preview Image Area --}}
            <div id="prevPopupImgWrap" style="display: none; width: 100%; background: #09090f;">
                <img id="prevPopupImg" src="{{ $popupImageUrl }}" alt="Popup preview" style="width: 100%; max-height: 240px; object-fit: cover; display: block;">
            </div>

            {{-- Preview Decorative Top Accent (Shown when no image) --}}
            <div id="prevPopupAutoHeader" style="display: none; padding: 20px 20px 10px; background: linear-gradient(135deg, rgba(124, 58, 237, 0.25), rgba(16, 185, 129, 0.16)); text-align: center;">
                <div style="font-size: 2rem; line-height: 1;">✨</div>
            </div>

            {{-- Preview Body --}}
            <div id="prevPopupBody" style="padding: 20px 22px 22px; text-align: center;">
                <div id="prevPopupBadge" style="display: inline-block; font-size: 0.7rem; font-weight: 800; letter-spacing: 0.8px; text-transform: uppercase; padding: 4px 12px; border-radius: 999px; background: rgba(168, 85, 247, 0.18); color: #c4b5fd; border: 1px solid rgba(168, 85, 247, 0.38); margin-bottom: 10px;"></div>
                <h4 id="prevPopupTitle" style="margin: 0 0 8px; font-size: 1.25rem; font-weight: 800; color: var(--text-primary); line-height: 1.3;"></h4>
                <p id="prevPopupText" style="margin: 0 0 14px; font-size: 0.86rem; color: var(--text-secondary); line-height: 1.5;"></p>

                {{-- Preview Promo Ticket --}}
                <div id="prevPopupCouponBox" style="display: none; margin: 0 0 16px; padding: 12px 14px; border-radius: 12px; background: rgba(16, 185, 129, 0.1); border: 1.5px dashed rgba(16, 185, 129, 0.55);">
                    <div id="prevPopupCouponMeta" style="font-size: 0.72rem; font-weight: 700; color: #34d399; margin-bottom: 6px;"></div>
                    <div style="display: flex; align-items: center; justify-content: center; gap: 10px; flex-wrap: wrap;">
                        <span id="prevPopupCouponCode" style="font-family: monospace; font-size: 1.18rem; font-weight: 900; letter-spacing: 2px; color: var(--text-primary);"></span>
                        <span style="padding: 4px 10px; border-radius: 6px; background: #10b981; color: #041f14; font-size: 0.72rem; font-weight: 800;">📋 Copy</span>
                    </div>
                </div>

                {{-- Preview CTA Button --}}
                <div id="prevPopupBtnWrap">
                    <span id="prevPopupBtn" style="display: inline-block; width: 100%; padding: 12px 18px; border-radius: 10px; background: var(--accent-gradient); color: #fff; font-weight: 800; font-size: 0.92rem;"></span>
                </div>
            </div>
        </div>

        <div id="prevPopupModeNote" style="margin-top: 14px; font-size: 0.78rem; color: #cbd5e1; text-align: center; max-width: 380px;"></div>
    </div>
</div>

<script>
    let popupPickedDataUrl = '';
    const existingPopupImageUrl = @json($popupImageUrl);

    function setPopupBtnUrl(url) {
        const el = document.getElementById('popup_banner_button_url');
        if (el) {
            el.value = url;
            updatePopupLivePreview();
        }
    }

    function onPopupImagePicked(input) {
        const file = input.files && input.files[0];
        if (!file) {
            popupPickedDataUrl = '';
            updatePopupLivePreview();
            return;
        }
        const removeChk = document.getElementById('remove_popup_banner_image');
        if (removeChk) removeChk.checked = false;
        const reader = new FileReader();
        reader.onload = function (e) {
            popupPickedDataUrl = e.target.result || '';
            updatePopupLivePreview();
        };
        reader.readAsDataURL(file);
    }

    function updatePopupLivePreview() {
        const removeChk = document.getElementById('remove_popup_banner_image');
        const activeImg = popupPickedDataUrl || ((removeChk && removeChk.checked) ? '' : existingPopupImageUrl);
        const hasImg = activeImg !== '';

        const rawBadge = (document.getElementById('popup_banner_badge')?.value || '').trim();
        const rawTitle = (document.getElementById('popup_banner_title')?.value || '').trim();
        const rawText = (document.getElementById('popup_banner_text')?.value || '').trim();
        const showBtn = !!document.getElementById('popup_banner_show_button')?.checked;
        const rawBtnText = (document.getElementById('popup_banner_button_text')?.value || '').trim();

        const couponSel = document.getElementById('popup_banner_coupon_id');
        const couponOpt = couponSel && couponSel.value ? couponSel.options[couponSel.selectedIndex] : null;
        const hasCoupon = !!(couponOpt && couponOpt.dataset.code);
        const cCode = hasCoupon ? couponOpt.dataset.code : '';
        const cDisc = hasCoupon ? (couponOpt.dataset.discount || '') : '';
        const cMin = hasCoupon ? (couponOpt.dataset.min || '') : '';

        const hasCustomText = rawBadge !== '' || rawTitle !== '' || rawText !== '';
        const isImageOnly = hasImg && !hasCustomText && !hasCoupon && !showBtn;
        const shouldAutoApplyDesignText = (!hasCustomText && !hasImg) || (!hasCustomText && hasCoupon);

        // Compute displayed text
        let dispBadge = rawBadge;
        let dispTitle = rawTitle;
        let dispText = rawText;

        if (shouldAutoApplyDesignText) {
            if (hasCoupon) {
                dispBadge = dispBadge || '🎟️ SPECIAL PROMO OFFER';
                dispTitle = dispTitle || `Unlock ${cDisc} on Your Order!`;
                dispText = dispText || `Copy code ${cCode} and apply at checkout${cMin ? ' (' + cMin + ')' : ''} — Cash on Delivery across Bangladesh.`;
            } else {
                dispBadge = dispBadge || '✨ EXCLUSIVE OFFER';
                dispTitle = dispTitle || 'Discover Luxury Scents — Pay ৳0 Now';
                dispText = dispText || 'Build your custom perfume combo with 7–8+ hours lasting fragrance & Free Home Delivery across Bangladesh.';
            }
        }

        const dispBtn = rawBtnText || (hasCoupon ? 'Use Code & Shop Now →' : 'Explore Combos →');

        // Image vs decorative header
        const imgWrap = document.getElementById('prevPopupImgWrap');
        const imgEl = document.getElementById('prevPopupImg');
        const autoHeader = document.getElementById('prevPopupAutoHeader');
        if (hasImg) {
            imgEl.src = activeImg;
            imgWrap.style.display = 'block';
            imgEl.style.maxHeight = isImageOnly ? '420px' : '220px';
            autoHeader.style.display = 'none';
        } else {
            imgWrap.style.display = 'none';
            autoHeader.style.display = 'block';
        }

        const bodyEl = document.getElementById('prevPopupBody');
        bodyEl.style.display = isImageOnly ? 'none' : 'block';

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

        const btnWrap = document.getElementById('prevPopupBtnWrap');
        const btnEl = document.getElementById('prevPopupBtn');
        btnWrap.style.display = showBtn ? 'block' : 'none';
        btnEl.textContent = dispBtn;

        const modeNote = document.getElementById('prevPopupModeNote');
        if (isImageOnly) {
            modeNote.innerHTML = 'Mode: <strong style="color:#34d399;">Image-Only Poster Popup</strong> (full-bleed banner, no extra text box).';
        } else if (shouldAutoApplyDesignText) {
            modeNote.innerHTML = 'Mode: <strong style="color:#c4b5fd;">Auto-Styled Promotional Copy</strong> (applied automatically because custom text was left empty).';
        } else {
            modeNote.innerHTML = 'Mode: <strong style="color:#60a5fa;">Custom Popup Layout</strong>' + (hasImg ? ' with Banner Image' : ' (Text/Offer Card)') + '.';
        }
    }

    document.addEventListener('DOMContentLoaded', updatePopupLivePreview);
</script>
