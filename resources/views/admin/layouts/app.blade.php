@php
    $tc = $themeConfig ?? \App\Support\ThemeHelper::fromSettings($settings ?? []);
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="{{ $tc['resolved_admin'] }}" data-theme-mode="{{ $tc['admin_mode'] }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') — LUXE Admin</title>
    @if(isset($settings['web_icon']) && $settings['web_icon'])
        <link rel="icon" href="{{ asset('uploads/' . $settings['web_icon']) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ file_exists(public_path('css/app.css')) ? filemtime(public_path('css/app.css')) : time() }}">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ file_exists(public_path('css/admin.css')) ? filemtime(public_path('css/admin.css')) : time() }}">
    <style>
        .logo-light { display: none !important; }
        [data-theme="dark"] .logo-light { display: none !important; }
        [data-theme="dark"] .logo-dark { display: inline-block !important; }
        [data-theme="light"] .logo-dark { display: none !important; }
        [data-theme="light"] .logo-light { display: inline-block !important; }
    </style>
    <script>
        (function() {
            const LIGHT_START = {{ (int) $tc['light_start'] }};
            const DARK_START = {{ (int) $tc['dark_start'] }};
            const SERVER_ADMIN_MODE = @json($tc['admin_mode']);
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
            try { pref = localStorage.getItem('luxe_admin_theme_mode'); } catch (e) {}
            const activeMode = (pref === 'auto' || pref === 'light' || pref === 'dark') ? pref : SERVER_ADMIN_MODE;
            document.documentElement.setAttribute('data-theme-mode', activeMode);
            document.documentElement.setAttribute('data-theme', window.__resolveBdTheme(activeMode));
        })();
    </script>
