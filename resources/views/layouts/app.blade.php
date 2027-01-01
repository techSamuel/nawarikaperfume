@php
    $tc = $themeConfig ?? \App\Support\ThemeHelper::fromSettings($settings ?? []);
    $fc = $fontConfig ?? \App\Support\FontHelper::fromSettings($settings ?? []);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ $tc['resolved_site'] }}" data-theme-mode="{{ $tc['mode'] }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $defaultTitle = !empty($settings['site_name']) ? $settings['site_name'] : 'LUXE';
        $metaTitle = (!empty($settings['meta_title'])) ? $settings['meta_title'] : $defaultTitle;
        $metaDesc = (!empty($settings['meta_description'])) ? $settings['meta_description'] : 'Premium shopping experience with exclusive collections and curated products.';
        $metaKeywords = (!empty($settings['meta_keywords'])) ? $settings['meta_keywords'] : 'ecommerce, shop, online store';
        $socialImage = !empty($settings['social_preview_image']) ? asset('uploads/' . $settings['social_preview_image']) : (!empty($settings['site_logo_dark']) ? asset('uploads/' . $settings['site_logo_dark']) : '');
        $pageTitleRaw = trim($__env->yieldContent('title'));
        $fullTitle = $pageTitleRaw !== ''
            ? (str_contains($pageTitleRaw, $defaultTitle) ? $pageTitleRaw : ($pageTitleRaw . ' | ' . $metaTitle))
            : $metaTitle;
        $resolvedMetaDesc = trim($__env->yieldContent('meta_description')) ?: $metaDesc;
        $resolvedOgImage = trim($__env->yieldContent('meta_image')) ?: $socialImage;
        $resolvedCanonicalRaw = trim($__env->yieldContent('canonical')) ?: url()->current();
        $resolvedCanonical = preg_replace('#^(https?://)www\.#i', '$1', $resolvedCanonicalRaw);
        $resolvedRobots = trim($__env->yieldContent('meta_robots')) ?: 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
        $globalOrgLogo = !empty($settings['site_logo_dark']) ? asset('uploads/' . $settings['site_logo_dark']) : (!empty($settings['web_icon']) ? asset('uploads/' . $settings['web_icon']) : null);
        $globalSocialSameAs = \App\Support\SocialHelper::sameAsUrls($settings ?? []);
        $globalSchema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'Organization',
                    '@id' => url('/') . '#organization',
                    'name' => $defaultTitle,
                    'url' => url('/'),
                    'logo' => $globalOrgLogo,
                    'sameAs' => !empty($globalSocialSameAs) ? $globalSocialSameAs : null,
                    'contactPoint' => !empty($settings['contact_phone']) ? [
                        '@type' => 'ContactPoint',
                        'telephone' => $settings['contact_phone'],
                        'contactType' => 'customer service',
                        'areaServed' => 'BD',
                        'availableLanguage' => ['English', 'Bengali'],
                    ] : null,
                ]),
                [
                    '@type' => 'WebSite',
                    '@id' => url('/') . '#website',
                    'name' => $defaultTitle,
                    'url' => url('/'),
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => [
                            '@type' => 'EntryPoint',
                            'urlTemplate' => route('shop') . '?search={search_term_string}',
                        ],
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
    @endphp

    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $resolvedMetaDesc }}">
    <meta name="keywords" content="@yield('meta_keywords', $metaKeywords)">
    <meta name="robots" content="{{ $resolvedRobots }}">
    <link rel="canonical" href="{{ $resolvedCanonical }}">

    <!-- Open Graph / Social Media Meta Tags -->
    <meta property="og:site_name" content="{{ $defaultTitle }}">
    <meta property="og:locale" content="{{ app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US' }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:url" content="{{ $resolvedCanonical }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $resolvedMetaDesc }}">
    @if($resolvedOgImage !== '')
    <meta property="og:image" content="{{ $resolvedOgImage }}">
    @endif
    @stack('meta')

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="{{ $resolvedCanonical }}">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $resolvedMetaDesc }}">
    @if($resolvedOgImage !== '')
    <meta name="twitter:image" content="{{ $resolvedOgImage }}">
    @endif

    <!-- Performance Preconnect Hints -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="dns-prefetch" href="https://connect.facebook.net">
    <link rel="preconnect" href="https://connect.facebook.net" crossorigin>

    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ file_exists(public_path('css/app.css')) ? filemtime(public_path('css/app.css')) : time() }}">
    <!-- Non-blocking Google Fonts (dynamically trimmed to Admin-selected English, Bangla & Heading families) -->
    <link rel="stylesheet" href="{{ $fc['google_url'] }}" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="{{ $fc['google_url'] }}"></noscript>
    <style>
        :root {
            --font-sans: {!! $fc['sans_en'] !!};
            --font-serif: {!! $fc['heading_en'] !!};
            --font-heading: {!! $fc['heading_en'] !!};
        }
        html[lang="bn"] {
            --font-sans: {!! $fc['sans_bn'] !!};
            --font-serif: {!! $fc['heading_bn'] !!};
            --font-heading: {!! $fc['heading_bn'] !!};
        }
        body,
        html[lang="bn"] body {
            font-family: var(--font-sans);
        }
        button,
        input,
        select,
        textarea {
            font-family: inherit;
        }
        .nav-lang-switcher {
            display: inline-flex;
            align-items: center;
            border: 1px solid var(--border-color);
            border-radius: 999px;
            padding: 2px;
            background: var(--bg-secondary);
            gap: 2px;
            flex-shrink: 0;
        }
        .nav-lang-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 8px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            text-decoration: none;
            color: var(--text-secondary);
            line-height: 1.1;
            transition: all 0.18s ease;
            white-space: nowrap;
        }
        .nav-lang-btn:hover {
            color: var(--text-primary);
        }
        .nav-lang-btn.is-active {
            background: var(--accent-primary);
            color: #fff;
        }
        @media (max-width: 540px) {
            .nav-lang-btn {
                padding: 3px 6px;
                font-size: 0.68rem;
            }
        }
    </style>

    <!-- Global Organization & WebSite Structured Data -->
    <script type="application/ld+json">{!! json_encode($globalSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    
    @if(isset($settings['web_icon']) && $settings['web_icon'])
        <link rel="icon" href="{{ asset('uploads/' . $settings['web_icon']) }}">
    @endif
    
    @stack('styles')
    
    <script>
        // Resolve storefront theme immediately (zero flash): user choice -> server default, with BD Time (GMT+6) Auto mode
        (function() {
            const LIGHT_START = {{ (int) $tc['light_start'] }};
            const DARK_START = {{ (int) $tc['dark_start'] }};
            const SERVER_SITE_MODE = @json($tc['mode']);
            window.__resolveBdTheme = function(mode) {
                if (mode === 'light' || mode === 'dark') return mode;
                const bdHour = new Date(Date.now() + 6 * 3600 * 1000).getUTCHours();
                if (LIGHT_START === DARK_START) return 'light';
                if (LIGHT_START < DARK_START) {
                    return (bdHour >= LIGHT_START && bdHour < DARK_START) ? 'light' : 'dark';
                }
                return (bdHour >= LIGHT_START || bdHour < DARK_START) ? 'light' : 'dark';
            };
            let pref = null;
            try {
                pref = localStorage.getItem('luxe_theme_mode') || localStorage.getItem('luxe_theme');
            } catch (e) {}
            const activeMode = (pref === 'auto' || pref === 'light' || pref === 'dark') ? pref : SERVER_SITE_MODE;
            document.documentElement.setAttribute('data-theme-mode', activeMode);
            document.documentElement.setAttribute('data-theme', window.__resolveBdTheme(activeMode));
        })();
    </script>
    <script>
        try {
            const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (tz) {
                document.cookie = "visitor_tz=" + encodeURIComponent(tz) + "; path=/; max-age=86400";
            }
        } catch(e) {}
    </script>
    <script>
        // Meta Click ID (fbclid) & Browser ID (fbp) Tracking System
        (function() {
            try {
                const urlParams = new URLSearchParams(window.location.search);
                const urlFbclid = urlParams.get('fbclid');
                
                if (urlFbclid) {
                    const cleanFbclid = urlFbclid.trim();
                    const fbcString = 'fb.1.' + Date.now() + '.' + cleanFbclid;
                    try {
                        localStorage.setItem('_fbclid', cleanFbclid);
                        localStorage.setItem('_fbc', fbcString);
                        sessionStorage.setItem('_fbclid', cleanFbclid);
                        sessionStorage.setItem('_fbc', fbcString);
                    } catch(e) {}
                    // Set 90 days cookie (accessible to fbevents.js and backend)
                    document.cookie = "_fbc=" + encodeURIComponent(fbcString) + "; path=/; max-age=7776000; SameSite=Lax";
                }

                window.getMetaFbc = function() {
                    const match = document.cookie.match(/(^|;\s*)_fbc=([^;]+)/);
                    if (match && match[2]) {
                        return decodeURIComponent(match[2]);
                    }
                    try {
                        const localFbc = localStorage.getItem('_fbc') || sessionStorage.getItem('_fbc');
                        if (localFbc) return localFbc;
                        const savedFbclid = localStorage.getItem('_fbclid') || sessionStorage.getItem('_fbclid');
                        if (savedFbclid) {
                            return 'fb.1.' + Date.now() + '.' + savedFbclid;
                        }
                    } catch(e) {}
                    return null;
                };

                window.getMetaFbp = function() {
                    const match = document.cookie.match(/(^|;\s*)_fbp=([^;]+)/);
                    if (match && match[2]) {
                        const val = decodeURIComponent(match[2]);
                        try { localStorage.setItem('_fbp', val); } catch(e) {}
                        return val;
                    }
                    try {
                        return localStorage.getItem('_fbp') || null;
                    } catch(e) {}
                    return null;
                };

                window.sendMetaHeaders = function() {
                    const headers = {};
                    const fbp = window.getMetaFbp ? window.getMetaFbp() : null;
                    const fbc = window.getMetaFbc ? window.getMetaFbc() : null;
                    if (fbp) headers['X-FBP'] = fbp;
                    if (fbc) headers['X-FBC'] = fbc;
                    return headers;
                };

                window.syncMetaCustomerMatch = function(formEl) {
                    if (!formEl) return;
                    const name = (formEl.querySelector('input[name="name"]')?.value || '').trim();
                    const phone = (formEl.querySelector('input[name="phone"]')?.value || '').trim();
                    const email = (formEl.querySelector('input[name="email"]')?.value || '').trim();
                    const address = (formEl.querySelector('textarea[name="address"], input[name="address"]')?.value || '').trim();
                    if (!name && !phone && !email && !address) return;

                    fetch('{{ route("api.meta.match") }}', {
                        method: 'POST',
                        headers: Object.assign({
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        }, window.sendMetaHeaders()),
                        body: JSON.stringify({ name, phone, email, address })
                    })
                    .then(r => r.ok ? r.json() : null)
                    .then(data => {
                        if (data && data.success && data.match && window.__metaPixelId && typeof fbq === 'function') {
                            window.__metaMatchData = Object.assign({}, window.__metaMatchData || {}, data.match);
                            fbq('init', window.__metaPixelId, window.__metaMatchData);
                        }
                        if (data && data.add_payment_info && data.add_payment_info.event_id && typeof fbq === 'function') {
                            const api = data.add_payment_info;
                            fbq('track', 'AddPaymentInfo', {
                                value: Number(api.value || 0),
                                currency: api.currency || 'BDT',
                                content_ids: api.content_ids || [],
                                contents: api.contents || [],
                                content_type: api.content_type || 'product',
                                num_items: Number(api.num_items || 1)
                            }, { eventID: api.event_id });
                        }
                    })
                    .catch(() => {});
                };

                window.getMetaFbclid = function() {
                    if (urlFbclid) return urlFbclid.trim();
                    try {
                        return localStorage.getItem('_fbclid') || sessionStorage.getItem('_fbclid') || null;
                    } catch(e) {}
                    return null;
                };
            } catch(e) {}
        })();
    </script>
    
    @if(isset($settings['primary_color']) || isset($settings['secondary_color']))
    <style>
        :root, [data-theme="light"], [data-theme="dark"] {
            @if(isset($settings['primary_color']))
            --accent-primary: {{ $settings['primary_color'] }} !important;
            @endif
            @if(isset($settings['secondary_color']))
            --accent-secondary: {{ $settings['secondary_color'] }} !important;
            @endif
            --accent-gradient: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary)) !important;
            --accent-glow: color-mix(in srgb, var(--accent-primary) 30%, transparent) !important;
        }
    </style>
    @endif
    
    <style>
        .logo-light { display: none !important; }
        .logo-dark { display: inline-block !important; }
        [data-theme="light"] .logo-dark { display: none !important; }
        [data-theme="light"] .logo-light { display: inline-block !important; }
    </style>

    @php
        $ga4Id = trim((string) ($settings['ga4_measurement_id'] ?? ''));
        $gAdsId = trim((string) ($settings['google_ads_id'] ?? ''));
        $primaryGtagId = $ga4Id !== '' ? $ga4Id : $gAdsId;
    @endphp
    @if($primaryGtagId !== '')
    <!-- Google tag (GA4 / Google Ads) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($primaryGtagId) }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        @if($ga4Id !== '')
        gtag('config', '{{ e($ga4Id) }}');
        @endif
        @if($gAdsId !== '')
        gtag('config', '{{ e($gAdsId) }}');
        @endif
    </script>
    @endif

    @if(isset($settings['gtm_id']) && $settings['gtm_id'])
    <!-- Google Tag Manager -->
    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
    })(window,document,'script','dataLayer','{{ $settings['gtm_id'] }}');</script>
    <!-- End Google Tag Manager -->
    @endif

    @if(isset($settings['fb_pixel_id']) && $settings['fb_pixel_id'])
    @php
        $metaExtIdRaw = auth()->check()
            ? ('user_' . auth()->id())
            : (request()->attributes->get('meta_ext_id') ?? request()->cookie('_ext_id') ?? ('sess_' . session()->getId()));
        $metaSessionData = (array) session('meta_customer_data', []);
        $metaCookieData = \App\Jobs\SendFacebookCapiEvent::getCookieCustomerData();
        $metaMergedCustomer = array_merge($metaCookieData, array_filter($metaSessionData));
        $metaAdvancedMatching = [
            'country' => hash('sha256', 'bd'),
            'external_id' => \App\Jobs\SendFacebookCapiEvent::hashExternalId($metaExtIdRaw),
        ];
        if (auth()->check()) {
            $authUser = auth()->user();
            if (!empty($authUser->email)) {
                $metaAdvancedMatching['em'] = \App\Jobs\SendFacebookCapiEvent::hashEmail($authUser->email);
            }
            if (!empty($authUser->phone)) {
                $metaAdvancedMatching['ph'] = \App\Jobs\SendFacebookCapiEvent::hashPhone($authUser->phone);
            }
            if (!empty($authUser->name)) {
                [$authFn, $authLn] = \App\Jobs\SendFacebookCapiEvent::splitAndHashName($authUser->name);
                if ($authFn) $metaAdvancedMatching['fn'] = $authFn;
                if ($authLn) $metaAdvancedMatching['ln'] = $authLn;
            }
        }
        foreach (['em', 'ph', 'fn', 'ln', 'ct', 'st', 'zp'] as $matchKey) {
            if (empty($metaAdvancedMatching[$matchKey]) && !empty($metaMergedCustomer[$matchKey])) {
                $metaAdvancedMatching[$matchKey] = $metaMergedCustomer[$matchKey];
            }
        }
        $metaAdvancedMatching = array_filter($metaAdvancedMatching);
        $metaPageViewEventId = request()->attributes->get('meta_pageview_event_id') ?? ('pv_' . bin2hex(random_bytes(8)));
    @endphp
    <!-- Facebook Pixel Code -->
    <script>
    window.__metaPixelId = '{{ $settings['fb_pixel_id'] }}';
    window.__metaMatchData = {!! json_encode($metaAdvancedMatching) !!};
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', '{{ $settings['fb_pixel_id'] }}', {!! json_encode($metaAdvancedMatching) !!});
    fbq('track', 'PageView', {}, { eventID: '{{ $metaPageViewEventId }}' });
    </script>
    <noscript><img height="1" width="1" style="display:none"
    src="https://www.facebook.com/tr?id={{ $settings['fb_pixel_id'] }}&ev=PageView&noscript=1"
    /></noscript>
    <!-- End Facebook Pixel Code -->

    @if(session('registration_success'))
    <script>
        if (typeof fbq === 'function') {
            fbq('track', 'CompleteRegistration', {
                content_name: 'User Registration',
                status: 'success'
            }, { eventID: '{{ session("registration_event_id") }}' });
        }
    </script>
    @endif
    @endif
