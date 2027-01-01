@php
    $tc = $themeConfig ?? \App\Support\ThemeHelper::fromSettings($settings ?? []);
    $fc = $fontConfig ?? \App\Support\FontHelper::fromSettings($settings ?? []);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ $tc['resolved_site'] }}" data-theme-mode="{{ $tc['mode'] }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="canonical" href="{{ preg_replace('#^(https?://)www\.#i', '$1', url()->current()) }}">
    <title>@yield('title', 'Authentication') — {{ $settings['site_name'] ?? 'LUXE Store' }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ file_exists(public_path('css/app.css')) ? filemtime(public_path('css/app.css')) : time() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $fc['google_url'] }}" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="{{ $fc['google_url'] }}"></noscript>

    @if(isset($settings['web_icon']) && $settings['web_icon'])
        <link rel="icon" href="{{ asset('uploads/' . $settings['web_icon']) }}">
    @endif

    <script>
        (function () {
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
    @if(isset($settings['primary_color']) || isset($settings['secondary_color']))
        <style>
            :root,
            [data-theme="light"],
            [data-theme="dark"] {
                @if(isset($settings['primary_color']))
                    --accent-primary:
                        {{ $settings['primary_color'] }}
                        !important;
                @endif
                @if(isset($settings['secondary_color']))
                    --accent-secondary:
                    {{ $settings['secondary_color'] }}
                    !important;
                @endif --accent-gradient: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary)) !important;
                --accent-glow: color-mix(in srgb, var(--accent-primary) 30%, transparent) !important;
            }
        </style>
    @endif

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
        button, input, select, textarea {
            font-family: inherit;
        }

        /* Fail-safe single logo toggle (never displays both dark and light logos at once) */
        .logo-light {
            display: none !important;
        }

        .logo-dark {
            display: inline-block !important;
        }

        [data-theme="light"] .logo-dark {
            display: none !important;
        }

        [data-theme="light"] .logo-light {
            display: inline-block !important;
        }

        .auth-page {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 76px 20px calc(32px + env(safe-area-inset-bottom, 0px));
            position: relative;
            background: radial-gradient(circle at 50% 30%, var(--accent-glow) 0%, transparent 70%);
        }

        .auth-floating-controls {
            position: absolute;
            top: 16px;
            right: 16px;
            z-index: 10;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .auth-card {
            width: 100%;
            max-width: 440px;
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 32px 26px;
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            margin: auto;
        }

        @media (max-width: 480px) {
            .auth-page {
                padding: 70px 14px calc(28px + env(safe-area-inset-bottom, 0px));
            }
            .auth-card {
                padding: 26px 20px;
            }
        }
    </style>
</head>

<body
    style="background: var(--bg-primary); color: var(--text-primary); transition: background-color 0.3s ease, color 0.3s ease;">
    <div class="auth-page">

        {{-- Floating Language & Theme Toggle Buttons --}}
        <div class="auth-floating-controls">
            <div
                style="display:inline-flex; align-items:center; border:1px solid var(--border-color); border-radius:999px; padding:3px; background:var(--bg-card); gap:2px;">
                <a href="{{ route('language.switch', 'en') }}" rel="nofollow"
                    style="padding:5px 10px; border-radius:999px; font-size:0.75rem; font-weight:700; text-decoration:none; {{ app()->getLocale() === 'en' ? 'background:var(--accent-primary); color:#fff;' : 'color:var(--text-secondary);' }}">EN</a>
                <a href="{{ route('language.switch', 'bn') }}" rel="nofollow"
                    style="padding:5px 10px; border-radius:999px; font-size:0.75rem; font-weight:700; text-decoration:none; {{ app()->getLocale() === 'bn' ? 'background:var(--accent-primary); color:#fff;' : 'color:var(--text-secondary);' }}">বাং</a>
            </div>
            <button id="themeToggle" type="button" class="btn btn-sm btn-outline"
                style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; padding: 0; background: var(--bg-card); border: 1px solid var(--border-color);"
                aria-label="Toggle Theme">
                <span class="light-icon" style="display:none; font-size: 1.15rem;">🌙</span>
                <span class="dark-icon" style="font-size: 1.15rem;">☀️</span>
            </button>
        </div>

        <div class="auth-card">

            {{-- App Logo & Business Name --}}
            <div style="text-align: center; margin-bottom: 24px;">
                <a href="{{ route('home') }}" class="navbar-brand"
                    style="display: inline-flex; align-items: center; justify-content: center; gap: 10px; text-decoration: none;">
                    @if(isset($settings['site_logo_dark']) || isset($settings['site_logo_light']))
                        @php 
                            $darkLogo = isset($settings['site_logo_dark']) && $settings['site_logo_dark'] ? $settings['site_logo_dark'] : $settings['site_logo_light'];
                            $lightLogo = isset($settings['site_logo_light']) && $settings['site_logo_light'] ? $settings['site_logo_light'] : $settings['site_logo_dark'];
                        @endphp
                        <img src="{{ asset('uploads/' . $darkLogo) }}" class="logo-dark"
                            alt="{{ $settings['site_name'] ?? 'LUXE' }}"
                            style="height: auto; width: auto; max-height: 44px; max-width: 210px; object-fit: contain;">
                        <img src="{{ asset('uploads/' . $lightLogo) }}" class="logo-light"
                            alt="{{ $settings['site_name'] ?? 'LUXE' }}"
                            style="height: auto; width: auto; max-height: 44px; max-width: 210px; object-fit: contain;">
                    @else
                        <span
                            style="font-size: 2rem; font-weight: 800; background: var(--accent-gradient); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                            {{ $settings['site_name'] ?? 'LUXE Store' }}
                        </span>
                    @endif
                </a>
            </div>

            @yield('content')
        </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const themeToggle = document.getElementById('themeToggle');
            const lightIcon = document.querySelector('.light-icon');
            const darkIcon = document.querySelector('.dark-icon');

            function updateThemeIcon(theme) {
                if (theme === 'light') {
                    if (lightIcon) lightIcon.style.display = 'inline';
                    if (darkIcon) darkIcon.style.display = 'none';
                } else {
                    if (lightIcon) lightIcon.style.display = 'none';
                    if (darkIcon) darkIcon.style.display = 'inline';
                }
            }

            const currentTheme = document.documentElement.getAttribute('data-theme') || 'dark';
            updateThemeIcon(currentTheme);

            themeToggle?.addEventListener('click', () => {
                const activeTheme = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
                const newTheme = activeTheme === 'dark' ? 'light' : 'dark';

                document.documentElement.setAttribute('data-theme', newTheme);
                document.documentElement.setAttribute('data-theme-mode', newTheme);
                try {
                    localStorage.setItem('luxe_theme_mode', newTheme);
                    localStorage.removeItem('luxe_theme');
                } catch (e) {}
                updateThemeIcon(newTheme);
            });
        });
    </script>
</body>

</html>