</head>
<body>
    <div class="admin-wrapper">
        {{-- MOBILE SIDEBAR BACKDROP --}}
        <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>

        {{-- SIDEBAR --}}
        <aside class="admin-sidebar" id="adminSidebar">
            <div class="sidebar-header">
                <div>
                    <div class="sidebar-brand">
                        @if(isset($settings['site_logo_dark']) || isset($settings['site_logo_light']))
                            @php 
                                $adminDarkLogo = isset($settings['site_logo_dark']) && $settings['site_logo_dark'] ? $settings['site_logo_dark'] : $settings['site_logo_light'];
                                $adminLightLogo = isset($settings['site_logo_light']) && $settings['site_logo_light'] ? $settings['site_logo_light'] : $settings['site_logo_dark'];
                            @endphp
                            <img src="{{ asset('uploads/' . $adminDarkLogo) }}" class="logo-dark" alt="{{ $settings['site_name'] ?? 'LUXE' }}" style="height: 32px;">
                            <img src="{{ asset('uploads/' . $adminLightLogo) }}" class="logo-light" alt="{{ $settings['site_name'] ?? 'LUXE' }}" style="height: 32px;">
                        @else
                            {{ $settings['site_name'] ?? 'LUXE' }}
                        @endif
                    </div>
                    <div class="sidebar-subtitle">Admin Panel</div>
                </div>
                <button type="button" class="admin-sidebar-close" id="sidebarClose" aria-label="Close navigation">&times;</button>
            </div>
            <nav class="sidebar-nav">
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Main</div>
                    <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                        <span class="icon">📊</span> Dashboard
                    </a>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Catalog</div>
                    <a href="{{ route('admin.categories.index') }}" class="sidebar-link {{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">
                        <span class="icon">📂</span> Categories
                    </a>
                    <a href="{{ route('admin.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.products.*') && !request()->routeIs('admin.products.organizer*') ? 'active' : '' }}">
                        <span class="icon">📦</span> Products
                    </a>
                    <a href="{{ route('admin.products.organizer') }}" class="sidebar-link {{ request()->routeIs('admin.products.organizer*') ? 'active' : '' }}">
                        <span class="icon">🔀</span> Product Organizer
                    </a>
                    <a href="{{ route('admin.screenshot-reviews.index') }}" class="sidebar-link {{ request()->routeIs('admin.screenshot-reviews.*') ? 'active' : '' }}">
                        <span class="icon">📸</span> Screenshot Reviews
                    </a>
                    <a href="{{ route('admin.custom-combos.index') }}" class="sidebar-link {{ request()->routeIs('admin.custom-combos.*') ? 'active' : '' }}">
                        <span class="icon">🧪</span> Custom Combos
                    </a>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Sales</div>
                    <a href="{{ route('admin.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.orders.index', 'admin.orders.show') ? 'active' : '' }}">
                        <span class="icon">🛒</span> Orders
                        @php $pendingCount = \App\Models\Order::where('status', 'pending')->count(); @endphp
                        @if($pendingCount > 0)
                            <span class="sidebar-badge">{{ $pendingCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.orders.create') }}" class="sidebar-link {{ request()->routeIs('admin.orders.create') ? 'active' : '' }}" style="padding-left: 20px;">
                        <span class="icon">💬</span> + WhatsApp / Messenger
                    </a>
                    <a href="{{ route('admin.offers.index') }}" class="sidebar-link {{ request()->routeIs('admin.offers.*') ? 'active' : '' }}">
                        <span class="icon">🔥</span> Offers
                        @if(\Illuminate\Support\Facades\Schema::hasTable('offers'))
                            @php $liveOffersAdminCount = \App\Models\Offer::live()->count(); @endphp
                            @if($liveOffersAdminCount > 0)
                                <span class="sidebar-badge" style="background:linear-gradient(135deg,#f59e0b,#ef4444); color:#fff;">{{ $liveOffersAdminCount }}</span>
                            @endif
                        @endif
                    </a>
                    <a href="{{ route('admin.coupons.index') }}" class="sidebar-link {{ request()->routeIs('admin.coupons.*') ? 'active' : '' }}">
                        <span class="icon">🎟️</span> Promo Codes
                    </a>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Users</div>
                    <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                        <span class="icon">👥</span> Users
                        @php $bannedUsersCount = \App\Models\User::where('is_banned', true)->count(); @endphp
                        @if($bannedUsersCount > 0)
                            <span class="sidebar-badge" style="background:#ef4444; color:#fff;" title="{{ $bannedUsersCount }} Banned">{{ $bannedUsersCount }}</span>
                        @endif
                    </a>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Analytics</div>
                    <a href="{{ route('admin.visitors.index') }}" class="sidebar-link {{ request()->routeIs('admin.visitors.*') ? 'active' : '' }}">
                        <span class="icon">📊</span> Visitor Logs
                    </a>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Communications</div>
                    <a href="{{ route('admin.contact-messages.index') }}" class="sidebar-link {{ request()->routeIs('admin.contact-messages.*') ? 'active' : '' }}">
                        <span class="icon">✉️</span> Contact Messages
                        @php $unreadMsgs = \App\Models\ContactMessage::where('is_read', false)->count(); @endphp
                        @if($unreadMsgs > 0)
                            <span class="sidebar-badge bg-primary text-white" style="background:var(--accent-primary);">{{ $unreadMsgs }}</span>
                        @endif
                    </a>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Configuration</div>
                    <div style="display: flex; flex-direction: column; gap: 4px;">
                        <a href="{{ route('admin.settings.index', ['tab' => 'general']) }}" class="sidebar-link {{ request('tab', 'general') == 'general' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">⚙️</span> General
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'smtp']) }}" class="sidebar-link {{ request('tab') == 'smtp' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">✉️</span> SMTP & Email
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'home']) }}" class="sidebar-link {{ request('tab') == 'home' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">🏠</span> Home Page
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'popup']) }}" class="sidebar-link {{ request('tab') == 'popup' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">🪟</span> Popup Banner
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'contact']) }}" class="sidebar-link {{ request('tab') == 'contact' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">📞</span> Contact &amp; Social
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'chat']) }}" class="sidebar-link {{ request('tab') == 'chat' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">💬</span> Floating Chat
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'checkout']) }}" class="sidebar-link {{ request('tab') == 'checkout' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">🛒</span> Checkout
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'tracking']) }}" class="sidebar-link {{ request('tab') == 'tracking' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">📈</span> Tracking & API
                        </a>
                        @php
                            $adminMlApiWarning = trim((string) ($settings['ai_embedding_last_error'] ?? ''));
                            $adminMlApiWarningAt = trim((string) ($settings['ai_embedding_last_error_at'] ?? ''));
                        @endphp
                        <a href="{{ route('admin.settings.index', ['tab' => 'ai']) }}" class="sidebar-link {{ request('tab') == 'ai' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">🤖</span> AI Settings (Gemini)
                            @if($adminMlApiWarning !== '')
                                <span class="sidebar-badge" style="background:#f59e0b; color:#111827; font-weight:900;" title="AI Recommendation API Warning: {{ $adminMlApiWarning }}">⚠️</span>
                            @endif
                        </a>
                        <a href="{{ route('admin.settings.index', ['tab' => 'policies']) }}" class="sidebar-link {{ request('tab') == 'policies' && request()->routeIs('admin.settings.*') ? 'active' : '' }}" style="padding-left: 20px;">
                            <span class="icon">📜</span> Policy Pages
                        </a>
                    </div>
                </div>
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Links</div>
                    <a href="{{ route('home') }}" class="sidebar-link" target="_blank">
                        <span class="icon">🌐</span> View Store
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="sidebar-link" style="width:100%; text-align:left; background:none; border:none; cursor:pointer; font-family:inherit; font-size:inherit;">
                            <span class="icon">🚪</span> Logout
                        </button>
                    </form>
                </div>
            </nav>
            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <div class="sidebar-avatar">{{ strtoupper(substr(auth()->user()?->name ?? 'A', 0, 1)) }}</div>
                    <div class="sidebar-user-info">
                        <div class="sidebar-user-name">{{ auth()->user()?->name ?? 'Administrator' }}</div>
                        <div class="sidebar-user-role">{{ auth()->user()?->isAdmin() ? 'Administrator' : 'User' }}</div>
                    </div>
                </div>
            </div>
        </aside>

        {{-- MAIN --}}
        <div class="admin-main">
            <header class="admin-header">
                <div class="admin-header-left">
                    <button type="button" class="admin-sidebar-toggle" id="sidebarToggle" aria-label="Open navigation">☰</button>
                    <h1>@yield('page_title', 'Dashboard')</h1>
                </div>
                <div class="admin-header-actions">
                    <span class="admin-bd-clock" id="adminBdClock" title="Bangladesh Standard Time (GMT+6)">
                        🇧🇩 {{ now('Asia/Dhaka')->format('h:i A') }} BD
                    </span>
                    <button type="button" id="adminThemeToggle" class="admin-theme-btn" title="Switch Admin Theme (Auto BD Time / Light / Dark)">
                        <span id="adminThemeIcon">🌗</span>
                        <span id="adminThemeLabel">Auto</span>
                    </button>
                    @yield('header_actions')
                </div>
            </header>

            <div class="admin-content">
                {{-- GLOBAL AI RECOMMENDATION API WARNING (ZERO STOREFRONT IMPACT) --}}
                @if(!empty($adminMlApiWarning))
                    <div id="adminGlobalMlApiWarning" style="display:flex; align-items:flex-start; justify-content:space-between; gap:12px; flex-wrap:wrap; background:rgba(245,158,11,0.13); border:1.5px solid rgba(245,158,11,0.48); color:var(--text-primary); padding:12px 16px; border-radius:12px; margin-bottom:16px;">
                        <div style="display:flex; align-items:flex-start; gap:10px; flex:1; min-width:220px;">
                            <span style="font-size:1.25rem; line-height:1.1;">⚠️</span>
                            <div>
                                <div style="font-weight:800; color:#f59e0b; font-size:0.9rem;">
                                    AI Recommendation Embedding API Warning
                                    @if(!empty($adminMlApiWarningAt))
                                        <span style="font-weight:500; font-size:0.74rem; color:var(--text-muted); margin-left:6px;">({{ $adminMlApiWarningAt }})</span>
                                    @endif
                                </div>
                                <div style="font-size:0.82rem; color:var(--text-secondary); margin-top:2px; line-height:1.45;">
                                    {{ $adminMlApiWarning }}
                                </div>
                                <div style="font-size:0.75rem; color:#10b981; font-weight:700; margin-top:3px;">
                                    ✓ Storefront visitors are NOT affected — Tier 1 Behavioral ML recommendations are running safely in fallback mode.
                                </div>
                            </div>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                            <a href="{{ route('admin.settings.index', ['tab' => 'ai']) }}#mlRecommendationPanel" class="btn btn-outline btn-sm" style="border-color:rgba(245,158,11,0.5); color:#f59e0b; font-size:0.76rem; font-weight:700;">
                                🤖 Check AI Settings →
                            </a>
                            <form action="{{ route('admin.settings.ml.clear-warning') }}" method="POST" style="margin:0;">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm" style="font-size:0.74rem; padding:4px 9px;" title="Dismiss Warning">Dismiss</button>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- ALERTS --}}
                @if(session('success'))
                    <div class="alert alert-success">✓ {{ session('success') }}</div>
                @endif
                @if(session('warning'))
                    <div class="alert" style="background:rgba(245,158,11,0.14); border:1px solid rgba(245,158,11,0.4); color:#fbbf24; padding:12px 16px; border-radius:10px; margin-bottom:16px; font-size:0.9rem;">⚠️ {{ session('warning') }}</div>
                @endif
                @if(session('error'))
                    <div class="alert alert-error">✕ {{ session('error') }}</div>
                @endif

                @yield('content')
            </div>
        </div>
    </div>

    <script>
        (function() {
            const sidebar = document.getElementById('adminSidebar');
            const backdrop = document.getElementById('adminSidebarBackdrop');
            const toggleBtn = document.getElementById('sidebarToggle');
            const closeBtn = document.getElementById('sidebarClose');

            function setSidebarOpen(open) {
                if (!sidebar) return;
                sidebar.classList.toggle('active', open);
                if (backdrop) backdrop.classList.toggle('active', open);
                document.body.classList.toggle('admin-sidebar-open', open);
            }

            toggleBtn?.addEventListener('click', function() {
                setSidebarOpen(!sidebar.classList.contains('active'));
            });
            closeBtn?.addEventListener('click', function() {
                setSidebarOpen(false);
            });
            backdrop?.addEventListener('click', function() {
                setSidebarOpen(false);
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
                    setSidebarOpen(false);
                }
            });
            sidebar?.querySelectorAll('a.sidebar-link').forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth <= 1024) setSidebarOpen(false);
                });
            });
            window.addEventListener('resize', function() {
                if (window.innerWidth > 1024 && sidebar?.classList.contains('active')) {
                    setSidebarOpen(false);
                }
            });
        })();

        // Admin Panel BD-Time Auto / Light / Dark Theme Toggle + Live BD Clock (GMT+6)
        (function() {
            const btn = document.getElementById('adminThemeToggle');
            const iconEl = document.getElementById('adminThemeIcon');
            const labelEl = document.getElementById('adminThemeLabel');
            const clockEl = document.getElementById('adminBdClock');
            const ORDER = ['auto', 'light', 'dark'];

            function formatBdTime() {
                const bd = new Date(Date.now() + 6 * 3600 * 1000);
                let h = bd.getUTCHours();
                const m = String(bd.getUTCMinutes()).padStart(2, '0');
                const ampm = h >= 12 ? 'PM' : 'AM';
                h = h % 12 || 12;
                return `${h}:${m} ${ampm}`;
            }

            function syncAdminClock() {
                if (clockEl) clockEl.textContent = `🇧🇩 ${formatBdTime()} BD`;
            }

            function applyAdminTheme(mode) {
                const resolved = window.__resolveBdTheme ? window.__resolveBdTheme(mode) : (mode === 'light' ? 'light' : 'dark');
                document.documentElement.setAttribute('data-theme-mode', mode);
                document.documentElement.setAttribute('data-theme', resolved);
                if (iconEl && labelEl) {
                    if (mode === 'auto') {
                        iconEl.textContent = resolved === 'light' ? '🌤️' : '🌗';
                        labelEl.textContent = 'Auto BD';
                    } else if (mode === 'light') {
                        iconEl.textContent = '☀️';
                        labelEl.textContent = 'Light';
                    } else {
                        iconEl.textContent = '🌙';
                        labelEl.textContent = 'Dark';
                    }
                }
                if (btn) {
                    btn.title = mode === 'auto'
                        ? `Auto Theme by BD Time (GMT+6) — currently ${resolved}. Click to switch.`
                        : `${mode.charAt(0).toUpperCase() + mode.slice(1)} Mode — click to switch.`;
                }
            }

            applyAdminTheme(document.documentElement.getAttribute('data-theme-mode') || 'dark');
            syncAdminClock();

            btn?.addEventListener('click', function() {
                const curr = document.documentElement.getAttribute('data-theme-mode') || 'dark';
                const next = ORDER[(ORDER.indexOf(curr) + 1) % ORDER.length];
                try { localStorage.setItem('luxe_admin_theme_mode', next); } catch (e) {}
                applyAdminTheme(next);
            });

            // Re-evaluate BD time & auto theme every 30s
            setInterval(function() {
                syncAdminClock();
                if (document.documentElement.getAttribute('data-theme-mode') === 'auto') {
                    applyAdminTheme('auto');
                }
            }, 30000);
        })();
        document.querySelectorAll('.alert').forEach(alert => {
            setTimeout(() => { alert.style.opacity = '0'; setTimeout(() => alert.remove(), 300); }, 4000);
        });

        // Universal Admin Live Type-and-Search (no Enter needed across Orders, Products, Users, Visitors, etc.)
        (function () {
            document.querySelectorAll('form[method="GET"], form[method="get"], form:not([method])').forEach(form => {
                const searchInput = form.querySelector('input[name="search"]');
                if (!searchInput || searchInput.dataset.liveBound === '1') return;
                searchInput.dataset.liveBound = '1';

                let timer = null;
                let controller = null;

                function runAdminLiveSearch() {
                    const params = new URLSearchParams();
                    new FormData(form).forEach((val, key) => {
                        if (String(val).trim() !== '') params.append(key, val);
                    });
                    const url = form.action + (params.toString() ? '?' + params.toString() : '');

                    if (controller) {
                        try { controller.abort(); } catch (e) {}
                    }
                    controller = new AbortController();

                    const cards = document.querySelectorAll('.admin-content > .admin-card');
                    const targetCard = cards.length > 0 ? cards[cards.length - 1] : null;
                    if (targetCard) targetCard.style.opacity = '0.55';

                    fetch(url, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                        signal: controller.signal
                    })
                    .then(r => r.text())
                    .then(html => {
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        const newCards = doc.querySelectorAll('.admin-content > .admin-card');
                        const newCard = newCards.length > 0 ? newCards[newCards.length - 1] : null;
                        if (targetCard && newCard) {
                            targetCard.innerHTML = newCard.innerHTML;
                            targetCard.style.opacity = '1';
                        }
                        const curPag = document.querySelector('.admin-content > .pagination-wrapper');
                        const newPag = doc.querySelector('.admin-content > .pagination-wrapper');
                        if (curPag && newPag) {
                            curPag.innerHTML = newPag.innerHTML;
                        }
                        window.history.replaceState({}, '', url);
                        document.dispatchEvent(new CustomEvent('admin:table-updated'));
                    })
                    .catch(err => {
                        if (targetCard) targetCard.style.opacity = '1';
                        if (err.name !== 'AbortError') {
                            console.error('Admin live search error:', err);
                        }
                    });
                }

                searchInput.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(runAdminLiveSearch, 280);
                });
                searchInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        clearTimeout(timer);
                        runAdminLiveSearch();
                    }
                });
            });
        })();
    </script>
    @stack('scripts')
</body>
</html>
