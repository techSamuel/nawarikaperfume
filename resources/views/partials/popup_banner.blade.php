@php
    $isBn = app()->getLocale() === 'bn';
    $hasTable = (bool) ($hasPopupBannersTable ?? \Illuminate\Support\Facades\Schema::hasTable('popup_banners'));
    $resolvedPopups = [];

    if ($hasTable) {
        $candidates = ($activePopupBanners ?? collect())->filter(fn ($pb) => $pb->matchesRequest(request()))->values();
        foreach ($candidates as $pb) {
            $isOffersPageOnly = $pb->pages === 'offers_only';
            $hasCustomImg = $pb->hasCustomUploadedImage();
            $imgUrl = $pb->resolvedImageUrl();
            $hasImg = $imgUrl !== '';
            $activeCoupon = $pb->resolveActiveCoupon();
            $hasCoupon = $activeCoupon !== null;

            $rawBadge = trim((string) ($pb->badge ?? ''));
            $rawTitle = trim((string) ($pb->title ?? ''));
            $rawText = trim((string) ($pb->text ?? ''));
            $hasCustomText = $rawBadge !== '' || $rawTitle !== '' || $rawText !== '';

            $showBtn = (bool) $pb->show_button;
            $showSecBtn = $showBtn && (bool) $pb->show_secondary_button;

            $isImageOnly = $hasCustomImg && !$hasCustomText && !$hasCoupon && !$showBtn;
            $shouldAutoDesign = (!$hasCustomText && !$hasCustomImg) || (!$hasCustomText && $hasCoupon);

            $couponDisc = '';
            $couponMin = '';
            if ($hasCoupon) {
                $valFmt = number_format((float) $activeCoupon->value, 0);
                $couponDisc = $activeCoupon->type === 'percent'
                    ? ($isBn ? "{$valFmt}% ছাড়" : "{$valFmt}% OFF")
                    : ($isBn ? "৳{$valFmt} ছাড়" : "৳{$valFmt} OFF");
                if ($activeCoupon->min_order_amount && (float) $activeCoupon->min_order_amount > 0) {
                    $minFmt = number_format((float) $activeCoupon->min_order_amount, 0);
                    $couponMin = $isBn ? "ন্যূনতম অর্ডার ৳{$minFmt}" : "Min order ৳{$minFmt}";
                }
            }

            $dispBadge = $rawBadge;
            $dispTitle = $rawTitle;
            $dispText = $rawText;
            if ($shouldAutoDesign) {
                if ($isOffersPageOnly) {
                    $dispBadge = $dispBadge !== '' ? $dispBadge : ($isBn ? '🎁 অফার পেজ স্পেশাল ভিআইপি' : '🎁 EXCLUSIVE OFFERS PAGE VIP');
                    if ($hasCoupon) {
                        $dispTitle = $dispTitle !== '' ? $dispTitle : ($isBn
                            ? "{$couponDisc} + নিজের পছন্দমতো অফার স্লট!"
                            : "Unlock {$couponDisc} + Custom Offer Slots!");
                        $dispText = $dispText !== '' ? $dispText : ($isBn
                            ? "কাস্টম স্লটে পছন্দের পারফিউম বাছাই করুন এবং কোড {$activeCoupon->code} কপি করে অতিরিক্ত ছাড় নিন — অগ্রিম ৳০, সম্পূর্ণ ক্যাশ অন ডেলিভারি!"
                            : "Pick your favourite perfumes in Custom Blank Offer Slots & apply code {$activeCoupon->code} below for extra savings — Pay ৳0 Now!");
                    } else {
                        $dispTitle = $dispTitle !== '' ? $dispTitle : ($isBn
                            ? 'নিজের পছন্দমতো অফার সাজান ও প্রোমো কোড নিন!'
                            : 'Build Your Custom Deal & Unlock Promo Codes!');
                        $dispText = $dispText !== '' ? $dispText : ($isBn
                            ? 'নিজের পছন্দের পারফিউম দিয়ে কাস্টম অফার স্লট পূরণ করুন এবং নিচের সব প্রোমো কোড ১ ক্লিকে অ্যাপ্লাই করুন — ক্যাশ অন ডেলিভারি!'
                            : 'Pick your own perfumes in Custom Blank Offer Slots & tap any Promo Code below to auto-apply extra savings — Cash on Delivery!');
                    }
                } elseif ($hasCoupon) {
                    $dispBadge = $dispBadge !== '' ? $dispBadge : ($isBn ? '🔥 স্পেশাল অফার ও প্রোমো কোড' : '🔥 SPECIAL OFFERS & PROMO CODE');
                    $dispTitle = $dispTitle !== '' ? $dispTitle : ($isBn
                        ? "আজকের অর্ডারে পাচ্ছেন {$couponDisc}!"
                        : "Unlock {$couponDisc} on Your Order!");
                    $dispText = $dispText !== '' ? $dispText : ($isBn
                        ? "চেকআউটে কোড {$activeCoupon->code} ব্যবহার করুন" . ($couponMin ? " ({$couponMin})" : '') . " অথবা অফার পেজে সব স্পেশাল ডিল দেখুন!"
                        : "Use code {$activeCoupon->code} at checkout" . ($couponMin ? " ({$couponMin})" : '') . " or explore all live deals on our Offers page.");
                } else {
                    $dispBadge = $dispBadge !== '' ? $dispBadge : ($isBn ? '🔥 স্পেশাল অফার ও প্রোমো কোড' : '🔥 SPECIAL OFFERS & PROMOS');
                    $dispTitle = $dispTitle !== '' ? $dispTitle : ($isBn
                        ? 'স্পেশাল পারফিউম অফার — অগ্রিম ৳০!'
                        : 'Exclusive Perfume Offers & Promo Deals!');
                    $dispText = $dispText !== '' ? $dispText : ($isBn
                        ? 'সেরা পারফিউম বান্ডেল, নিজের পছন্দমতো অফার স্লট ও চালু থাকা সব প্রোমো কোড এক পেজেই — সারা বাংলাদেশে ক্যাশ অন ডেলিভারি!'
                        : 'Grab curated perfume bundles, build-your-own offer slots, and active discount promo codes — Pay ৳0 Now with Cash on Delivery!');
                }
            }

            $rawBtnText = trim((string) ($pb->button_text ?? ''));
            $rawBtnUrl = trim((string) ($pb->button_url ?? ''));
            $dispBtnText = $rawBtnText !== ''
                ? $rawBtnText
                : ($isOffersPageOnly
                    ? ($isBn ? '🎁 লাইভ অফারগুলো দেখুন ↓' : '🎁 Jump to Live Offers ↓')
                    : ($hasCoupon
                        ? ($isBn ? '🔥 কোড নিয়ে অফার দেখুন →' : '🔥 Claim Code & View Offers →')
                        : ($isBn ? '🔥 সব স্পেশাল অফার দেখুন →' : '🔥 Explore Special Offers →')));
            $btnUrl = $rawBtnUrl !== '' ? $rawBtnUrl : ($isOffersPageOnly ? '#special-offers' : route('offers.index'));

            $rawSecText = trim((string) ($pb->secondary_button_text ?? ''));
            $rawSecUrl = trim((string) ($pb->secondary_button_url ?? ''));
            $dispSecText = $rawSecText !== ''
                ? $rawSecText
                : ($isOffersPageOnly
                    ? ($isBn ? '🎟️ প্রোমো কোড দেখুন ↓' : '🎟️ Jump to Promo Codes ↓')
                    : ($isBn ? '🎟️ প্রোমো কোড দেখুন' : '🎟️ View Promo Codes'));
            $secUrl = $rawSecUrl !== '' ? $rawSecUrl : ($isOffersPageOnly ? '#promo-codes' : (route('offers.index') . '#promo-codes'));

            $resolvedPopups[] = [
                'id' => $pb->id,
                'img_url' => $imgUrl,
                'has_img' => $hasImg,
                'is_image_only' => $isImageOnly,
                'raw_btn_url' => $rawBtnUrl,
                'badge' => $dispBadge,
                'title' => $dispTitle,
                'text' => $dispText,
                'has_coupon' => $hasCoupon,
                'coupon_code' => $hasCoupon ? $activeCoupon->code : '',
                'coupon_disc' => $couponDisc,
                'coupon_min' => $couponMin,
                'show_btn' => $showBtn,
                'btn_text' => $dispBtnText,
                'btn_url' => $btnUrl,
                'show_sec_btn' => $showSecBtn,
                'sec_btn_text' => $dispSecText,
                'sec_btn_url' => $secUrl,
                'delay_ms' => max(0, min(30, (int) $pb->delay_seconds)) * 1000,
                'frequency' => (string) ($pb->frequency ?: 'once_session'),
                'version' => (string) ($pb->version ?: '1'),
                'close_only_cross' => (bool) $pb->close_only_cross,
            ];
        }
    } else {
        // Legacy fallback when popup_banners table hasn't been migrated yet
        $popupEnabled = ($settings['popup_banner_enabled'] ?? '0') === '1';
        $excluded = request()->routeIs('offers.*', 'cart.*', 'checkout.*', 'order.confirmation', 'login', 'register', 'password.*', 'admin.*');
        if ($popupEnabled && !$excluded) {
            $imgPath = trim((string) ($settings['popup_banner_image'] ?? ''));
            $aiRel = \App\Models\PopupBanner::AI_IMAGE_STOREFRONT_OFFERS;
            $imgUrl = $imgPath !== '' ? asset('uploads/' . $imgPath) : (file_exists(public_path($aiRel)) ? asset($aiRel) : '');
            $resolvedPopups[] = [
                'id' => 0,
                'img_url' => $imgUrl,
                'has_img' => $imgUrl !== '',
                'is_image_only' => false,
                'raw_btn_url' => '/offers',
                'badge' => $isBn ? '🔥 স্পেশাল অফার ও প্রোমো কোড' : '🔥 SPECIAL OFFERS & PROMOS',
                'title' => $isBn ? 'স্পেশাল পারফিউম অফার — অগ্রিম ৳০!' : 'Exclusive Perfume Offers & Promo Deals!',
                'text' => $isBn
                    ? 'সেরা পারফিউম বান্ডেল, নিজের পছন্দমতো অফার স্লট ও চালু থাকা সব প্রোমো কোড এক পেজেই — সারা বাংলাদেশে ক্যাশ অন ডেলিভারি!'
                    : 'Grab curated perfume bundles, build-your-own offer slots, and active discount promo codes — Pay ৳0 Now with Cash on Delivery!',
                'has_coupon' => false,
                'coupon_code' => '',
                'coupon_disc' => '',
                'coupon_min' => '',
                'show_btn' => true,
                'btn_text' => $isBn ? '🔥 সব স্পেশাল অফার দেখুন →' : '🔥 Explore Special Offers →',
                'btn_url' => route('offers.index'),
                'show_sec_btn' => true,
                'sec_btn_text' => $isBn ? '🎟️ প্রোমো কোড দেখুন' : '🎟️ View Promo Codes',
                'sec_btn_url' => route('offers.index') . '#promo-codes',
                'delay_ms' => max(0, min(30, (int) ($settings['popup_banner_delay_seconds'] ?? 3))) * 1000,
                'frequency' => (string) ($settings['popup_banner_frequency'] ?? 'once_session'),
                'version' => (string) ($settings['popup_banner_version'] ?? '1'),
                'close_only_cross' => ($settings['popup_banner_close_only_cross'] ?? '1') === '1',
            ];
        }
    }