</head>
<body>
    @if(isset($settings['gtm_id']) && $settings['gtm_id'])
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $settings['gtm_id'] }}"
    height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    @endif
    {{-- NAVBAR --}}
    <style>
        .top-announcement-bar {
            background: #000;
            color: #fff;
            text-align: center;
            padding: 8px 0;
            font-size: 0.85rem;
            font-weight: 500;
            width: 100%;
            letter-spacing: 0.5px;
        }
        [data-theme="light"] .top-announcement-bar {
            background: #fff;
            color: #000;
        }
    </style>
    <nav class="navbar" id="navbar">
        <div class="top-announcement-bar">
            {{ $settings['announcement_text'] ?? 'Bangladesh\'s Most Trusted E-Commerce Brand' }}
        </div>
        <div class="navbar-inner">
            <a href="{{ route('home') }}" class="navbar-brand">
                @if(isset($settings['site_logo_dark']) || isset($settings['site_logo_light']))
                    @php 
                        $darkLogo = isset($settings['site_logo_dark']) && $settings['site_logo_dark'] ? $settings['site_logo_dark'] : $settings['site_logo_light'];
                        $lightLogo = isset($settings['site_logo_light']) && $settings['site_logo_light'] ? $settings['site_logo_light'] : $settings['site_logo_dark'];
                    @endphp
                    <img src="{{ asset('uploads/' . $darkLogo) }}" class="navbar-logo-img logo-dark" alt="{{ $settings['site_name'] ?? 'LUXE' }}">
                    <img src="{{ asset('uploads/' . $lightLogo) }}" class="navbar-logo-img logo-light" alt="{{ $settings['site_name'] ?? 'LUXE' }}">
                @else
                    {{ $settings['site_name'] ?? 'LUXE' }}
                @endif
            </a>

            <ul class="navbar-nav" id="navMenu">
                <div class="sidebar-header" style="display: none;">
                    <a href="{{ route('home') }}" class="navbar-brand">
                        @if(isset($settings['site_logo_dark']) || isset($settings['site_logo_light']))
                            @php 
                                $darkLogo = isset($settings['site_logo_dark']) && $settings['site_logo_dark'] ? $settings['site_logo_dark'] : $settings['site_logo_light'];
                                $lightLogo = isset($settings['site_logo_light']) && $settings['site_logo_light'] ? $settings['site_logo_light'] : $settings['site_logo_dark'];
                            @endphp
                            <img src="{{ asset('uploads/' . $darkLogo) }}" class="navbar-logo-img logo-dark" alt="{{ $settings['site_name'] ?? 'LUXE' }}">
                            <img src="{{ asset('uploads/' . $lightLogo) }}" class="navbar-logo-img logo-light" alt="{{ $settings['site_name'] ?? 'LUXE' }}">
                        @else
                            {{ $settings['site_name'] ?? 'LUXE' }}
                        @endif
                    </a>
                    <button class="close-sidebar" id="closeSidebar">&times;</button>
                </div>
                <li><a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}">{{ __('messages.home') }}</a></li>
                <li><a href="{{ route('shop') }}" class="{{ request()->routeIs('shop') ? 'active' : '' }}">{{ __('messages.shop') }}</a></li>
                <li>
                    <a href="{{ route('offers.index') }}" class="nav-offers-btn {{ request()->routeIs('offers.*') ? 'active' : '' }}">
                        <span class="nav-offers-dot" aria-hidden="true"></span>
                        <span>🔥 {{ __('messages.offers_nav') }}</span>
                    </a>
                </li>
                @if(($settings['custom_combo_enabled'] ?? '1') === '1')
                    <li><a href="{{ route('custom-combo.index') }}" class="{{ request()->routeIs('custom-combo.*') ? 'active' : '' }}">{{ __('messages.customise_combo') }}</a></li>
                @endif
                <li><a href="{{ route('order.track.page') }}">{{ __('messages.track_order') }}</a></li>
                @auth
                    <li><a href="{{ route('account.orders') }}" class="{{ request()->routeIs('account.*') ? 'active' : '' }}">{{ __('messages.my_orders') }}</a></li>
                    @if(auth()->user()->isAdmin())
                        <li><a href="{{ route('admin.dashboard') }}">{{ __('messages.admin_panel') }}</a></li>
                    @endif
                @endauth
                
                <div class="mobile-auth-links" style="display: none; width: 100%; padding-top: 16px; margin-top: auto; border-top: 1px solid var(--border-color); flex-direction: column; gap: 10px; flex-shrink: 0;">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 2px;">
                        <span style="font-size:0.84rem; font-weight:600; color:var(--text-secondary);">🌐 {{ __('messages.language') }}</span>
                        <div class="nav-lang-switcher" aria-label="{{ __('messages.language') }}">
                            <a href="{{ route('language.switch', 'en') }}" rel="nofollow" class="nav-lang-btn {{ app()->getLocale() === 'en' ? 'is-active' : '' }}">EN</a>
                            <a href="{{ route('language.switch', 'bn') }}" rel="nofollow" class="nav-lang-btn {{ app()->getLocale() === 'bn' ? 'is-active' : '' }}">বাংলা</a>
                        </div>
                    </div>
                    @include('partials.social_links', ['variant' => 'compact'])
                    @guest
                        <a href="{{ route('login') }}" class="btn btn-outline btn-block">{{ __('messages.login') }}</a>
                        <a href="{{ route('register') }}" class="btn btn-primary btn-block">{{ __('messages.register') }}</a>
                    @else
                        <form method="POST" action="{{ route('logout') }}" style="width: 100%;">
                            @csrf
                            <button type="submit" class="btn btn-outline btn-block">{{ __('messages.logout') }}</button>
                        </form>
                    @endguest
                </div>
            </ul>

            <div class="navbar-actions">
                <a href="{{ route('offers.index') }}" class="nav-offers-mobile-btn {{ request()->routeIs('offers.*') ? 'active' : '' }}" title="{{ __('messages.offers_page_title') }}">
                    <span>🔥</span><span class="nav-offers-mobile-text">{{ __('messages.offers_nav') }}</span>
                </a>
                <div class="nav-lang-switcher" id="navbarLangSwitcher" role="group" aria-label="{{ __('messages.language') }}" title="{{ __('messages.language') }}">
                    <a href="{{ route('language.switch', 'en') }}" rel="nofollow" class="nav-lang-btn {{ app()->getLocale() === 'en' ? 'is-active' : '' }}">EN</a>
                    <a href="{{ route('language.switch', 'bn') }}" rel="nofollow" class="nav-lang-btn {{ app()->getLocale() === 'bn' ? 'is-active' : '' }}">বাং</a>
                </div>
                <button id="themeToggle" type="button" class="btn btn-sm btn-outline" style="padding: 6px 10px; border-radius: 999px; display: inline-flex; align-items: center; gap: 4px; font-size: 0.78rem; font-weight: 700; white-space: nowrap;" aria-label="Toggle Theme (Auto BD Time / Light / Dark)" title="Theme Mode">
                    <span id="themeToggleIcon">🌗</span>
                    <span id="themeToggleLabel" class="theme-toggle-text">{{ __('messages.theme_auto') }}</span>
                </button>
                <style>
                    @media (max-width: 768px) {
                        #themeToggle .theme-toggle-text { display: none; }
                        #themeToggle { padding: 5px 8px !important; }
                    }
                </style>
                    <a href="javascript:void(0)" onclick="openGlobalSearch()" class="nav-icon-link" title="{{ __('messages.search') }}">
                        <svg viewBox="0 0 24 24" width="22" height="22" stroke="currentColor" stroke-width="2" fill="none"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </a>
                    <a href="{{ route('wishlist.index') }}" class="nav-icon-link" title="{{ __('messages.wishlist') }}">
                        <svg viewBox="0 0 24 24" width="22" height="22" stroke="currentColor" stroke-width="2" fill="none"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                        @php
                            if (session()->has('wishlist_count')) {
                                $wishlistCount = (int) session('wishlist_count');
                            } else {
                                $wishlistCount = \App\Models\Wishlist::where(auth()->check() ? ['user_id' => auth()->id()] : ['session_id' => session()->getId()])->count();
                                session()->put('wishlist_count', $wishlistCount);
                            }
                        @endphp
                        <span class="cart-badge" id="navWishlistBadge" style="{{ $wishlistCount > 0 ? 'display:inline-flex;' : 'display:none;' }}">{{ $wishlistCount }}</span>
                    </a>
                    <a href="javascript:void(0)" onclick="openCheckoutSidebar()" class="nav-icon-link" title="{{ __('messages.view_cart') }}">
                        <svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2" fill="none"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                        @php
                            $cartCount = 0;
                            if(session()->has('cart')) {
                                foreach(session('cart') as $item) {
                                    $cartCount += $item['quantity'];
                                }
                            }
                        @endphp
                        <span class="cart-badge" id="navCartBadge" style="{{ $cartCount > 0 ? 'display:inline-flex;' : 'display:none;' }}">{{ $cartCount }}</span>
                    </a>

                <div class="desktop-auth">
                    @guest
                        <a href="{{ route('login') }}" class="btn btn-sm btn-outline">{{ __('messages.login') }}</a>
                        <a href="{{ route('register') }}" class="btn btn-sm btn-primary">{{ __('messages.register') }}</a>
                    @else
                        <form method="POST" action="{{ route('logout') }}" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline">{{ __('messages.logout') }}</button>
                        </form>
                    @endguest
                </div>

                <button class="mobile-toggle" id="mobileToggle" aria-label="Toggle menu">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </div>
    </nav>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    {{-- ALERTS --}}
    <div class="site-alerts-container">
        @if(session('success'))
            <div class="alert alert-success">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-error">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                {{ session('error') }}
            </div>
        @endif
    </div>

    {{-- MAIN CONTENT --}}
    <main>
        @yield('content')
    </main>

    {{-- FOOTER --}}
    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div>
                    <div class="footer-brand">
                        @if(isset($settings['site_logo_dark']) || isset($settings['site_logo_light']))
                            @php 
                                $darkLogo = isset($settings['site_logo_dark']) && $settings['site_logo_dark'] ? $settings['site_logo_dark'] : $settings['site_logo_light'];
                                $lightLogo = isset($settings['site_logo_light']) && $settings['site_logo_light'] ? $settings['site_logo_light'] : $settings['site_logo_dark'];
                            @endphp
                            <img src="{{ asset('uploads/' . $darkLogo) }}" class="footer-logo-img logo-dark" alt="{{ $settings['site_name'] ?? 'LUXE' }}">
                            <img src="{{ asset('uploads/' . $lightLogo) }}" class="footer-logo-img logo-light" alt="{{ $settings['site_name'] ?? 'LUXE' }}">
                        @else
                            {{ $settings['site_name'] ?? 'LUXE' }}
                        @endif
                    </div>
                    <p class="footer-desc">{{ __('messages.footer_desc') }}</p>
                    <div style="margin-top: 16px; color: var(--text-secondary); font-size: 0.9rem;">
                        @if(isset($settings['contact_email']) && $settings['contact_email'])
                            <p style="margin-bottom: 4px;">✉️ {{ $settings['contact_email'] }}</p>
                        @endif
                        @if(isset($settings['contact_phone']) && $settings['contact_phone'])
                            <p>📞 {{ $settings['contact_phone'] }}</p>
                        @endif
                    </div>
                    @include('partials.social_links', ['variant' => 'footer', 'label' => __('messages.follow_us')])
                </div>
                <div>
                    <h4>{{ __('messages.shop') }}</h4>
                    <ul class="footer-links">
                        <li><a href="{{ route('shop') }}">{{ __('messages.all_products') }}</a></li>
                        <li><a href="{{ route('offers.index') }}" style="color:#f59e0b; font-weight:700;">🔥 {{ __('messages.offers_page_title') }}</a></li>
                        @if(($settings['custom_combo_enabled'] ?? '1') === '1')
                            <li><a href="{{ route('custom-combo.index') }}">{{ __('messages.customise_combo') }}</a></li>
                        @endif
                        <li><a href="{{ route('shop', ['sort' => 'latest']) }}">{{ __('messages.new_arrivals') }}</a></li>
                        <li><a href="{{ route('shop', ['sort' => 'price_low']) }}">{{ __('messages.best_deals') }}</a></li>
                    </ul>
                </div>
                <div>
                    <h4>{{ __('messages.account') }}</h4>
                    <ul class="footer-links">
                        @guest
                            <li><a href="{{ route('login') }}">{{ __('messages.login') }}</a></li>
                            <li><a href="{{ route('register') }}">{{ __('messages.register') }}</a></li>
                        @else
                            <li><a href="{{ route('account.orders') }}">{{ __('messages.my_orders') }}</a></li>
                            <li><a href="{{ route('profile.edit') }}">{{ __('messages.profile') }}</a></li>
                        @endguest
                        <li><a href="{{ route('wishlist.index') }}">{{ __('messages.my_wishlist') }}</a></li>
                        <li><a href="{{ route('cart.index') }}">{{ __('messages.cart') }}</a></li>
                    </ul>
                </div>
                <div>
                    <h4>{{ __('messages.support') }}</h4>
                    <ul class="footer-links">
                        <li><a href="{{ route('contact') }}">{{ __('messages.contact_us') }}</a></li>
                        <li><a href="{{ route('faq') }}">{{ __('messages.faqs') }}</a></li>
                        <li><a href="{{ route('shipping.policy') }}">{{ __('messages.shipping_policy') }}</a></li>
                        <li><a href="{{ route('return.policy') }}">{{ __('messages.return_policy') }}</a></li>
                        <li><a href="{{ route('privacy.policy') }}">{{ __('messages.privacy_policy') }}</a></li>
                    </ul>
                </div>
            </div>

            <div class="footer-newsletter-banner" style="margin-top: 36px; padding: 24px; background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: var(--radius-md); display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 20px;">
                <div style="max-width: 440px;">
                    <h4 style="font-size: 1.15rem; font-weight: 600; color: var(--text-primary); margin-bottom: 6px;">{{ __('messages.subscribe_title') }}</h4>
                    <p style="font-size: 0.875rem; color: var(--text-secondary); margin: 0;">{{ __('messages.subscribe_desc') }}</p>
                </div>
                <form id="footerSubscribeForm" onsubmit="handleNewsletterSubscribe(event)" style="display: flex; flex-wrap: wrap; gap: 10px; flex: 1; max-width: 460px; width: 100%;">
                    @csrf
                    <input type="email" id="subscribeEmailInput" name="email" required placeholder="{{ __('messages.subscribe_placeholder') }}" style="flex: 1; min-width: 180px; padding: 11px 14px; border: 1px solid var(--border-color); border-radius: var(--radius-sm); background: var(--bg-card); color: var(--text-primary); font-size: 0.92rem;">
                    <button type="submit" id="subscribeSubmitBtn" class="btn btn-primary" style="padding: 11px 20px; font-weight: 600; white-space: nowrap; border-radius: var(--radius-sm);">{{ __('messages.subscribe_btn') }}</button>
                </form>
            </div>

            <div class="footer-bottom">
                <p>&copy; {{ date('Y') }} {{ $settings['site_name'] ?? 'LUXE' }} {{ __('messages.footer_copyright') }}</p>
            </div>
        </div>
    </footer>

    <script>
        // Mobile menu toggle
        const mobileToggle = document.getElementById('mobileToggle');
        const navMenu = document.getElementById('navMenu');
        const closeSidebar = document.getElementById('closeSidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');

        function openSidebar() {
            navMenu.classList.add('active');
            sidebarOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeSidebarFunc() {
            navMenu.classList.remove('active');
            sidebarOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }

        mobileToggle?.addEventListener('click', openSidebar);
        closeSidebar?.addEventListener('click', closeSidebarFunc);
        sidebarOverlay?.addEventListener('click', closeSidebarFunc);

        // Auto-dismiss alerts
        document.querySelectorAll('.alert').forEach(alert => {
            setTimeout(() => {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                setTimeout(() => alert.remove(), 300);
            }, 4000);
        });

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('navbar');
            const isLight = document.documentElement.getAttribute('data-theme') === 'light';
            if (window.scrollY > 50) {
                navbar.style.background = isLight ? 'rgba(255, 255, 255, 0.95)' : 'rgba(10, 10, 15, 0.95)';
            } else {
                navbar.style.background = isLight ? 'rgba(255, 255, 255, 0.85)' : 'rgba(10, 10, 15, 0.85)';
            }
        });

        // Theme Toggle (3-mode: Auto BD Time GMT+6 -> Light -> Dark -> Auto)
        (function() {
            const themeToggle = document.getElementById('themeToggle');
            const iconEl = document.getElementById('themeToggleIcon');
            const labelEl = document.getElementById('themeToggleLabel');
            const ORDER = ['auto', 'light', 'dark'];

            function applySiteTheme(mode) {
                const resolved = window.__resolveBdTheme ? window.__resolveBdTheme(mode) : (mode === 'light' ? 'light' : 'dark');
                document.documentElement.setAttribute('data-theme-mode', mode);
                document.documentElement.setAttribute('data-theme', resolved);
                if (iconEl && labelEl) {
                    if (mode === 'auto') {
                        iconEl.textContent = resolved === 'light' ? '🌤️' : '🌗';
                        labelEl.textContent = @json(__('messages.theme_auto'));
                    } else if (mode === 'light') {
                        iconEl.textContent = '☀️';
                        labelEl.textContent = @json(__('messages.theme_light'));
                    } else {
                        iconEl.textContent = '🌙';
                        labelEl.textContent = @json(__('messages.theme_dark'));
                    }
                }
                if (themeToggle) {
                    themeToggle.title = mode === 'auto'
                        ? `Auto Theme (BD Time GMT+6 — currently ${resolved}). Click to switch.`
                        : `${mode.charAt(0).toUpperCase() + mode.slice(1)} Mode — click to switch.`;
                }
                window.dispatchEvent(new Event('scroll'));
            }

            applySiteTheme(document.documentElement.getAttribute('data-theme-mode') || 'dark');

            themeToggle?.addEventListener('click', () => {
                const curr = document.documentElement.getAttribute('data-theme-mode') || 'dark';
                const next = ORDER[(ORDER.indexOf(curr) + 1) % ORDER.length];
                try {
                    localStorage.setItem('luxe_theme_mode', next);
                    localStorage.removeItem('luxe_theme');
                } catch (e) {}
                applySiteTheme(next);
                if (typeof showToast === 'function') {
                    const msg = next === 'auto'
                        ? @json(__('messages.theme_toast_auto'))
                        : (next === 'light' ? @json(__('messages.theme_toast_light')) : @json(__('messages.theme_toast_dark')));
                    showToast(msg, 'info');
                }
            });

            // Re-evaluate BD time every 60s when in Auto mode so open pages switch seamlessly at dawn/dusk
            setInterval(() => {
                if (document.documentElement.getAttribute('data-theme-mode') === 'auto') {
                    applySiteTheme('auto');
                }
            }, 60000);
        })();
    </script>
    {{-- STICKY BOTTOM CART BAR --}}
    @php
        $cart = session('cart', []);
        $resolvedBottomCart = \App\Services\CartService::resolveCartItems($cart);
        $cartCount = $resolvedBottomCart['count'];
        $cartTotal = $resolvedBottomCart['subtotal'];
    @endphp

    @if($cartCount > 0)
    <div class="bottom-cart-bar">
        <div class="bottom-cart-left">
            <div class="cart-icon-bg">
                <svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2" fill="none"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                <span class="cart-badge-bottom">{{ $cartCount }}</span>
            </div>
            <div class="bottom-cart-info">
                <span class="bottom-cart-total">৳{{ number_format($cartTotal, 2) }}</span>
                <span class="bottom-cart-text">{{ __('messages.total_price') }}</span>
            </div>
        </div>
        <button type="button" onclick="openCheckoutSidebar()" class="btn-bottom-order">{{ __('messages.buy') }}</button>
    </div>

    <script>
        document.body.classList.add('has-bottom-cart-bar');
    </script>
    <style>
        body {
            padding-bottom: calc(74px + env(safe-area-inset-bottom, 0px)); /* Make room for bottom bar */
        }
        .bottom-cart-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--bg-primary);
            border-top: 1px solid var(--border-color);
            box-shadow: 0 -6px 20px rgba(0,0,0,0.18);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 20px calc(10px + env(safe-area-inset-bottom, 0px));
            z-index: 9995;
        }
        @media (max-width: 480px) {
            .bottom-cart-bar { padding: 10px 14px calc(10px + env(safe-area-inset-bottom, 0px)); }
            .btn-bottom-order { padding: 11px 20px !important; font-size: 0.9rem !important; }
        }
        .bottom-cart-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .cart-icon-bg {
            position: relative;
            background: rgba(0, 128, 96, 0.1);
            color: var(--accent-primary);
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .cart-badge-bottom {
            position: absolute;
            top: -2px;
            right: -2px;
            background: #ef4444;
            color: white;
            font-size: 0.75rem;
            font-weight: bold;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .bottom-cart-info {
            display: flex;
            flex-direction: column;
        }
        .bottom-cart-total {
            font-size: 1.1rem;
            font-weight: 800;
            color: var(--accent-primary);
            line-height: 1.2;
        }
        .bottom-cart-text {
            font-size: 0.8rem;
            color: var(--text-muted);
        }
        .btn-bottom-order {
            background: linear-gradient(135deg, #008060, #006b52);
            color: white;
            padding: 12px 32px;
            border-radius: var(--radius-md);
            font-weight: 700;
            font-size: 1rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 12px rgba(0, 128, 96, 0.3);
            transition: all var(--transition-fast);
            border: none;
            cursor: pointer;
        }
        .btn-bottom-order:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0, 128, 96, 0.4);
            color: white;
        }
    </style>
    @endif

    @include('partials.floating_chat', ['cartCount' => $cartCount ?? 0])

    {{-- QUICK CHECKOUT SIDEBAR --}}
    <div id="quick-checkout-overlay" class="sidebar-checkout-overlay" onclick="closeCheckoutSidebar()"></div>
    <div id="quick-checkout-sidebar" class="sidebar-checkout-wrapper">
        <div style="padding: 40px 20px; text-align: center;">{{ __('messages.loading') }}</div>
    </div>

    <script>
        document.addEventListener('submit', function(e) {
            if (e.target.matches('form[action*="/cart/add"]:not(#customComboAddForm):not([action*="/cart/add-combo"]):not([action*="/cart/add-offer"])')) {
                e.preventDefault();
                
                const form = e.target;
                const formData = new FormData(form);
                const submitBtn = form.querySelector('button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                
                submitBtn.disabled = true;
                submitBtn.innerHTML = @json(__('messages.adding'));

                // Attach Meta Click ID (fbc), Browser ID (fbp), and fbclid for 100% CAPI match
                try {
                    const metaFbc = window.getMetaFbc ? window.getMetaFbc() : null;
                    const metaFbp = window.getMetaFbp ? window.getMetaFbp() : null;
                    const metaFbclid = window.getMetaFbclid ? window.getMetaFbclid() : null;
                    if (metaFbc && !formData.has('fbc')) formData.append('fbc', metaFbc);
                    if (metaFbp && !formData.has('fbp')) formData.append('fbp', metaFbp);
                    if (metaFbclid && !formData.has('fbclid')) formData.append('fbclid', metaFbclid);
                } catch(err) {}

                fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: Object.assign({
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }, window.sendMetaHeaders ? window.sendMetaHeaders() : {})
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        if (typeof fbq === 'function' && data.product) {
                            const eventOptions = data.event_id ? { eventID: data.event_id } : {};
                            const qty = Number(data.product.quantity || 1);
                            const unitPrice = Number(data.product.price || 0);
                            const atcPayload = {
                                content_name: data.product.name,
                                content_ids: [String(data.product.id)],
                                contents: [{ id: String(data.product.id), quantity: qty, item_price: unitPrice }],
                                content_type: 'product',
                                num_items: qty,
                                value: data.product.total,
                                currency: 'BDT'
                            };
                            if (data.product.category) atcPayload.content_category = data.product.category;
                            fbq('track', 'AddToCart', atcPayload, eventOptions);
                        }
                        if (typeof gtag === 'function' && data.product) {
                            const qty = Number(data.product.quantity || 1);
                            const unitPrice = Number(data.product.price || 0);
                            gtag('event', 'add_to_cart', {
                                currency: 'BDT',
                                value: Number(data.product.total || (unitPrice * qty)),
                                items: [{
                                    item_id: String(data.product.id),
                                    item_name: data.product.name,
                                    price: unitPrice,
                                    quantity: qty
                                }]
                            });
                        }
                        openCheckoutSidebar();
                    } else {
                        alert(data.message || 'Error adding to cart');
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('Network error. Please try again.');
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                });
            }
        });

        // Automatically inject Meta tracking fields into standard checkout and cart forms
        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (form && form.action && (form.action.includes('/checkout') || form.action.includes('/cart/add'))) {
                try {
                    const metaFbc = window.getMetaFbc ? window.getMetaFbc() : null;
                    const metaFbp = window.getMetaFbp ? window.getMetaFbp() : null;
                    const metaFbclid = window.getMetaFbclid ? window.getMetaFbclid() : null;

                    if (metaFbc && !form.querySelector('input[name="fbc"]')) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'fbc';
                        input.value = metaFbc;
                        form.appendChild(input);
                    }
                    if (metaFbp && !form.querySelector('input[name="fbp"]')) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'fbp';
                        input.value = metaFbp;
                        form.appendChild(input);
                    }
                    if (metaFbclid && !form.querySelector('input[name="fbclid"]')) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'fbclid';
                        input.value = metaFbclid;
                        form.appendChild(input);
                    }
                } catch(err) {}
            }
        });

        function refreshNavCartCount() {
            fetch('{{ route("cart.count") }}')
                .then(res => res.json())
                .then(data => {
                    const badge = document.getElementById('navCartBadge');
                    if (badge) {
                        badge.innerText = data.count;
                        badge.style.display = data.count > 0 ? 'inline-flex' : 'none';
                    }
                    const bottomBadge = document.querySelector('.cart-badge-bottom');
                    if (bottomBadge) {
                        bottomBadge.innerText = data.count;
                    }
                })
                .catch(err => console.error(err));
        }

        function initSidebarInputs(sidebar) {
            const formEl = sidebar.querySelector('#quickCheckoutForm');
            const inputs = sidebar.querySelectorAll('#quickCheckoutForm input, #quickCheckoutForm textarea, #quickCheckoutForm select');
            let matchDebounce = null;

            // Returning-buyer autofill (populates only blank fields)
            if (formEl) {
                try {
                    const saved = JSON.parse(localStorage.getItem('nawarika_buyer_v1') || 'null');
                    if (saved && typeof saved === 'object') {
                        ['name', 'phone', 'city', 'address'].forEach(field => {
                            const el = formEl.querySelector(`[name="${field}"]`);
                            if (el && !el.value && saved[field]) el.value = saved[field];
                        });
                    }
                } catch (e) {}

                formEl.addEventListener('submit', function () {
                    try {
                        const payload = {
                            name: formEl.querySelector('[name="name"]')?.value || '',
                            phone: formEl.querySelector('[name="phone"]')?.value || '',
                            city: formEl.querySelector('[name="city"]')?.value || '',
                            address: formEl.querySelector('[name="address"]')?.value || ''
                        };
                        if (payload.phone || payload.name) {
                            localStorage.setItem('nawarika_buyer_v1', JSON.stringify(payload));
                        }
                    } catch (e) {}
                });
            }

            // Auto-fill promo code copied from Popup Banner
            try {
                const savedPromo = sessionStorage.getItem('nawarika_saved_promo');
                const sbCouponInput = sidebar.querySelector('#sidebarCouponCode');
                if (savedPromo && sbCouponInput && !sbCouponInput.value) {
                    sbCouponInput.value = savedPromo;
                }
            } catch (e) {}

            inputs.forEach(input => {
                input.addEventListener('focus', () => {
                    if (window.innerWidth <= 768) {
                        setTimeout(() => {
                            input.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        }, 200);
                    }
                });
                if (['name', 'phone', 'email', 'city', 'address'].includes(input.name)) {
                    input.addEventListener('input', () => {
                        clearTimeout(matchDebounce);
                        matchDebounce = setTimeout(() => {
                            if (window.syncMetaCustomerMatch) window.syncMetaCustomerMatch(formEl);
                        }, 700);
                    });
                    input.addEventListener('blur', () => {
                        clearTimeout(matchDebounce);
                        if (window.syncMetaCustomerMatch) window.syncMetaCustomerMatch(formEl);
                    });
                }
            });
        }

        function applySidebarCoupon(btn) {
            const input = document.getElementById('sidebarCouponCode');
            const msg = document.getElementById('sidebarCouponMsg');
            const code = (input?.value || '').trim();
            if (!code) return;
            if (btn) btn.disabled = true;

            fetch('{{ route("cart.coupon.apply") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ code })
            })
            .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    if (typeof showToast === 'function') showToast(data.message || 'Promo code applied!', 'success');
                    openCheckoutSidebar(true);
                } else {
                    if (msg) {
                        msg.style.display = 'block';
                        msg.style.color = '#f87171';
                        msg.textContent = data.message || 'Invalid coupon code.';
                    }
                    if (btn) btn.disabled = false;
                }
            })
            .catch(() => {
                if (btn) btn.disabled = false;
            });
        }

        function removeSidebarCoupon() {
            fetch('{{ route("cart.coupon.remove") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }).then(() => openCheckoutSidebar(true));
        }

        function quickUpsellAdd(productId, btn) {
            if (btn) {
                btn.disabled = true;
                btn.textContent = @json(__('messages.adding'));
            }
            const formData = new FormData();
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('quantity', '1');

            fetch(`/cart/add/${productId}`, {
                method: 'POST',
                body: formData,
                headers: Object.assign({
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }, window.sendMetaHeaders ? window.sendMetaHeaders() : {})
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (typeof fbq === 'function' && data.product) {
                        const eventOptions = data.event_id ? { eventID: data.event_id } : {};
                        const qty = Number(data.product.quantity || 1);
                        const unitPrice = Number(data.product.price || 0);
                        const upsellAtcPayload = {
                            content_name: data.product.name,
                            content_ids: [String(data.product.id)],
                            contents: [{ id: String(data.product.id), quantity: qty, item_price: unitPrice }],
                            content_type: 'product',
                            num_items: qty,
                            value: data.product.total,
                            currency: 'BDT'
                        };
                        if (data.product.category) upsellAtcPayload.content_category = data.product.category;
                        fbq('track', 'AddToCart', upsellAtcPayload, eventOptions);
                    }
                    refreshNavCartCount();
                    openCheckoutSidebar(true);
                    if (typeof showToast === 'function') showToast(@json(__('messages.added_to_order')), 'success');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = @json(__('messages.upsell_add'));
                }
            });
        }

        function openCheckoutSidebar(isRefresh = false) {
            refreshNavCartCount();
            document.getElementById('quick-checkout-overlay').classList.add('active');
            document.getElementById('quick-checkout-sidebar').classList.add('active');
            
            // Advanced iOS Body Scroll Lock
            const scrollY = window.scrollY;
            document.body.dataset.scrollY = scrollY;
            document.body.style.position = 'fixed';
            document.body.style.top = `-${scrollY}px`;
            document.body.style.width = '100%';
            document.body.style.overflow = 'hidden';

            const sidebarUrl = '{{ route("checkout.sidebar") }}' + (isRefresh ? '?refresh=1' : '');

            fetch(sidebarUrl, {
                headers: Object.assign({
                    'X-Requested-With': 'XMLHttpRequest'
                }, window.sendMetaHeaders ? window.sendMetaHeaders() : {})
            })
            .then(res => res.text())
            .then(html => {
                const sidebarContainer = document.getElementById('quick-checkout-sidebar');
                sidebarContainer.innerHTML = html;
                const bottomBar = document.querySelector('.bottom-cart-bar');
                if(bottomBar) bottomBar.style.display = 'none';

                initSidebarInputs(sidebarContainer);

                // Meta Pixel InitiateCheckout & GA4 begin_checkout
                const meta = document.getElementById('sidebar-capi-meta');
                if (meta && meta.dataset.eventId) {
                    const sbTotal = parseFloat(meta.dataset.total || 0);
                    const sbContents = JSON.parse(meta.dataset.contents || '[]');
                    if (typeof fbq === 'function') {
                        try {
                            fbq('track', 'InitiateCheckout', {
                                value: sbTotal,
                                currency: 'BDT',
                                content_ids: JSON.parse(meta.dataset.contentIds || '[]'),
                                contents: sbContents,
                                content_type: 'product',
                                num_items: parseInt(meta.dataset.numItems || 0)
                            }, { eventID: meta.dataset.eventId });
                        } catch (e) {
                            console.error('Meta Pixel InitiateCheckout error:', e);
                        }
                    }
                    if (typeof gtag === 'function') {
                        try {
                            gtag('event', 'begin_checkout', {
                                currency: 'BDT',
                                value: sbTotal,
                                items: sbContents.map(c => ({
                                    item_id: String(c.id),
                                    price: Number(c.item_price || 0),
                                    quantity: Number(c.quantity || 1)
                                }))
                            });
                        } catch (e) {}
                    }
                }
            })
            .catch(err => {
                console.error(err);
                document.getElementById('quick-checkout-sidebar').innerHTML = '<div style="padding: 20px;">Error loading checkout.</div>';
            });
        }

        function closeCheckoutSidebar() {
            document.getElementById('quick-checkout-overlay').classList.remove('active');
            document.getElementById('quick-checkout-sidebar').classList.remove('active');
            
            // Restore Body Scroll Lock
            const scrollY = document.body.dataset.scrollY || 0;
            document.body.style.position = '';
            document.body.style.top = '';
            document.body.style.width = '';
            document.body.style.overflow = '';
            window.scrollTo(0, scrollY);

            // Refresh cart badge counts without a slow full-page reload or duplicate PageView/ViewContent fires
            fetch('{{ route("cart.count") }}')
                .then(res => res.json())
                .then(data => {
                    const count = parseInt(data.count || 0, 10);
                    const badge = document.getElementById('navCartBadge');
                    if (badge) {
                        badge.innerText = count;
                        badge.style.display = count > 0 ? 'inline-flex' : 'none';
                    }
                    const bottomBadge = document.querySelector('.cart-badge-bottom');
                    if (bottomBadge) bottomBadge.innerText = count;
                    const bottomBar = document.querySelector('.bottom-cart-bar');
                    if (bottomBar) bottomBar.style.display = count > 0 ? '' : 'none';
                })
                .catch(() => {});
        }

        function updateCartItem(id, qty) {
            if (qty < 1) {
                removeCartItem(id);
                return;
            }

            const formData = new FormData();
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('_method', 'PATCH');
            formData.append('quantity', qty);

            fetch(`/cart/update/${id}`, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    refreshNavCartCount();
                    // Refresh the sidebar content without re-firing InitiateCheckout
                    openCheckoutSidebar(true);
                }
            });
        }

        function updateCartBottleType(id, bottleType) {
            const formData = new FormData();
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('_method', 'PATCH');
            formData.append('bottle_type', bottleType);

            fetch(`/cart/update/${id}`, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    refreshNavCartCount();
                    openCheckoutSidebar(true);
                }
            });
        }

        function removeCartItem(id) {
            if(!confirm(@json(__('messages.remove_item_confirm')))) return;
            
            const formData = new FormData();
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('_method', 'DELETE');

            fetch(`/cart/remove/${id}`, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    refreshNavCartCount();
                    // Refresh the sidebar content without re-firing InitiateCheckout
                    openCheckoutSidebar(true);
                }
            });
        }
    </script>
    @if(!auth()->check() || !auth()->user()->isAdmin())
    <script>
        (function() {
            const pingUrl = '{{ route("api.visitor.ping") }}';
            const csrfToken = '{{ csrf_token() }}';
            let lastPingAt = Date.now();
            let maxScrollPct = 0;
            let pingStopped = false;
            let pingTimer = null;

            function measureScroll() {
                const docH = Math.max(document.documentElement.scrollHeight - window.innerHeight, 1);
                const pct = Math.min(100, Math.max(0, Math.round((window.scrollY / docH) * 100)));
                if (pct > maxScrollPct) maxScrollPct = pct;
            }
            window.addEventListener('scroll', measureScroll, { passive: true });
            measureScroll();

            function stopPings() {
                pingStopped = true;
                if (pingTimer) {
                    clearInterval(pingTimer);
                    pingTimer = null;
                }
            }

            function flushVisitPing(useBeacon) {
                if (pingStopped) return;
                const now = Date.now();
                const elapsed = Math.round((now - lastPingAt) / 1000);
                if (elapsed < 3) return;
                lastPingAt = now;
                const clamped = Math.min(120, elapsed);

                if (useBeacon && navigator.sendBeacon) {
                    const fd = new FormData();
                    fd.append('_token', csrfToken);
                    fd.append('duration', String(clamped));
                    fd.append('scroll_depth', String(maxScrollPct));
                    navigator.sendBeacon(pingUrl, fd);
                    return;
                }

                fetch(pingUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ duration: clamped, scroll_depth: maxScrollPct })
                }).then(function(res) {
                    if (res && (res.status === 429 || res.status === 419 || res.status === 403)) {
                        stopPings();
                    }
                }).catch(function() {});
            }

            pingTimer = setInterval(function() {
                if (!document.hidden && !pingStopped) {
                    flushVisitPing(false);
                }
            }, 30000);

            document.addEventListener('visibilitychange', function() {
                if (document.hidden) {
                    flushVisitPing(true);
                } else {
                    lastPingAt = Date.now();
                }
            });
            window.addEventListener('pagehide', function() {
                flushVisitPing(true);
            });
        })();
    </script>
    @endif

    {{-- FULL PAGE SEARCH OVERLAY --}}
    <div id="globalSearchOverlay" class="global-search-overlay">
        <button type="button" onclick="closeGlobalSearch()" class="global-search-close" aria-label="Close search">&times;</button>
        
        <div class="global-search-box">
            <form action="{{ route('shop') }}" method="GET" id="globalSearchForm" class="global-search-form">
                
                @php
                    $allCategories = $navCategories ?? collect();
                    $quickProducts = $quickFeaturedProducts ?? collect();
                @endphp
                
                <div class="cyber-category-select" style="position: relative; flex-shrink: 0;">
                    <select name="category" id="searchCategorySelect" onchange="triggerLiveSearch()" 
                            style="padding: 12px 36px 12px 14px; background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: var(--radius-md); color: var(--text-primary); font-size: 0.9rem; font-weight: 600; cursor: pointer; outline: none; appearance: none; -webkit-appearance: none;">
                        <option value="">{{ __('messages.all_categories') }}</option>
                        @foreach($allCategories as $cat)
                            <option value="{{ $cat->slug }}">{{ $cat->translated_name }}</option>
                        @endforeach
                    </select>
                    <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); pointer-events: none; font-size: 0.75rem; color: var(--text-muted);">▼</span>
                </div>

                <div style="flex: 1; min-width: 180px; position: relative; display: flex; align-items: center;">
                    <span style="position: absolute; left: 12px; color: var(--text-muted); font-size: 1.05rem;">🔍</span>
                    <input type="text" name="search" id="homeSearchInput" placeholder="{{ __('messages.search_placeholder') }}" 
                           autocomplete="off" 
                           style="width: 100%; padding: 12px 38px 12px 40px; background: transparent; border: none; color: var(--text-primary); font-size: 1rem; outline: none;">
                    <button type="button" id="clearSearchBtn" onclick="clearHomeSearch()" style="display: none; position: absolute; right: 10px; background: none; border: none; color: var(--text-muted); font-size: 1.1rem; cursor: pointer; padding: 4px;">✕</button>
                </div>

                <button type="submit" class="btn btn-primary" style="padding: 12px 24px; border-radius: var(--radius-md); font-weight: 700; flex-shrink: 0; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <span>{{ __('messages.search') }}</span>
                </button>
            </form>

            {{-- LIVE SEARCH DROPDOWN RESULTS --}}
            <div id="liveSearchResults" class="global-search-results"></div>
            
            @if($quickProducts->count() > 0)
            <div style="margin: 16px auto 0; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 0.9rem; color: #fff;">
                <span style="font-weight: 600; text-shadow: 0 2px 4px rgba(0,0,0,0.5);">{{ __('messages.popular_searches') }}</span>
                @foreach($quickProducts as $fp)
                    <button type="button" onclick="setQuickSearch('{{ addslashes($fp->name) }}')" 
                            style="background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.2); border-radius: var(--radius-full); padding: 6px 14px; color: #fff; font-size: 0.85rem; cursor: pointer; transition: all 0.2s ease; backdrop-filter: blur(4px);">
                        ⚡ {{ $fp->name }}
                    </button>
                @endforeach
            </div>
            @endif
        </div>
    </div>

    <script>
        // GLOBAL LIVE SEARCH LOGIC
        let searchDebounceTimer = null;
        let currentFocusIndex = -1;

        function openGlobalSearch() {
            const overlay = document.getElementById('globalSearchOverlay');
            overlay.style.display = 'flex';
            setTimeout(() => {
                overlay.style.opacity = '1';
                document.getElementById('homeSearchInput').focus();
            }, 10);
            document.body.style.overflow = 'hidden';
        }

        function closeGlobalSearch() {
            const overlay = document.getElementById('globalSearchOverlay');
            overlay.style.opacity = '0';
            setTimeout(() => {
                overlay.style.display = 'none';
            }, 300);
            document.body.style.overflow = '';
        }

        document.addEventListener("DOMContentLoaded", function() {
            const searchInput = document.getElementById('homeSearchInput');
            const resultsBox = document.getElementById('liveSearchResults');
            const clearBtn = document.getElementById('clearSearchBtn');

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    if (this.value.trim().length > 0) {
                        if(clearBtn) clearBtn.style.display = 'block';
                    } else {
                        if(clearBtn) clearBtn.style.display = 'none';
                    }
                    triggerLiveSearch();
                });

                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape') {
                        closeGlobalSearch();
                        return;
                    }
                    if (!resultsBox) return;
                    const items = resultsBox.querySelectorAll('.live-search-item');
                    if (items.length === 0) return;

                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        currentFocusIndex = (currentFocusIndex + 1) % items.length;
                        highlightFocusedItem(items);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        currentFocusIndex = (currentFocusIndex - 1 + items.length) % items.length;
                        highlightFocusedItem(items);
                    } else if (e.key === 'Enter' && currentFocusIndex >= 0) {
                        e.preventDefault();
                        items[currentFocusIndex].click();
                    }
                });
            }

            document.getElementById('globalSearchOverlay').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeGlobalSearch();
                }
            });
        });

        function setQuickSearch(term) {
            const searchInput = document.getElementById('homeSearchInput');
            const clearBtn = document.getElementById('clearSearchBtn');
            if (searchInput) {
                searchInput.value = term;
                if(clearBtn) clearBtn.style.display = 'block';
                triggerLiveSearch();
            }
        }

        function clearHomeSearch() {
            const searchInput = document.getElementById('homeSearchInput');
            const clearBtn = document.getElementById('clearSearchBtn');
            const resultsBox = document.getElementById('liveSearchResults');
            if (searchInput) {
                searchInput.value = '';
                if(clearBtn) clearBtn.style.display = 'none';
                if(resultsBox) resultsBox.style.display = 'none';
                searchInput.focus();
            }
        }

        function highlightFocusedItem(items) {
            items.forEach((item, index) => {
                if (index === currentFocusIndex) {
                    item.style.background = 'rgba(0, 128, 96, 0.15)';
                    item.style.borderColor = 'var(--accent-primary)';
                    item.scrollIntoView({ block: 'nearest' });
                } else {
                    item.style.background = 'var(--bg-glass)';
                    item.style.borderColor = 'transparent';
                }
            });
        }

        function triggerLiveSearch() {
            clearTimeout(searchDebounceTimer);
            const searchInput = document.getElementById('homeSearchInput');
            const categorySelect = document.getElementById('searchCategorySelect');
            const resultsBox = document.getElementById('liveSearchResults');

            const query = searchInput ? searchInput.value.trim() : '';
            const category = categorySelect ? categorySelect.value : '';

            if (query.length < 1 && !category) {
                if(resultsBox) resultsBox.style.display = 'none';
                return;
            }

            searchDebounceTimer = setTimeout(() => {
                if (!resultsBox) return;
                resultsBox.style.display = 'block';
                resultsBox.innerHTML = '<div style="text-align: center; padding: 20px; color: var(--text-muted); font-size: 0.9rem;">' + @json(__('messages.searching_products')) + '</div>';

                fetch(`{{ route('api.products.search') }}?q=${encodeURIComponent(query)}&category=${encodeURIComponent(category)}`)
                    .then(res => res.json())
                    .then(data => {
                        currentFocusIndex = -1;
                        if (!data.results || data.results.length === 0) {
                            resultsBox.innerHTML = '<div style="text-align: center; padding: 24px; color: var(--text-muted);"><div style="font-size: 2rem; margin-bottom: 6px;">🔍</div>' + @json(__('messages.no_matching_products')) + '</div>';
                            return;
                        }

                        const i18nInStock = @json(__('messages.in_stock'));
                        const i18nOutStock = @json(__('messages.out_of_stock'));
                        let html = '<div style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 1px; color: var(--text-muted); font-weight: 700; margin-bottom: 10px; padding: 0 6px;">' + @json(__('messages.search_results')) + ' (' + data.results.length + ')</div>';
                        
                        data.results.forEach(product => {
                            html += `
                            <a href="${product.url}" class="live-search-item" style="display: flex; align-items: center; gap: 14px; padding: 10px 12px; border-radius: var(--radius-md); border: 1px solid transparent; text-decoration: none; transition: all 0.2s ease; margin-bottom: 6px; background: var(--bg-glass);">
                                <div style="width: 52px; height: 52px; border-radius: var(--radius-sm); overflow: hidden; background: var(--bg-secondary); flex-shrink: 0; display: flex; align-items: center; justify-content: center;">
                                    ${product.image_url ? `<img src="${product.image_url}" alt="" style="width: 100%; height: 100%; object-fit: cover;">` : '🛍️'}
                                </div>
                                <div style="flex: 1; min-width: 0;">
                                    <div style="font-weight: 700; color: var(--text-primary); font-size: 0.95rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${product.name}</div>
                                    <div style="display: flex; align-items: center; gap: 6px; margin-top: 3px; flex-wrap: wrap;">
                                        <span style="font-size: 0.72rem; color: var(--accent-primary); background: rgba(0, 128, 96, 0.1); padding: 2px 7px; border-radius: 4px; font-weight: 600;">${product.category_name}</span>
                                        ${product.gender_label ? `<span style="font-size: 0.7rem; color: var(--text-secondary); background: rgba(255,255,255,0.06); padding: 2px 6px; border-radius: 4px;">${product.gender_label}</span>` : ''}
                                        ${product.ml_label ? `<span style="font-size: 0.7rem; color: #93c5fd; background: rgba(59,130,246,0.12); padding: 2px 6px; border-radius: 4px; font-weight: 600;">${product.ml_label}</span>` : ''}
                                        ${product.in_stock ? `<span style="font-size: 0.72rem; color: #10b981; font-weight: 600;">${i18nInStock}</span>` : `<span style="font-size: 0.72rem; color: #ef4444; font-weight: 600;">${i18nOutStock}</span>`}
                                    </div>
                                    ${product.scent_notes ? `<div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">🌿 ${product.scent_notes}</div>` : ''}
                                </div>
                                <div style="text-align: right; flex-shrink: 0;">
                                    <div style="font-weight: 800; color: var(--accent-primary); font-size: 1rem;">${product.price}</div>
                                    ${product.original_price ? `<div style="font-size: 0.78rem; text-decoration: line-through; color: var(--text-muted);">${product.original_price}</div>` : ''}
                                </div>
                            </a>
                            `;
                        });

                        if (query) {
                            html += `
                            <a href="{{ route('shop') }}?search=${encodeURIComponent(query)}&category=${encodeURIComponent(category)}" 
                               style="display: block; text-align: center; padding: 12px; margin-top: 8px; border-top: 1px solid var(--border-color); color: var(--accent-primary); font-weight: 700; font-size: 0.9rem; text-decoration: none;">
                                ${@json(__('messages.view_all_results_for'))} "${query}" →
                            </a>
                            `;
                        }

                        resultsBox.innerHTML = html;
                    })
                    .catch(err => {
                        console.error(err);
                        resultsBox.innerHTML = '<div style="text-align: center; padding: 16px; color: #ef4444;">' + @json(__('messages.failed_load_search')) + '</div>';
                    });
            }, 250);
        }

        // Toast notifications
        function showToast(message, type = 'success') {
            let container = document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                container.style.cssText = 'position: fixed; bottom: 85px; right: 16px; left: 16px; max-width: 360px; margin-left: auto; z-index: 100000; display: flex; flex-direction: column; gap: 10px; pointer-events: none;';
                document.body.appendChild(container);
            }
            const toast = document.createElement('div');
            const bg = type === 'error' ? '#ef4444' : (type === 'info' ? '#3b82f6' : '#10b981');
            toast.style.cssText = `background: ${bg}; color: #fff; padding: 12px 20px; border-radius: 8px; font-weight: 500; font-size: 0.9rem; box-shadow: 0 4px 14px rgba(0,0,0,0.25); pointer-events: auto;`;
            toast.innerText = message;
            container.appendChild(toast);
            setTimeout(() => {
                toast.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(10px)';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Newsletter subscription handler (triggers Meta CAPI Subscribe)
        function handleNewsletterSubscribe(e) {
            e.preventDefault();
            const input = document.getElementById('subscribeEmailInput');
            const btn = document.getElementById('subscribeSubmitBtn');
            const email = input.value.trim();
            if (!email) return;

            btn.disabled = true;
            btn.innerText = @json(__('messages.subscribing'));

            fetch('{{ route("subscribe") }}', {
                method: 'POST',
                headers: Object.assign({
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }, window.sendMetaHeaders ? window.sendMetaHeaders() : {}),
                body: JSON.stringify({ email: email })
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                btn.innerText = @json(__('messages.subscribe_btn'));
                if (data.success) {
                    input.value = '';
                    if (typeof fbq === 'function') {
                        const eventOptions = data.event_id ? { eventID: data.event_id } : {};
                        fbq('track', 'Subscribe', {
                            content_name: 'Newsletter Subscription',
                            status: 'success',
                            currency: 'BDT',
                            value: 0
                        }, eventOptions);
                    }
                    showToast(data.message || 'Subscribed successfully!', 'success');
                } else {
                    showToast(data.message || 'Could not subscribe.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerText = @json(__('messages.subscribe_btn'));
                showToast('Something went wrong. Please try again.', 'error');
            });
        }

        // Lightweight first-party Behavioral ML taste cookie (_nwk_taste — zero DB writes, shared-hosting safe)
        (function () {
            const COOKIE_NAME = '_nwk_taste';
            function readTaste() {
                try {
                    const match = document.cookie.match(new RegExp('(?:^|; )' + COOKIE_NAME + '=([^;]*)'));
                    if (match && match[1]) {
                        const parsed = JSON.parse(decodeURIComponent(match[1]));
                        if (parsed && typeof parsed === 'object') return parsed;
                    }
                } catch (e) {}
                return { v: [], g: {}, f: {}, n: {}, s: {}, p: [] };
            }
            function writeTaste(obj) {
                try {
                    // Trim to keep cookie well under 2KB
                    if (Array.isArray(obj.v) && obj.v.length > 16) obj.v = obj.v.slice(-16);
                    if (Array.isArray(obj.p) && obj.p.length > 10) obj.p = obj.p.slice(-10);
                    ['f', 'n', 's'].forEach(k => {
                        if (obj[k] && typeof obj[k] === 'object') {
                            const entries = Object.entries(obj[k]).sort((a, b) => b[1] - a[1]).slice(0, 10);
                            obj[k] = Object.fromEntries(entries);
                        }
                    });
                    const encoded = encodeURIComponent(JSON.stringify(obj));
                    if (encoded.length <= 3600) {
                        const secure = location.protocol === 'https:' ? '; Secure' : '';
                        document.cookie = COOKIE_NAME + '=' + encoded + '; path=/; max-age=' + (90 * 86400) + '; SameSite=Lax' + secure;
                    }
                } catch (e) {}
            }
            function bumpMap(map, raw, delta) {
                if (!raw) return;
                const list = Array.isArray(raw) ? raw : String(raw).split(',');
                list.forEach(item => {
                    const k = String(item || '').trim().toLowerCase().slice(0, 28);
                    if (k.length >= 2) map[k] = Math.min(30, Number(((map[k] || 0) + delta).toFixed(1)));
                });
            }
            window.nwkTrackTaste = function (evt) {
                if (!evt || typeof evt !== 'object') return;
                const st = readTaste();
                st.v = Array.isArray(st.v) ? st.v : [];
                st.g = st.g || {}; st.f = st.f || {}; st.n = st.n || {}; st.s = st.s || {};
                st.p = Array.isArray(st.p) ? st.p : [];
                const w = Math.max(0.5, Math.min(12, Number(evt.weight || 1)));
                const nowSec = Math.floor(Date.now() / 1000);

                if (evt.productId) {
                    const pid = parseInt(evt.productId, 10);
                    if (pid > 0) {
                        const idx = st.v.findIndex(r => Array.isArray(r) && Number(r[0]) === pid);
                        if (idx >= 0) {
                            st.v[idx] = [pid, Math.min(20, Number(((Number(st.v[idx][1]) || 0) + w).toFixed(1))), nowSec];
                        } else {
                            st.v.push([pid, w, nowSec]);
                        }
                    }
                }
                if (evt.gender && ['male', 'female', 'unisex'].includes(String(evt.gender).toLowerCase())) {
                    const gk = String(evt.gender).toLowerCase();
                    st.g[gk] = Math.min(30, Number(((st.g[gk] || 0) + w).toFixed(1)));
                }
                if (evt.family) bumpMap(st.f, evt.family, w);
                if (evt.notes) bumpMap(st.n, evt.notes, w * 0.7);
                if (evt.search && String(evt.search).trim().length >= 3) bumpMap(st.n, String(evt.search).trim(), 1.5);
                if (evt.size) bumpMap(st.s, evt.size, w * 0.8);
                if (evt.price && Number(evt.price) > 0) st.p.push(Math.round(Number(evt.price)));

                writeTaste(st);
            };

            // Automatically boost taste weight on Add-to-Cart form submissions
            document.addEventListener('submit', function (e) {
                const form = e.target;
                if (!form || !form.action) return;
                const m = form.action.match(/\/cart\/add\/(\d+)/);
                if (m && m[1]) {
                    window.nwkTrackTaste({ productId: Number(m[1]), weight: 6 });
                }
            });
        })();

        // Global Wishlist toggle handler (triggers Meta CAPI AddToWishlist)
        function toggleWishlist(productId, btnElement) {
            if (!productId) return;
            if (typeof window.nwkTrackTaste === 'function') {
                window.nwkTrackTaste({ productId: productId, weight: 4 });
            }

            if (btnElement) {
                btnElement.disabled = true;
                btnElement.style.opacity = '0.7';
            }

            fetch(`/wishlist/toggle/${productId}`, {
                method: 'POST',
                headers: Object.assign({
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }, window.sendMetaHeaders ? window.sendMetaHeaders() : {})
            })
            .then(r => r.json())
            .then(data => {
                if (btnElement) {
                    btnElement.disabled = false;
                    btnElement.style.opacity = '1';
                }
                if (data.success) {
                    const badge = document.getElementById('navWishlistBadge');
                    if (badge) {
                        badge.textContent = data.count;
                        badge.style.display = data.count > 0 ? 'inline-flex' : 'none';
                    }

                    if (btnElement) {
                        const svg = btnElement.querySelector('svg');
                        if (data.added) {
                            btnElement.classList.add('in-wishlist');
                            if (svg) svg.setAttribute('fill', 'currentColor');
                        } else {
                            btnElement.classList.remove('in-wishlist');
                            if (svg) svg.setAttribute('fill', 'none');
                        }
                    }

                    // Trigger Meta Pixel AddToWishlist event
                    if (data.added && typeof fbq === 'function') {
                        const eventOptions = data.event_id ? { eventID: data.event_id } : {};
                        fbq('track', 'AddToWishlist', {
                            content_name: data.product.name,
                            content_ids: [data.product.id],
                            content_type: 'product',
                            value: data.product.price,
                            currency: 'BDT'
                        }, eventOptions);
                    }

                    showToast(data.message, data.added ? 'success' : 'info');
                }
            })
            .catch(err => {
                console.error(err);
                if (btnElement) {
                    btnElement.disabled = false;
                    btnElement.style.opacity = '1';
                }
                showToast('Failed to update wishlist.', 'error');
            });
        }
    </script>

    @include('partials.popup_banner')

    @stack('scripts')
</body>
</html>
