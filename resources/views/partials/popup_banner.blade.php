@php
    $popupEnabled = ($settings['popup_banner_enabled'] ?? '0') === '1';
    $isExcludedRoute = request()->routeIs(
        'offers.*',
        'cart.*',
        'checkout.*',
        'order.confirmation',
        'login',
        'register',
        'password.*',
        'admin.*'
    );

    $popupPages = (string) ($settings['popup_banner_pages'] ?? 'all');
    $matchesPageScope = match ($popupPages) {
        'home_only' => request()->routeIs('home'),
        'home_and_shop' => request()->routeIs('home', 'shop', 'product.show', 'custom-combo.*'),
        default => true,
    };

    $shouldRenderPopup = $popupEnabled && !$isExcludedRoute && $matchesPageScope;
@endphp

@if($shouldRenderPopup)
    @php
        $isBn = app()->getLocale() === 'bn';
        $popupImagePath = trim((string) ($settings['popup_banner_image'] ?? ''));
        $useAiImage = ($settings['popup_banner_use_ai_image'] ?? '1') === '1';
        $aiImageRel = 'images/offers-popup-ai.webp';
        $aiImageExists = file_exists(public_path($aiImageRel));

        $hasCustomImg = $popupImagePath !== '';
        $usesAiImg = !$hasCustomImg && $useAiImage && $aiImageExists;
        $popupImageUrl = $hasCustomImg
            ? asset('uploads/' . $popupImagePath)
            : ($usesAiImg ? asset($aiImageRel) : '');

        $activeCoupon = null;
        if (isset($popupBannerCoupon) && $popupBannerCoupon instanceof \App\Models\Coupon) {
            $notExpired = !$popupBannerCoupon->expires_at || !$popupBannerCoupon->expires_at->isPast();
            $hasQuota = !$popupBannerCoupon->usage_limit || $popupBannerCoupon->used_count < $popupBannerCoupon->usage_limit;
            if ($popupBannerCoupon->is_active && $notExpired && $hasQuota) {
                $activeCoupon = $popupBannerCoupon;
            }
        }

        $rawBadge = trim((string) ($settings['popup_banner_badge'] ?? ''));
        $rawTitle = trim((string) ($settings['popup_banner_title'] ?? ''));
        $rawText = trim((string) ($settings['popup_banner_text'] ?? ''));
        $showBtn = ($settings['popup_banner_show_button'] ?? '1') === '1';
        $rawBtnText = trim((string) ($settings['popup_banner_button_text'] ?? ''));
        $rawBtnUrl = trim((string) ($settings['popup_banner_button_url'] ?? ''));

        $showSecondaryBtn = $showBtn && ($settings['popup_banner_show_secondary_button'] ?? '1') === '1';
        $rawSecondaryBtnText = trim((string) ($settings['popup_banner_secondary_button_text'] ?? ''));
        $rawSecondaryBtnUrl = trim((string) ($settings['popup_banner_secondary_button_url'] ?? ''));

        $hasImg = $popupImageUrl !== '';
        $hasCustomText = $rawBadge !== '' || $rawTitle !== '' || $rawText !== '';
        $hasCoupon = $activeCoupon !== null;

        $isImageOnly = $hasCustomImg && !$hasCustomText && !$hasCoupon && !$showBtn;
        $shouldAutoDesignText = (!$hasCustomText && !$hasCustomImg) || (!$hasCustomText && $hasCoupon);

        $couponDiscountLabel = '';
        $couponMinLabel = '';
        if ($hasCoupon) {
            $valFmt = number_format((float) $activeCoupon->value, 0);
            $couponDiscountLabel = $activeCoupon->type === 'percent'
                ? ($isBn ? "{$valFmt}% ছাড়" : "{$valFmt}% OFF")
                : ($isBn ? "৳{$valFmt} ছাড়" : "৳{$valFmt} OFF");
            if ($activeCoupon->min_order_amount && (float) $activeCoupon->min_order_amount > 0) {
                $minFmt = number_format((float) $activeCoupon->min_order_amount, 0);
                $couponMinLabel = $isBn ? "ন্যূনতম অর্ডার ৳{$minFmt}" : "Min order ৳{$minFmt}";
            }
        }

        $dispBadge = $rawBadge;
        $dispTitle = $rawTitle;
        $dispText = $rawText;

        if ($shouldAutoDesignText) {
            if ($hasCoupon) {
                $dispBadge = $dispBadge !== '' ? $dispBadge : ($isBn ? '🔥 স্পেশাল অফার ও প্রোমো কোড' : '🔥 SPECIAL OFFERS & PROMO CODE');
                $dispTitle = $dispTitle !== '' ? $dispTitle : ($isBn
                    ? "আজকের অর্ডারে পাচ্ছেন {$couponDiscountLabel}!"
                    : "Unlock {$couponDiscountLabel} on Your Order!");
                $dispText = $dispText !== '' ? $dispText : ($isBn
                    ? "চেকআউটে কোড {$activeCoupon->code} ব্যবহার করুন" . ($couponMinLabel ? " ({$couponMinLabel})" : '') . " অথবা অফার পেজে সব স্পেশাল ডিল দেখুন!"
                    : "Use code {$activeCoupon->code} at checkout" . ($couponMinLabel ? " ({$couponMinLabel})" : '') . " or explore all live deals on our Offers page.");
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

        $dispBtnText = $rawBtnText !== ''
            ? $rawBtnText
            : ($hasCoupon
                ? ($isBn ? '🔥 কোড নিয়ে অফার দেখুন →' : '🔥 Claim Code & View Offers →')
                : ($isBn ? '🔥 সব স্পেশাল অফার দেখুন →' : '🔥 Explore Special Offers →'));

        $resolvedBtnUrl = $rawBtnUrl !== '' ? $rawBtnUrl : route('offers.index');

        $dispSecondaryBtnText = $rawSecondaryBtnText !== ''
            ? $rawSecondaryBtnText
            : ($isBn ? '🎟️ প্রোমো কোড দেখুন' : '🎟️ View Promo Codes');
        $resolvedSecondaryBtnUrl = $rawSecondaryBtnUrl !== ''
            ? $rawSecondaryBtnUrl
            : (route('offers.index') . '#promo-codes');

        $delayMs = max(0, min(30, (int) ($settings['popup_banner_delay_seconds'] ?? 3))) * 1000;
        $frequency = (string) ($settings['popup_banner_frequency'] ?? 'once_session');
        $version = (string) ($settings['popup_banner_version'] ?? '1');
        $closeOnlyCross = ($settings['popup_banner_close_only_cross'] ?? '1') === '1';
    @endphp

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
            padding: 22px 24px 24px;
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
            background: rgba(168, 85, 247, 0.16);
            color: var(--accent-secondary, #c4b5fd);
            border: 1px solid rgba(168, 85, 247, 0.35);
            margin-bottom: 10px;
        }
        [data-theme="light"] .nawarika-popup-badge {
            color: var(--accent-primary, #7c3aed);
            background: rgba(124, 58, 237, 0.09);
        }
        .nawarika-popup-title {
            margin: 0 0 8px;
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.3;
        }
        .nawarika-popup-text {
            margin: 0 0 16px;
            font-size: 0.9rem;
            color: var(--text-secondary);
            line-height: 1.55;
        }
        .nawarika-popup-coupon {
            margin: 0 0 16px;
            padding: 13px 16px;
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
            font-size: 1.25rem;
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
            .nawarika-popup-modal {
                border-radius: 16px;
            }
            .nawarika-popup-body {
                padding: 18px 18px 20px;
            }
            .nawarika-popup-title {
                font-size: 1.18rem;
            }
        }
    </style>

    <div id="nawarikaPopupBanner"
         class="nawarika-popup-overlay"
         role="dialog"
         aria-modal="true"
         aria-label="{{ $dispTitle !== '' ? $dispTitle : ($settings['site_name'] ?? 'Promotional Offer') }}"
         data-delay="{{ $delayMs }}"
         data-frequency="{{ $frequency }}"
         data-version="{{ $version }}"
         data-close-only-cross="{{ $closeOnlyCross ? '1' : '0' }}"
         data-coupon-code="{{ $hasCoupon ? $activeCoupon->code : '' }}">
        <div class="nawarika-popup-modal" onclick="event.stopPropagation()">
            <button type="button" class="nawarika-popup-close" id="nawarikaPopupClose" aria-label="Close popup">&times;</button>

            @if($hasImg)
                @if($isImageOnly && $rawBtnUrl !== '')
                    <a href="{{ $resolvedBtnUrl }}" onclick="nawarikaDismissPopup()" style="display:block;">
                        <img src="{{ $popupImageUrl }}" alt="{{ $dispTitle !== '' ? $dispTitle : 'Special Offer' }}" class="nawarika-popup-img" style="max-height: 80vh; object-fit: contain; background: #09090f;" loading="lazy" decoding="async">
                    </a>
                @elseif(!$isImageOnly && $showBtn)
                    <a href="{{ $resolvedBtnUrl }}" onclick="nawarikaPopupCtaClick()" style="display:block; position:relative;">
                        <img src="{{ $popupImageUrl }}" alt="{{ $dispTitle !== '' ? $dispTitle : 'Special Offers' }}" class="nawarika-popup-img" style="max-height: 225px; width:100%; object-fit:cover; background: #09090f;" loading="lazy" decoding="async">
                    </a>
                @else
                    <img src="{{ $popupImageUrl }}" alt="{{ $dispTitle !== '' ? $dispTitle : 'Special Offer' }}" class="nawarika-popup-img" style="max-height: {{ $isImageOnly ? '80vh' : '225px' }}; {{ $isImageOnly ? 'object-fit: contain; background: #09090f;' : '' }}" loading="lazy" decoding="async">
                @endif
            @elseif(!$isImageOnly)
                <div class="nawarika-popup-auto-top">
                    <span style="font-size: 2.15rem; line-height: 1;">{{ $hasCoupon ? '🎟️' : '🔥' }}</span>
                </div>
            @endif

            @if(!$isImageOnly)
                <div class="nawarika-popup-body">
                    @if($dispBadge !== '')
                        <div class="nawarika-popup-badge">{{ $dispBadge }}</div>
                    @endif

                    @if($dispTitle !== '')
                        <h3 class="nawarika-popup-title">{{ $dispTitle }}</h3>
                    @endif

                    @if($dispText !== '')
                        <p class="nawarika-popup-text">{!! nl2br(e($dispText)) !!}</p>
                    @endif

                    @if($hasCoupon)
                        <div class="nawarika-popup-coupon" onclick="nawarikaCopyPopupCoupon('{{ $activeCoupon->code }}', this)" title="Click to copy promo code">
                            <div style="font-size: 0.76rem; font-weight: 800; color: #10b981; margin-bottom: 6px;">
                                {{ $couponDiscountLabel }}{{ $couponMinLabel ? ' • ' . $couponMinLabel : '' }}
                            </div>
                            <div style="display:flex; align-items:center; justify-content:center; gap:10px; flex-wrap:wrap;">
                                <span class="nawarika-popup-coupon-code">{{ $activeCoupon->code }}</span>
                                <button type="button" class="nawarika-popup-copy-pill" id="nawarikaPopupCopyBtn">
                                    {{ $isBn ? '📋 কপি করুন' : '📋 Copy Code' }}
                                </button>
                            </div>
                        </div>
                    @endif

                    @if($showBtn)
                        <div style="display:flex; flex-direction:column; gap:8px;">
                            <a href="{{ $resolvedBtnUrl }}"
                               class="btn btn-primary btn-block btn-lg"
                               onclick="nawarikaPopupCtaClick()"
                               style="font-weight: 800; width: 100%; display: inline-flex; justify-content: center; align-items: center; background: linear-gradient(135deg, #f97316, #ef4444); border: none;">
                                {{ $dispBtnText }}
                            </a>
                            @if($showSecondaryBtn)
                                <a href="{{ $resolvedSecondaryBtnUrl }}"
                                   class="btn btn-outline btn-block btn-sm"
                                   onclick="nawarikaPopupCtaClick()"
                                   style="font-weight: 700; width: 100%; padding: 9px 14px; display: inline-flex; justify-content: center; align-items: center;">
                                    {{ $dispSecondaryBtnText }}
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <script>
        (function() {
            const overlay = document.getElementById('nawarikaPopupBanner');
            if (!overlay) return;

            const delayMs = parseInt(overlay.dataset.delay || '3000', 10);
            const freq = overlay.dataset.frequency || 'once_session';
            const version = overlay.dataset.version || '1';
            const closeOnlyCross = overlay.dataset.closeOnlyCross === '1';
            const couponCode = overlay.dataset.couponCode || '';
            const storageKey = 'nawarika_popup_seen_v' + version;

            function hasSeenRecently() {
                if (freq === 'always') return false;
                try {
                    if (freq === 'once_day') {
                        const ts = parseInt(localStorage.getItem(storageKey) || '0', 10);
                        return ts > 0 && (Date.now() - ts) < 86400000;
                    }
                    return sessionStorage.getItem(storageKey) === '1';
                } catch (e) {
                    return false;
                }
            }

            function markSeen() {
                try {
                    if (freq === 'once_day') {
                        localStorage.setItem(storageKey, String(Date.now()));
                    } else if (freq === 'once_session') {
                        sessionStorage.setItem(storageKey, '1');
                    }
                } catch (e) {}
            }

            window.nawarikaDismissPopup = function() {
                overlay.classList.remove('is-open');
                markSeen();
            };

            window.nawarikaCopyPopupCoupon = function(code) {
                if (!code) return;
                try {
                    sessionStorage.setItem('nawarika_saved_promo', code);
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(code).catch(() => {});
                    }
                } catch (e) {}
                const btn = document.getElementById('nawarikaPopupCopyBtn');
                if (btn) {
                    btn.textContent = @json($isBn ? '✓ কপি হয়েছে!' : '✓ Copied!');
                }
                if (typeof showToast === 'function') {
                    showToast(@json($isBn ? 'প্রোমো কোড কপি হয়েছে! চেকআউটে ব্যবহার করুন।' : 'Promo code copied! Ready to use at checkout.'), 'success');
                }
            };

            window.nawarikaPopupCtaClick = function() {
                if (couponCode) {
                    try { sessionStorage.setItem('nawarika_saved_promo', couponCode); } catch (e) {}
                }
                markSeen();
            };

            document.getElementById('nawarikaPopupClose')?.addEventListener('click', window.nawarikaDismissPopup);
            if (!closeOnlyCross) {
                overlay.addEventListener('click', function(e) {
                    if (e.target === overlay) window.nawarikaDismissPopup();
                });
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && overlay.classList.contains('is-open')) {
                        window.nawarikaDismissPopup();
                    }
                });
            }

            if (!hasSeenRecently()) {
                setTimeout(function() {
                    // Don't pop over an open checkout sidebar or search overlay
                    const sidebarOpen = document.getElementById('quick-checkout-sidebar')?.classList.contains('active');
                    if (sidebarOpen) return;
                    overlay.classList.add('is-open');
                    markSeen();
                }, Math.max(0, delayMs));
            }
        })();
    </script>
@endif