@endphp

@if(count($resolvedPopups) > 0)
    <style>
        .nawarika-popup-overlay {
            position: fixed;
            inset: 0;
            z-index: 10050;
            background: rgba(5, 7, 14, 0.72);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            opacity: 0;
            transition: opacity 0.28s ease;
        }
        .nawarika-popup-overlay.is-open {
            display: flex;
            opacity: 1;
        }
        .nawarika-popup-modal {
            position: relative;
            width: 100%;
            max-width: 440px;
            max-height: 90vh;
            overflow-y: auto;
            border-radius: 20px;
            background: var(--bg-card);
            border: 1px solid rgba(168, 85, 247, 0.32);
            box-shadow: 0 28px 70px rgba(0, 0, 0, 0.55);
            transform: translateY(16px) scale(0.97);
            transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .nawarika-popup-overlay.is-open .nawarika-popup-modal {
            transform: translateY(0) scale(1);
        }
        [data-theme="light"] .nawarika-popup-modal {
            background: #ffffff;
            border-color: rgba(15, 23, 42, 0.12);
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22);
        }
        .nawarika-popup-close {
            position: absolute;
            top: 12px;
            right: 12px;
            z-index: 10;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, 0.22);
            background: rgba(10, 10, 18, 0.72);
            color: #ffffff;
            font-size: 1.25rem;
            line-height: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 0.15s ease, background 0.15s ease;
        }
        .nawarika-popup-close:hover {
            transform: scale(1.08);
            background: rgba(239, 68, 68, 0.85);
        }
        .nawarika-popup-img {
            width: 100%;
            display: block;
            object-fit: cover;
        }
        .nawarika-popup-auto-top {
            padding: 24px 24px 12px;
            background: linear-gradient(135deg, rgba(124, 58, 237, 0.22), rgba(16, 185, 129, 0.15));
            text-align: center;
        }
        [data-theme="light"] .nawarika-popup-auto-top {
            background: linear-gradient(135deg, rgba(124, 58, 237, 0.1), rgba(16, 185, 129, 0.09));
        }
        .nawarika-popup-body {
            padding: 20px 24px 24px;
            text-align: center;
        }
        .nawarika-popup-badge {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            padding: 4px 12px;
            border-radius: 999px;
            background: rgba(249, 115, 22, 0.16);
            color: #fb923c;
            border: 1px solid rgba(249, 115, 22, 0.35);
            margin-bottom: 10px;
        }
        [data-theme="light"] .nawarika-popup-badge {
            color: #c2410c;
            background: rgba(249, 115, 22, 0.1);
        }
        .nawarika-popup-title {
            margin: 0 0 8px;
            font-size: 1.32rem;
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.3;
        }
        .nawarika-popup-text {
            margin: 0 0 15px;
            font-size: 0.88rem;
            color: var(--text-secondary);
            line-height: 1.55;
        }
        .nawarika-popup-coupon {
            margin: 0 0 15px;
            padding: 12px 16px;
            border-radius: 12px;
            background: rgba(16, 185, 129, 0.1);
            border: 1.5px dashed rgba(16, 185, 129, 0.55);
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .nawarika-popup-coupon:hover {
            background: rgba(16, 185, 129, 0.16);
        }
        .nawarika-popup-coupon-code {
            font-family: monospace;
            font-size: 1.22rem;
            font-weight: 900;
            letter-spacing: 2px;
            color: var(--text-primary);
        }
        .nawarika-popup-copy-pill {
            padding: 5px 11px;
            border-radius: 7px;
            background: #10b981;
            color: #041f14;
            font-size: 0.76rem;
            font-weight: 800;
            border: none;
            cursor: pointer;
        }
        @media (max-width: 480px) {
            .nawarika-popup-modal { border-radius: 16px; }
            .nawarika-popup-body { padding: 16px 18px 20px; }
            .nawarika-popup-title { font-size: 1.15rem; }
        }
    </style>

    @foreach($resolvedPopups as $p)
        <div id="nawarikaPopupBanner_{{ $p['id'] }}"
             class="nawarika-popup-overlay"
             role="dialog"
             aria-modal="true"
             aria-label="{{ $p['title'] !== '' ? $p['title'] : ($settings['site_name'] ?? 'Promotional Offer') }}"
             data-popup-id="{{ $p['id'] }}"
             data-delay="{{ $p['delay_ms'] }}"
             data-frequency="{{ $p['frequency'] }}"
             data-version="{{ $p['version'] }}"
             data-close-only-cross="{{ $p['close_only_cross'] ? '1' : '0' }}"
             data-coupon-code="{{ $p['coupon_code'] }}">
            <div class="nawarika-popup-modal" onclick="event.stopPropagation()">
                <button type="button" class="nawarika-popup-close" onclick="nawarikaDismissPopup({{ $p['id'] }})" aria-label="Close popup">&times;</button>

                @if($p['has_img'])
                    @if($p['is_image_only'] && $p['raw_btn_url'] !== '')
                        <a href="{{ $p['btn_url'] }}" onclick="nawarikaPopupCtaClick({{ $p['id'] }}, this, event)" style="display:block;">
                            <img src="{{ $p['img_url'] }}" alt="{{ $p['title'] ?: 'Special Offer' }}" class="nawarika-popup-img" style="max-height: 80vh; object-fit: contain; background: #09090f;" loading="lazy" decoding="async">
                        </a>
                    @elseif(!$p['is_image_only'] && $p['show_btn'])
                        <a href="{{ $p['btn_url'] }}" onclick="nawarikaPopupCtaClick({{ $p['id'] }}, this, event)" style="display:block;">
                            <img src="{{ $p['img_url'] }}" alt="{{ $p['title'] ?: 'Special Offer' }}" class="nawarika-popup-img" style="max-height: 225px; width:100%; object-fit:cover; background: #09090f;" loading="lazy" decoding="async">
                        </a>
                    @else
                        <img src="{{ $p['img_url'] }}" alt="{{ $p['title'] ?: 'Special Offer' }}" class="nawarika-popup-img" style="max-height: {{ $p['is_image_only'] ? '80vh' : '225px' }}; {{ $p['is_image_only'] ? 'object-fit: contain; background: #09090f;' : '' }}" loading="lazy" decoding="async">
                    @endif
                @elseif(!$p['is_image_only'])
                    <div class="nawarika-popup-auto-top">
                        <span style="font-size: 2.15rem; line-height: 1;">{{ $p['has_coupon'] ? '🎟️' : '🔥' }}</span>
                    </div>
                @endif

                @if(!$p['is_image_only'])
                    <div class="nawarika-popup-body">
                        @if($p['badge'] !== '')
                            <div class="nawarika-popup-badge">{{ $p['badge'] }}</div>
                        @endif

                        @if($p['title'] !== '')
                            <h3 class="nawarika-popup-title">{{ $p['title'] }}</h3>
                        @endif

                        @if($p['text'] !== '')
                            <p class="nawarika-popup-text">{!! nl2br(e($p['text'])) !!}</p>
                        @endif

                        @if($p['has_coupon'])
                            <div class="nawarika-popup-coupon" onclick="nawarikaCopyPopupCoupon('{{ $p['coupon_code'] }}', {{ $p['id'] }})" title="Click to copy promo code">
                                <div style="font-size: 0.76rem; font-weight: 800; color: #10b981; margin-bottom: 6px;">
                                    {{ $p['coupon_disc'] }}{{ $p['coupon_min'] ? ' • ' . $p['coupon_min'] : '' }}
                                </div>
                                <div style="display:flex; align-items:center; justify-content:center; gap:10px; flex-wrap:wrap;">
                                    <span class="nawarika-popup-coupon-code">{{ $p['coupon_code'] }}</span>
                                    <button type="button" class="nawarika-popup-copy-pill" id="nawarikaPopupCopyBtn_{{ $p['id'] }}">
                                        {{ $isBn ? '📋 কপি করুন' : '📋 Copy Code' }}
                                    </button>
                                </div>
                            </div>
                        @endif

                        @if($p['show_btn'])
                            <div style="display:flex; flex-direction:column; gap:8px;">
                                <a href="{{ $p['btn_url'] }}"
                                   class="btn btn-primary btn-block btn-lg"
                                   onclick="nawarikaPopupCtaClick({{ $p['id'] }}, this, event)"
                                   style="font-weight: 800; width: 100%; display: inline-flex; justify-content: center; align-items: center; background: linear-gradient(135deg, #f97316, #ef4444); border: none;">
                                    {{ $p['btn_text'] }}
                                </a>
                                @if($p['show_sec_btn'])
                                    <a href="{{ $p['sec_btn_url'] }}"
                                       class="btn btn-outline btn-block btn-sm"
                                       onclick="nawarikaPopupCtaClick({{ $p['id'] }}, this, event)"
                                       style="font-weight: 700; width: 100%; padding: 9px 14px; display: inline-flex; justify-content: center; align-items: center;">
                                        {{ $p['sec_btn_text'] }}
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endforeach

    <script>
        (function() {
            const overlays = Array.from(document.querySelectorAll('.nawarika-popup-overlay'));
            if (overlays.length === 0) return;

            let queue = [];
            let currentOverlay = null;
            let pendingTimer = null;

            function getStorageKey(el) {
                return `nawarika_popup_${el.dataset.popupId || '0'}_v${el.dataset.version || '1'}`;
            }

            function hasSeen(el) {
                const freq = el.dataset.frequency || 'once_session';
                if (freq === 'always') return false;
                const key = getStorageKey(el);
                try {
                    if (freq === 'once_day') {
                        const ts = parseInt(localStorage.getItem(key) || '0', 10);
                        return ts > 0 && (Date.now() - ts) < 86400000;
                    }
                    return sessionStorage.getItem(key) === '1';
                } catch (e) {
                    return false;
                }
            }

            function markSeen(el) {
                if (!el) return;
                const freq = el.dataset.frequency || 'once_session';
                const key = getStorageKey(el);
                try {
                    if (freq === 'once_day') {
                        localStorage.setItem(key, String(Date.now()));
                    } else if (freq === 'once_session') {
                        sessionStorage.setItem(key, '1');
                    }
                } catch (e) {}
            }

            function scheduleNext(isFirst) {
                if (pendingTimer) { clearTimeout(pendingTimer); pendingTimer = null; }
                while (queue.length > 0 && hasSeen(queue[0])) {
                    queue.shift();
                }
                if (queue.length === 0) return;
                const nextEl = queue[0];
                const rawDelay = Math.max(0, parseInt(nextEl.dataset.delay || '3000', 10) || 0);
                const delay = isFirst ? rawDelay : Math.max(1200, Math.min(rawDelay, 3000));

                pendingTimer = setTimeout(function() {
                    const sidebarOpen = document.getElementById('quick-checkout-sidebar')?.classList.contains('active');
                    const offerPickerOpen = document.getElementById('offerSlotPickerModal')?.classList.contains('is-open');
                    if (sidebarOpen || offerPickerOpen) return;
                    currentOverlay = queue.shift();
                    if (!currentOverlay) return;
                    currentOverlay.classList.add('is-open');
                    markSeen(currentOverlay);
                }, delay);
            }

            window.nawarikaDismissPopup = function(popupId) {
                const el = document.getElementById('nawarikaPopupBanner_' + popupId) || currentOverlay;
                if (el) {
                    el.classList.remove('is-open');
                    markSeen(el);
                }
                if (currentOverlay === el) {
                    currentOverlay = null;
                    scheduleNext(false);
                }
            };

            window.nawarikaCopyPopupCoupon = function(code, popupId) {
                if (!code) return;
                try {
                    sessionStorage.setItem('nawarika_saved_promo', code);
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(code).catch(() => {});
                    }
                } catch (e) {}
                const btn = document.getElementById('nawarikaPopupCopyBtn_' + popupId);
                if (btn) {
                    btn.textContent = @json($isBn ? '✓ কপি হয়েছে!' : '✓ Copied!');
                }
                if (typeof showToast === 'function') {
                    showToast(@json($isBn ? 'প্রোমো কোড কপি হয়েছে! চেকআউটে ব্যবহার করুন।' : 'Promo code copied! Ready to use at checkout.'), 'success');
                }
            };

            window.nawarikaPopupCtaClick = function(popupId, anchorEl, evt) {
                const el = document.getElementById('nawarikaPopupBanner_' + popupId) || currentOverlay;
                if (el) {
                    const c = el.dataset.couponCode || '';
                    if (c) {
                        try { sessionStorage.setItem('nawarika_saved_promo', c); } catch (e) {}
                    }
                    markSeen(el);
                    const href = anchorEl ? (anchorEl.getAttribute('href') || '') : '';
                    if (href.startsWith('#')) {
                        if (evt) evt.preventDefault();
                        el.classList.remove('is-open');
                        if (currentOverlay === el) currentOverlay = null;
                        const target = document.querySelector(href);
                        if (target) {
                            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    }
                }
            };

            overlays.forEach(el => {
                if (el.dataset.closeOnlyCross !== '1') {
                    el.addEventListener('click', function(e) {
                        if (e.target === el) window.nawarikaDismissPopup(el.dataset.popupId);
                    });
                }
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && currentOverlay && currentOverlay.dataset.closeOnlyCross !== '1') {
                    window.nawarikaDismissPopup(currentOverlay.dataset.popupId);
                }
            });

            queue = overlays.filter(el => !hasSeen(el));
            scheduleNext(true);
        })();
    </script>
@endif
