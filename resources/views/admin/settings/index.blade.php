@extends('admin.layouts.app')

@section('title', 'Settings')
@section('page_title', 'Site Settings')

@section('content')
@php $tab = request('tab', 'general'); @endphp
<div class="card" style="background: var(--bg-card); padding: 24px; border-radius: 12px; border: 1px solid var(--border-color);">
    <div class="admin-settings-tabs">
        @php
            $navTabs = [
                'general' => ['icon' => '⚙️', 'label' => 'General'],
                'smtp' => ['icon' => '✉️', 'label' => 'SMTP & Email'],
                'home' => ['icon' => '🏠', 'label' => 'Home Page'],
                'popup' => ['icon' => '🪟', 'label' => 'Popup Banner'],
                'contact' => ['icon' => '📞', 'label' => 'Contact & Social'],
                'chat' => ['icon' => '💬', 'label' => 'Floating Chat'],
                'checkout' => ['icon' => '🛒', 'label' => 'Checkout'],
                'courier' => ['icon' => '🚚', 'label' => 'Courier & Fraud'],
                'tracking' => ['icon' => '📈', 'label' => 'Tracking & API'],
                'ai' => ['icon' => '🤖', 'label' => 'AI & Gemini'],
                'policies' => ['icon' => '📜', 'label' => 'Policy Pages'],
            ];
        @endphp
        @foreach($navTabs as $tabKey => $tabInfo)
            <a href="{{ route('admin.settings.index', ['tab' => $tabKey]) }}" style="padding: 8px 16px; border-radius: 8px; font-size: 0.88rem; font-weight: 600; text-decoration: none; display: flex; align-items: center; gap: 6px; transition: all 0.2s; {{ $tab == $tabKey ? 'background: var(--accent-gradient); color: white;' : 'background: var(--bg-tertiary); color: var(--text-secondary); border: 1px solid var(--border-color);' }}">
                <span>{{ $tabInfo['icon'] }}</span>
                <span>{{ $tabInfo['label'] }}</span>
            </a>
        @endforeach
    </div>

    @if($tab === 'popup')
        @include('admin.settings._popup_tab')
    @else
    <form action="{{ route('admin.settings.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="current_tab" value="{{ $tab }}">
        
        <div class="admin-grid-2" style="gap: 32px;">
            
            @if($tab == 'general')
            {{-- GENERAL SETTINGS --}}
            <div>
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">General Settings</h3>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="site_name" style="display:block; margin-bottom: 8px;">Site Name</label>
                    <input type="text" name="site_name" id="site_name" class="form-control" value="{{ $settings['site_name'] ?? 'LUXE' }}" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>

                @php $curDefaultLang = $settings['default_language'] ?? 'en'; @endphp
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="default_language" style="display:block; margin-bottom: 8px;">🌐 Default Storefront Language</label>
                    <select name="default_language" id="default_language" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                        <option value="en" {{ $curDefaultLang === 'en' ? 'selected' : '' }}>🇬🇧 English (Default)</option>
                        <option value="bn" {{ $curDefaultLang === 'bn' ? 'selected' : '' }}>🇧🇩 বাংলা (Bangla)</option>
                    </select>
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">Default language for storefront visitors (they can switch anytime from the navbar). Admin Panel always stays in English.</small>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="product_id_prefix" style="display:block; margin-bottom: 8px;">Product ID Prefix</label>
                    <input type="text" name="product_id_prefix" id="product_id_prefix" class="form-control" value="{{ $settings['product_id_prefix'] ?? 'NAWARIKA' }}" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;" placeholder="e.g. NAWARIKA">
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">Prefix used for product IDs on the product specification page.</small>
                </div>

                <div class="form-group" style="margin-bottom: 20px; padding: 12px; background: rgba(168, 85, 247, 0.08); border: 1px solid rgba(168, 85, 247, 0.3); border-radius: 8px;">
                    <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:600; color:#e9d5ff;">
                        <input type="hidden" name="regular_product_bottle_mockup_enabled" value="0">
                        <input type="checkbox" name="regular_product_bottle_mockup_enabled" value="1" {{ ($settings['regular_product_bottle_mockup_enabled'] ?? '0') == '1' ? 'checked' : '' }} style="width: 18px; height: 18px; accent-color: #a855f7;">
                        Enable Bottle + Sticker Auto-Generator on Regular Products
                    </label>
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">Turned off by default. When enabled, Create/Edit Regular Product shows a bottle + sticker compositor option.</small>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="site_logo_dark" style="display:block; margin-bottom: 8px;">Site Logo (Dark Theme)</label>
                    @if(isset($settings['site_logo_dark']) && $settings['site_logo_dark'])
                        <div style="margin-bottom: 10px;">
                            <img src="{{ asset('uploads/' . $settings['site_logo_dark']) }}" alt="Logo Dark" style="height: 50px; background: #fff; padding: 5px; border-radius: 4px;">
                        </div>
                    @endif
                    <input type="file" name="site_logo_dark" id="site_logo_dark" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="site_logo_light" style="display:block; margin-bottom: 8px;">Site Logo (White/Light Theme)</label>
                    @if(isset($settings['site_logo_light']) && $settings['site_logo_light'])
                        <div style="margin-bottom: 10px;">
                            <img src="{{ asset('uploads/' . $settings['site_logo_light']) }}" alt="Logo Light" style="height: 50px; background: #1a1a1a; padding: 5px; border-radius: 4px;">
                        </div>
                    @endif
                    <input type="file" name="site_logo_light" id="site_logo_light" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="web_icon" style="display:block; margin-bottom: 8px;">Web Icon (Favicon)</label>
                    @if(isset($settings['web_icon']) && $settings['web_icon'])
                        <div style="margin-bottom: 10px;">
                            <img src="{{ asset('uploads/' . $settings['web_icon']) }}" alt="Favicon" style="height: 32px; background: #fff; padding: 2px; border-radius: 4px;">
                        </div>
                    @endif
                    <input type="file" name="web_icon" id="web_icon" class="form-control" accept=".png,.ico,.jpg,.jpeg" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>
            </div>

            {{-- APPEARANCE --}}
            <div>
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">Appearance</h3>
                
                @php
                    $curThemeMode = $settings['theme_mode'] ?? 'dark';
                    $curAdminThemeMode = $settings['admin_theme_mode'] ?? $curThemeMode;
                    $curLightStart = (int) ($settings['theme_light_start_hour'] ?? \App\Support\ThemeHelper::DEFAULT_LIGHT_START_HOUR);
                    $curDarkStart = (int) ($settings['theme_dark_start_hour'] ?? \App\Support\ThemeHelper::DEFAULT_DARK_START_HOUR);
                    $bdNowPreview = now('Asia/Dhaka');
                    $autoNowResolved = \App\Support\ThemeHelper::resolve('auto', $curLightStart, $curDarkStart, $bdNowPreview);
                @endphp

                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="theme_mode" style="display:block; margin-bottom: 8px;">Storefront Default Theme Mode</label>
                    <select name="theme_mode" id="theme_mode" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                        <option value="auto" {{ $curThemeMode == 'auto' ? 'selected' : '' }}>🌗 Auto — Based on BD Time (GMT+6: Day Light / Night Dark)</option>
                        <option value="dark" {{ $curThemeMode == 'dark' ? 'selected' : '' }}>🌙 Dark Mode</option>
                        <option value="light" {{ $curThemeMode == 'light' ? 'selected' : '' }}>☀️ Light Mode</option>
                    </select>
                    <small style="display:block; margin-top:6px; color:var(--text-muted);">
                        Users can also switch between Auto (BD Time), Light, and Dark anytime from the navbar button.
                    </small>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="admin_theme_mode" style="display:block; margin-bottom: 8px;">Admin Panel Default Theme Mode</label>
                    <select name="admin_theme_mode" id="admin_theme_mode" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                        <option value="auto" {{ $curAdminThemeMode == 'auto' ? 'selected' : '' }}>🌗 Auto — Based on BD Time (GMT+6)</option>
                        <option value="dark" {{ $curAdminThemeMode == 'dark' ? 'selected' : '' }}>🌙 Dark Mode</option>
                        <option value="light" {{ $curAdminThemeMode == 'light' ? 'selected' : '' }}>☀️ Light Mode</option>
                    </select>
                </div>

                <div style="padding: 14px; border-radius: 10px; background: var(--bg-secondary); border: 1px solid var(--border-color); margin-bottom: 20px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                        <strong style="font-size:0.86rem; color:var(--text-primary);">🇧🇩 Auto Theme Schedule (Bangladesh Time, GMT+6)</strong>
                        <span style="font-size:0.76rem; padding:3px 9px; border-radius:999px; background:rgba(16,185,129,0.14); color:#10b981; font-weight:700;">
                            Now: {{ $bdNowPreview->format('h:i A') }} BD → {{ ucfirst($autoNowResolved) }}
                        </span>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div>
                            <label for="theme_light_start_hour" style="display:block; font-size:0.78rem; color:var(--text-secondary); margin-bottom:5px;">☀️ Light Mode Starts (BD)</label>
                            <select name="theme_light_start_hour" id="theme_light_start_hour" class="form-control" style="width: 100%; padding: 8px 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                                @for($h = 0; $h < 24; $h++)
                                    <option value="{{ $h }}" {{ $curLightStart === $h ? 'selected' : '' }}>
                                        {{ \Carbon\Carbon::createFromTime($h, 0)->format('g:00 A') }} ({{ str_pad((string)$h, 2, '0', STR_PAD_LEFT) }}:00)
                                    </option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label for="theme_dark_start_hour" style="display:block; font-size:0.78rem; color:var(--text-secondary); margin-bottom:5px;">🌙 Dark Mode Starts (BD)</label>
                            <select name="theme_dark_start_hour" id="theme_dark_start_hour" class="form-control" style="width: 100%; padding: 8px 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                                @for($h = 0; $h < 24; $h++)
                                    <option value="{{ $h }}" {{ $curDarkStart === $h ? 'selected' : '' }}>
                                        {{ \Carbon\Carbon::createFromTime($h, 0)->format('g:00 A') }} ({{ str_pad((string)$h, 2, '0', STR_PAD_LEFT) }}:00)
                                    </option>
                                @endfor
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="primary_color" style="display:block; margin-bottom: 8px;">Primary Accent Color</label>
                    <input type="color" name="primary_color" id="primary_color" value="{{ $settings['primary_color'] ?? '#7c3aed' }}" style="width: 100%; height: 40px; padding: 0; border: none; border-radius: 8px; cursor: pointer;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="secondary_color" style="display:block; margin-bottom: 8px;">Secondary Accent Color</label>
                    <input type="color" name="secondary_color" id="secondary_color" value="{{ $settings['secondary_color'] ?? '#a855f7' }}" style="width: 100%; height: 40px; padding: 0; border: none; border-radius: 8px; cursor: pointer;">
                </div>

                @php
                    $activeFontCfg = \App\Support\FontHelper::fromSettings($settings ?? []);
                    $enFontsList = \App\Support\FontHelper::englishFonts();
                    $bnFontsList = \App\Support\FontHelper::banglaFonts();
                    $hdFontsList = \App\Support\FontHelper::headingFonts();
                    $fontPresets = \App\Support\FontHelper::presets();

                    $fontWeightsMap = [];
                    foreach ($enFontsList as $k => $v) {
                        $fontWeightsMap[$k] = $v['weights'];
                    }
                    foreach ($bnFontsList as $k => $v) {
                        $fontWeightsMap[$k] = $v['weights'];
                    }
                    foreach ($hdFontsList as $k => $v) {
                        if ($k !== 'same') {
                            $fontWeightsMap[$k] = $v['weights'];
                        }
                    }
                @endphp

                <div style="padding: 16px; border-radius: 12px; background: var(--bg-secondary); border: 1px solid var(--border-color); margin-top: 24px; margin-bottom: 24px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
                        <h4 style="margin:0; font-size:0.96rem; font-weight:800; color:var(--text-primary);">🔤 Website Fonts (Bangla &amp; English)</h4>
                        <span style="font-size:0.72rem; padding:3px 9px; border-radius:999px; background:rgba(139,92,246,0.16); color:#a78bfa; font-weight:700;">Whole Storefront</span>
                    </div>
                    <p style="margin:0 0 12px; font-size:0.78rem; color:var(--text-muted); line-height:1.45;">
                        Choose the best Google Fonts for Bangla &amp; English across your entire storefront. Only the selected fonts load for maximum speed.
                    </p>

                    {{-- One-click Font Pairing Presets --}}
                    <div style="margin-bottom: 14px;">
                        <div style="font-size:0.74rem; font-weight:700; color:var(--text-secondary); margin-bottom:7px;">Quick Font Pairings:</div>
                        <div style="display:flex; flex-wrap:wrap; gap:6px;">
                            @foreach($fontPresets as $preset)
                                <button type="button"
                                        class="admin-font-preset-btn"
                                        data-en="{{ $preset['english'] }}"
                                        data-bn="{{ $preset['bangla'] }}"
                                        data-hd="{{ $preset['heading'] }}"
                                        title="{{ $preset['desc'] }}"
                                        onclick="applyAdminFontPreset(this)"
                                        style="padding:5px 10px; border-radius:999px; font-size:0.74rem; font-weight:700; cursor:pointer; background:var(--bg-tertiary); color:var(--text-primary); border:1px solid var(--border-color); transition:all 0.15s ease;">
                                    {{ $preset['name'] }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 12px;">
                        <label for="font_bangla" style="display:block; font-size:0.82rem; font-weight:700; margin-bottom:6px; color:var(--text-primary);">🇧🇩 Bangla Font (বাংলা ফন্ট)</label>
                        <select name="font_bangla" id="font_bangla" class="form-control" onchange="updateAdminFontPreview()" style="width:100%; padding:9px 10px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                            @foreach($bnFontsList as $fontKey => $fontMeta)
                                <option value="{{ $fontKey }}" {{ $activeFontCfg['bangla'] === $fontKey ? 'selected' : '' }}>
                                    {{ $fontMeta['label'] }} ({{ $fontMeta['native'] }}) — {{ $fontMeta['tag'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 12px;">
                        <label for="font_english" style="display:block; font-size:0.82rem; font-weight:700; margin-bottom:6px; color:var(--text-primary);">🇬🇧 English Body Font</label>
                        <select name="font_english" id="font_english" class="form-control" onchange="updateAdminFontPreview()" style="width:100%; padding:9px 10px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                            @foreach($enFontsList as $fontKey => $fontMeta)
                                <option value="{{ $fontKey }}" {{ $activeFontCfg['english'] === $fontKey ? 'selected' : '' }}>
                                    {{ $fontMeta['label'] }} — {{ $fontMeta['tag'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 14px;">
                        <label for="font_heading" style="display:block; font-size:0.82rem; font-weight:700; margin-bottom:6px; color:var(--text-primary);">✨ English Heading / Display Font</label>
                        <select name="font_heading" id="font_heading" class="form-control" onchange="updateAdminFontPreview()" style="width:100%; padding:9px 10px; background:var(--bg-tertiary); border:1px solid var(--border-color); color:var(--text-primary); border-radius:8px;">
                            @foreach($hdFontsList as $fontKey => $fontMeta)
                                <option value="{{ $fontKey }}" {{ $activeFontCfg['heading'] === $fontKey ? 'selected' : '' }}>
                                    {{ $fontMeta['label'] }} — {{ $fontMeta['tag'] }}
                                </option>
                            @endforeach
                        </select>
                        <small style="display:block; margin-top:4px; color:var(--text-muted); font-size:0.74rem;">Applied to major English titles &amp; display headings; Bangla text always uses your selected Bangla font cleanly.</small>
                    </div>

                    {{-- Live Font Preview Card --}}
                    <div id="adminFontLivePreview" style="padding:14px 16px; border-radius:10px; background:var(--bg-card); border:1px dashed var(--border-color); display:flex; flex-direction:column; gap:12px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                            <span style="font-size:0.72rem; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:var(--text-muted);">👁️ Live Font Preview</span>
                            <span id="adminFontPreviewTag" style="font-size:0.72rem; color:var(--accent-primary); font-weight:700;"></span>
                        </div>
                        <div style="padding-bottom:10px; border-bottom:1px solid var(--border-color);">
                            <div id="previewBnTitle" style="font-size:1.25rem; font-weight:800; line-height:1.35; color:var(--text-primary); margin-bottom:4px;">
                                স্পেশাল অফার ও প্রিমিয়াম পারফিউম কালেকশন
                            </div>
                            <div id="previewBnBody" style="font-size:0.9rem; line-height:1.6; color:var(--text-secondary);">
                                নাওয়ারিকার দীর্ঘস্থায়ী ইন্সপায়ার্ড পারফিউম — ৬ মিলি, ১৫ মিলি ও ৩০ মিলি স্প্রে এবং রোল-অন বোতল, সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।
                            </div>
                        </div>
                        <div>
                            <div id="previewEnTitle" style="font-size:1.25rem; font-weight:800; line-height:1.3; color:var(--text-primary); margin-bottom:4px;">
                                Special Offers &amp; Signature Fragrances
                            </div>
                            <div id="previewEnBody" style="font-size:0.88rem; line-height:1.55; color:var(--text-secondary);">
                                Discover long-lasting 6ml, 15ml &amp; 30ml luxury inspired perfumes in Spray or Roll-on bottles — Cash on Delivery nationwide.
                            </div>
                        </div>
                    </div>
                </div>

                <script>
                (function() {
                    const FONT_WEIGHTS = @json($fontWeightsMap);

                    function buildGoogleFontUrl(families) {
                        const uniq = [];
                        families.forEach(f => {
                            if (f && f !== 'same' && !uniq.includes(f)) uniq.push(f);
                        });
                        if (!uniq.length) return '';
                        const params = uniq.map(f => {
                            const enc = f.trim().replace(/\s+/g, '+');
                            const w = (FONT_WEIGHTS[f] || '').trim();
                            return (w && w !== '400') ? `family=${enc}:wght@${w}` : `family=${enc}`;
                        });
                        return 'https://fonts.googleapis.com/css2?' + params.join('&') + '&display=swap';
                    }

                    window.updateAdminFontPreview = function() {
                        const bn = document.getElementById('font_bangla')?.value || 'Hind Siliguri';
                        const en = document.getElementById('font_english')?.value || 'Outfit';
                        const hdRaw = document.getElementById('font_heading')?.value || 'same';
                        const hd = hdRaw === 'same' ? en : hdRaw;

                        const url = buildGoogleFontUrl([bn, en, hd]);
                        if (url) {
                            let link = document.getElementById('adminFontPreviewCss');
                            if (!link) {
                                link = document.createElement('link');
                                link.id = 'adminFontPreviewCss';
                                link.rel = 'stylesheet';
                                document.head.appendChild(link);
                            }
                            if (link.href !== url) link.href = url;
                        }

                        const bnStack = `'${bn}', '${en}', sans-serif`;
                        const enBodyStack = `'${en}', '${bn}', sans-serif`;
                        const enHeadStack = `'${hd}', '${bn}', serif`;

                        const bnTitle = document.getElementById('previewBnTitle');
                        const bnBody = document.getElementById('previewBnBody');
                        const enTitle = document.getElementById('previewEnTitle');
                        const enBody = document.getElementById('previewEnBody');
                        const tag = document.getElementById('adminFontPreviewTag');

                        if (bnTitle) bnTitle.style.fontFamily = bnStack;
                        if (bnBody) bnBody.style.fontFamily = bnStack;
                        if (enTitle) enTitle.style.fontFamily = enHeadStack;
                        if (enBody) enBody.style.fontFamily = enBodyStack;
                        if (tag) tag.textContent = `${bn} + ${en}` + (hd !== en ? ` (${hd})` : '');

                        document.querySelectorAll('.admin-font-preset-btn').forEach(btn => {
                            const match = btn.dataset.en === en && btn.dataset.bn === bn && btn.dataset.hd === hdRaw;
                            btn.style.borderColor = match ? 'var(--accent-primary)' : 'var(--border-color)';
                            btn.style.background = match ? 'rgba(139,92,246,0.2)' : 'var(--bg-tertiary)';
                        });
                    };

                    window.applyAdminFontPreset = function(btn) {
                        const enEl = document.getElementById('font_english');
                        const bnEl = document.getElementById('font_bangla');
                        const hdEl = document.getElementById('font_heading');
                        if (enEl && btn.dataset.en) enEl.value = btn.dataset.en;
                        if (bnEl && btn.dataset.bn) bnEl.value = btn.dataset.bn;
                        if (hdEl && btn.dataset.hd) hdEl.value = btn.dataset.hd;
                        updateAdminFontPreview();
                    };

                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', updateAdminFontPreview);
                    } else {
                        updateAdminFontPreview();
                    }
                })();
                </script>

                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-top: 32px;">Meta Data (SEO)</h3>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="meta_title" style="display:block; margin-bottom: 8px;">Meta Title</label>
                    <input type="text" name="meta_title" id="meta_title" class="form-control" value="{{ $settings['meta_title'] ?? '' }}" placeholder="SEO Meta Title" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="meta_description" style="display:block; margin-bottom: 8px;">Meta Description</label>
                    <textarea name="meta_description" id="meta_description" class="form-control" rows="3" placeholder="SEO Meta Description" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">{{ $settings['meta_description'] ?? '' }}</textarea>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="meta_keywords" style="display:block; margin-bottom: 8px;">Meta Keywords</label>
                    <input type="text" name="meta_keywords" id="meta_keywords" class="form-control" value="{{ $settings['meta_keywords'] ?? '' }}" placeholder="keyword1, keyword2, keyword3" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="social_preview_image" style="display:block; margin-bottom: 8px;">Social Media Preview Image</label>
                    @if(isset($settings['social_preview_image']) && $settings['social_preview_image'])
                        <div style="margin-bottom: 10px;">
                            <img src="{{ asset('uploads/' . $settings['social_preview_image']) }}" alt="Social Preview" style="height: 100px; border-radius: 4px; object-fit: cover;">
                        </div>
                    @endif
                    <input type="file" name="social_preview_image" id="social_preview_image" class="form-control" accept=".png,.jpg,.jpeg,.webp" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">Recommended size: 1200x630 pixels. Used when sharing your site on Facebook, Twitter, WhatsApp, etc.</small>
                </div>
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-top: 32px;">Delivery Settings</h3>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="global_delivery_charge" style="display:block; margin-bottom: 8px;">Universal Delivery Charge (৳)</label>
                    <input type="number" step="0.01" name="global_delivery_charge" id="global_delivery_charge" class="form-control" value="{{ $settings['global_delivery_charge'] ?? '50' }}" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">Default delivery charge applied if a product does not have an individual charge set.</small>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="free_delivery_threshold" style="display:block; margin-bottom: 8px;">Free Delivery Threshold Amount (৳)</label>
                    <input type="number" step="0.01" name="free_delivery_threshold" id="free_delivery_threshold" class="form-control" value="{{ $settings['free_delivery_threshold'] ?? '500' }}" placeholder="e.g. 1000" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">Leave blank for no free delivery. If order subtotal is greater than or equal to this amount, delivery is free.</small>
                </div>
            </div>
            @endif

            @if($tab == 'smtp')
            {{-- SMTP & EMAIL NOTIFICATION SETTINGS --}}
            <div>
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">Order Notification Alerts</h3>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="admin_order_notification_email" style="display:block; margin-bottom: 8px; font-weight: 600;">
                        Admin Notification Email (New Orders) <span style="color:#ef4444;">*</span>
                    </label>
                    <input type="text" name="admin_order_notification_email" id="admin_order_notification_email" class="form-control" value="{{ $settings['admin_order_notification_email'] ?? '' }}" placeholder="admin@nawarika.store, orders@nawarika.store" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">
                        When a customer places a new order, an immediate alert email with full order details will be sent to this email address. (You can enter multiple emails separated by commas).
                    </small>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                        <input type="hidden" name="customer_order_email_enabled" value="0">
                        <input type="checkbox" name="customer_order_email_enabled" value="1" {{ ($settings['customer_order_email_enabled'] ?? '1') == '1' ? 'checked' : '' }} style="width:18px; height:18px; accent-color: var(--accent-primary);">
                        <span style="font-weight: 600;">Send Status Update Emails to Customers</span>
                    </label>
                    <small style="color: var(--text-muted); display:block; margin-top: 4px; margin-left: 28px;">
                        Logged-in users and customers who provide an email address will receive an automated email whenever their order status is updated (Confirmed, Processing, Shipped, Delivered, Cancelled).
                    </small>
                </div>

                <input type="hidden" name="mail_mailer" value="smtp">
                <div style="background: rgba(14, 165, 233, 0.08); border: 1px solid rgba(14, 165, 233, 0.25); border-radius: 8px; padding: 16px; margin-top: 24px;">
                    <h4 style="margin: 0 0 8px 0; color: #38bdf8; font-size: 0.95rem;">💡 How SMTP Mail Works</h4>
                    <p style="margin: 0; font-size: 0.85rem; color: #cbd5e1; line-height: 1.5;">
                        Configure your mail server details on the right (Hostinger, Gmail, cPanel Webmail, Brevo, SendGrid, Amazon SES, etc.). Use the "Send Test Email" tool to verify your connection in real-time.
                    </p>
                </div>

                <div style="background: rgba(234, 179, 8, 0.12); border: 1px solid rgba(234, 179, 8, 0.35); border-radius: 8px; padding: 14px 16px; margin-top: 16px;">
                    <strong style="color: #fbbf24; font-size: 0.9rem;">⚠️ Important: Click "Save Settings" Below</strong>
                    <p style="margin: 6px 0 0 0; font-size: 0.85rem; color: #fef08a; line-height: 1.4;">
                        After testing, click the yellow <strong>"Save Settings"</strong> button at the bottom of the page to save these credentials for automated order emails!
                    </p>
                </div>
            </div>

            <div>
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">SMTP Server Credentials</h3>

                <div class="admin-grid-2-1" style="margin-bottom: 16px;">
                    <div class="form-group">
                        <label for="mail_host" style="display:block; margin-bottom: 8px;">SMTP Host</label>
                        <input type="text" name="mail_host" id="mail_host" class="form-control" value="{{ $settings['mail_host'] ?? env('MAIL_HOST', '') }}" placeholder="e.g. smtp.gmail.com or mail.nawarika.store" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>
                    <div class="form-group">
                        <label for="mail_port" style="display:block; margin-bottom: 8px;">Port</label>
                        <input type="number" name="mail_port" id="mail_port" class="form-control" value="{{ $settings['mail_port'] ?? env('MAIL_PORT', '587') }}" placeholder="587" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="mail_encryption" style="display:block; margin-bottom: 8px;">Encryption</label>
                    <select name="mail_encryption" id="mail_encryption" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        <option value="tls" {{ ($settings['mail_encryption'] ?? env('MAIL_ENCRYPTION', 'tls')) == 'tls' ? 'selected' : '' }}>TLS (Recommended for port 587)</option>
                        <option value="ssl" {{ ($settings['mail_encryption'] ?? env('MAIL_ENCRYPTION')) == 'ssl' ? 'selected' : '' }}>SSL (Recommended for port 465)</option>
                        <option value="none" {{ ($settings['mail_encryption'] ?? env('MAIL_ENCRYPTION')) == 'none' ? 'selected' : '' }}>None</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="mail_username" style="display:block; margin-bottom: 8px;">SMTP Username / Email</label>
                    <input type="text" name="mail_username" id="mail_username" class="form-control" value="{{ $settings['mail_username'] ?? env('MAIL_USERNAME', '') }}" placeholder="your-email@gmail.com" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="mail_password" style="display:block; margin-bottom: 8px;">SMTP Password / App Password</label>
                    <div style="position: relative;">
                        <input type="password" name="mail_password" id="mail_password" class="form-control" value="{{ $settings['mail_password'] ?? env('MAIL_PASSWORD', '') }}" placeholder="••••••••••••" style="width: 100%; padding: 10px; padding-right: 40px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        <button type="button" onclick="const p = document.getElementById('mail_password'); p.type = p.type === 'password' ? 'text' : 'password';" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer;" title="Show/Hide">👁️</button>
                    </div>
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">For Gmail, use a Google "App Password" rather than your normal password.</small>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label for="mail_from_address" style="display:block; margin-bottom: 8px;">Sender Email (From)</label>
                        <input type="email" name="mail_from_address" id="mail_from_address" class="form-control" value="{{ $settings['mail_from_address'] ?? env('MAIL_FROM_ADDRESS', '') }}" placeholder="noreply@nawarika.store" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>
                    <div class="form-group">
                        <label for="mail_from_name" style="display:block; margin-bottom: 8px;">Sender Name</label>
                        <input type="text" name="mail_from_name" id="mail_from_name" class="form-control" value="{{ $settings['mail_from_name'] ?? env('MAIL_FROM_NAME', 'Nawarika Perfume') }}" placeholder="Nawarika Perfume" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>
                </div>

                {{-- SMTP TEST DIAGNOSTIC BOX --}}
                <div style="background: var(--bg-tertiary); border: 1px solid var(--border-color); border-radius: 8px; padding: 16px;">
                    <h4 style="margin: 0 0 10px 0; font-size: 0.95rem;">🧪 Send Test Email</h4>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <input type="email" id="test_smtp_email" placeholder="recipient@example.com" value="{{ auth()->user()->email ?? '' }}" style="flex: 1; min-width: 180px; padding: 8px 12px; background: var(--bg-card); border: 1px solid var(--border-color); color: white; border-radius: 6px;">
                        <button type="button" onclick="sendTestSmtp()" id="btnTestSmtp" class="btn btn-outline" style="white-space: nowrap; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-weight: 600; border-color: var(--accent-primary); color: var(--accent-primary);">
                            📨 Send Test
                        </button>
                    </div>
                    <div id="smtpTestResult" style="margin-top: 10px; font-size: 0.85rem; display: none;"></div>
                </div>

                <script>
                    function sendTestSmtp() {
                        const emailInput = document.getElementById('test_smtp_email');
                        const btn = document.getElementById('btnTestSmtp');
                        const resultDiv = document.getElementById('smtpTestResult');
                        const email = emailInput.value.trim();

                        if (!email) {
                            alert('Please enter an email address to send the test.');
                            return;
                        }

                        btn.disabled = true;
                        btn.innerText = 'Sending...';
                        resultDiv.style.display = 'block';
                        resultDiv.innerHTML = '<span style="color: #60a5fa;">⏳ Testing SMTP server connection and sending email...</span>';

                        fetch('{{ route("admin.settings.test-smtp") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                test_email: email,
                                mail_mailer: 'smtp',
                                mail_host: document.getElementById('mail_host').value,
                                mail_port: document.getElementById('mail_port').value,
                                mail_encryption: document.getElementById('mail_encryption').value,
                                mail_username: document.getElementById('mail_username').value,
                                mail_password: document.getElementById('mail_password').value,
                                mail_from_address: document.getElementById('mail_from_address').value,
                                mail_from_name: document.getElementById('mail_from_name').value
                            })
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                resultDiv.innerHTML = '<span style="color: #4ade80;">' + data.message + '</span>';
                            } else {
                                resultDiv.innerHTML = '<span style="color: #f87171;">' + data.message + '</span>';
                            }
                        })
                        .catch(err => {
                            resultDiv.innerHTML = '<span style="color: #f87171;">Network error: ' + err.message + '</span>';
                        })
                        .finally(() => {
                            btn.disabled = false;
                            btn.innerText = '📨 Send Test';
                        });
                    }
                </script>
            </div>
            @endif

            @if($tab == 'home')
            {{-- HOME PAGE SETTINGS --}}
            <div style="grid-column: span 2;">
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">Home Page — Slider Settings</h3>
                
                {{-- GLOBAL SLIDER SETTINGS --}}
                <div style="background: rgba(124,58,237,0.06); border: 1px solid rgba(124,58,237,0.2); border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                    <h4 style="margin-bottom: 16px; color: var(--accent-primary); font-size: 1rem;">⚙️ Slider Behavior</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Slider Height</label>
                            <input type="text" name="slider_height" class="form-control" value="{{ $settings['slider_height'] ?? '500px' }}" placeholder="e.g. 500px or 800px" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Auto-adjusts for mobile.</small>
                        </div>

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Autoplay Speed (ms)</label>
                            <input type="number" name="slider_autoplay_speed" class="form-control" value="{{ $settings['slider_autoplay_speed'] ?? '5000' }}" placeholder="5000" min="1000" max="20000" step="500" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Time between slides (1000 = 1s).</small>
                        </div>

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Transition Effect</label>
                            <select name="slider_effect" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="fade" {{ ($settings['slider_effect'] ?? 'fade') == 'fade' ? 'selected' : '' }}>Fade (Cinematic)</option>
                                <option value="slide" {{ ($settings['slider_effect'] ?? 'fade') == 'slide' ? 'selected' : '' }}>Slide (Classic)</option>
                                <option value="creative" {{ ($settings['slider_effect'] ?? 'fade') == 'creative' ? 'selected' : '' }}>Creative (Parallax)</option>
                                <option value="cube" {{ ($settings['slider_effect'] ?? 'fade') == 'cube' ? 'selected' : '' }}>Cube (3D)</option>
                                <option value="coverflow" {{ ($settings['slider_effect'] ?? 'fade') == 'coverflow' ? 'selected' : '' }}>Coverflow (3D Flow)</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-top: 16px;">
                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Overlay Style</label>
                            <select name="slider_overlay_style" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="gradient" {{ ($settings['slider_overlay_style'] ?? 'gradient') == 'gradient' ? 'selected' : '' }}>Gradient (Bottom-up)</option>
                                <option value="dark" {{ ($settings['slider_overlay_style'] ?? 'gradient') == 'dark' ? 'selected' : '' }}>Dark Tint</option>
                                <option value="glass" {{ ($settings['slider_overlay_style'] ?? 'gradient') == 'glass' ? 'selected' : '' }}>Glassmorphism</option>
                                <option value="none" {{ ($settings['slider_overlay_style'] ?? 'gradient') == 'none' ? 'selected' : '' }}>None (Image Only)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Overlay Opacity</label>
                            <input type="range" name="slider_overlay_opacity" min="0" max="100" value="{{ $settings['slider_overlay_opacity'] ?? '50' }}" oninput="document.getElementById('opacityVal').textContent = this.value + '%'" style="width: 100%; margin-top: 6px;">
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Current: <span id="opacityVal">{{ $settings['slider_overlay_opacity'] ?? '50' }}%</span></small>
                        </div>

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Navigation Style</label>
                            <select name="slider_nav_style" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="both" {{ ($settings['slider_nav_style'] ?? 'both') == 'both' ? 'selected' : '' }}>Arrows + Progress Bar</option>
                                <option value="arrows" {{ ($settings['slider_nav_style'] ?? 'both') == 'arrows' ? 'selected' : '' }}>Arrows Only</option>
                                <option value="dots" {{ ($settings['slider_nav_style'] ?? 'both') == 'dots' ? 'selected' : '' }}>Dots Only</option>
                                <option value="progress" {{ ($settings['slider_nav_style'] ?? 'both') == 'progress' ? 'selected' : '' }}>Progress Bar Only</option>
                                <option value="none" {{ ($settings['slider_nav_style'] ?? 'both') == 'none' ? 'selected' : '' }}>None (Auto Only)</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px;">
                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px; color: var(--info);">✨ Futuristic Text Appearance</label>
                            <select name="slider_text_style" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="modern" {{ ($settings['slider_text_style'] ?? 'modern') == 'modern' ? 'selected' : '' }}>Modern Clean (Default)</option>
                                <option value="futuristic_glass" {{ ($settings['slider_text_style'] ?? 'modern') == 'futuristic_glass' ? 'selected' : '' }}>Futuristic Glassmorphism (Tech Panel)</option>
                                <option value="cyber_neon" {{ ($settings['slider_text_style'] ?? 'modern') == 'cyber_neon' ? 'selected' : '' }}>Cyber Neon (Glowing Tech)</option>
                                <option value="holographic" {{ ($settings['slider_text_style'] ?? 'modern') == 'holographic' ? 'selected' : '' }}>Holographic Minimal</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px; color: var(--info);">🚀 Text Animation</label>
                            <select name="slider_text_animation" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="fade_up" {{ ($settings['slider_text_animation'] ?? 'fade_up') == 'fade_up' ? 'selected' : '' }}>Fade Up (Smooth)</option>
                                <option value="tech_reveal" {{ ($settings['slider_text_animation'] ?? 'fade_up') == 'tech_reveal' ? 'selected' : '' }}>Tech Reveal (Data stream)</option>
                                <option value="glitch" {{ ($settings['slider_text_animation'] ?? 'fade_up') == 'glitch' ? 'selected' : '' }}>Glitch Effect</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px;">
                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Ken Burns Effect (Zoom)</label>
                            <select name="slider_kenburns" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="1" {{ ($settings['slider_kenburns'] ?? '1') == '1' ? 'selected' : '' }}>Enabled — Slow zoom animation</option>
                                <option value="0" {{ ($settings['slider_kenburns'] ?? '1') == '0' ? 'selected' : '' }}>Disabled — Static images</option>
                            </select>
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Cinematic slow zoom on each slide for a premium feel.</small>
                        </div>

                        <div class="form-group">
                            <label style="display:block; margin-bottom: 8px;">Announcement Bar Text</label>
                            <input type="text" name="announcement_text" class="form-control" value="{{ $settings['announcement_text'] ?? 'Bangladesh\'s Most Trusted E-Commerce Brand' }}" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>
                    </div>
                </div>

                {{-- PER-SLIDE SETTINGS --}}
                <div style="display: grid; grid-template-columns: 1fr; gap: 16px;">
                    @for($i = 1; $i <= 3; $i++)
                    <div style="background: rgba(255,255,255,0.02); padding: 20px; border-radius: 12px; border: 1px solid var(--border-color); transition: border-color 0.3s ease;" 
                         onmouseover="this.style.borderColor='var(--accent-primary)'" onmouseout="this.style.borderColor='var(--border-color)'">
                        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 16px;">
                            <span style="background: var(--accent-gradient); width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 0.9rem; color: white;">{{ $i }}</span>
                            <h4 style="color: var(--text-primary); margin: 0;">Slide {{ $i }}</h4>
                            @if(isset($settings["slider_{$i}_image"]) && $settings["slider_{$i}_image"])
                                <span style="font-size: 0.75rem; padding: 2px 10px; background: rgba(16,185,129,0.15); color: #10b981; border-radius: 20px; font-weight: 600;">Active</span>
                            @else
                                <span style="font-size: 0.75rem; padding: 2px 10px; background: rgba(239,68,68,0.15); color: #ef4444; border-radius: 20px; font-weight: 600;">Empty</span>
                            @endif
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">
                            {{-- Image --}}
                            <div class="form-group">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Image</label>
                                @if(isset($settings["slider_{$i}_image"]) && $settings["slider_{$i}_image"])
                                    <div style="margin-bottom: 10px; border-radius: 8px; overflow: hidden; border: 1px solid var(--border-color);">
                                        <img src="{{ asset('uploads/' . $settings["slider_{$i}_image"]) }}" alt="Slide {{ $i }}" style="height: 80px; width: 100%; object-fit: cover; display: block;">
                                    </div>
                                @endif
                                <input type="file" name="slider_{{ $i }}_image" class="form-control" style="width: 100%; padding: 8px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-size: 0.85rem;">
                            </div>

                            {{-- Link --}}
                            <div class="form-group">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Link URL</label>
                                <input type="text" name="slider_{{ $i }}_link" class="form-control" value="{{ $settings["slider_{$i}_link"] ?? '' }}" placeholder="/shop or https://..." style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            </div>

                            {{-- Text Position --}}
                            <div class="form-group">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Text Position</label>
                                <select name="slider_{{ $i }}_text_position" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                    <option value="center" {{ ($settings["slider_{$i}_text_position"] ?? 'center') == 'center' ? 'selected' : '' }}>Center</option>
                                    <option value="left" {{ ($settings["slider_{$i}_text_position"] ?? 'center') == 'left' ? 'selected' : '' }}>Left</option>
                                    <option value="right" {{ ($settings["slider_{$i}_text_position"] ?? 'center') == 'right' ? 'selected' : '' }}>Right</option>
                                    <option value="bottom-left" {{ ($settings["slider_{$i}_text_position"] ?? 'center') == 'bottom-left' ? 'selected' : '' }}>Bottom Left</option>
                                    <option value="bottom-center" {{ ($settings["slider_{$i}_text_position"] ?? 'center') == 'bottom-center' ? 'selected' : '' }}>Bottom Center</option>
                                </select>
                            </div>

                            {{-- Badge --}}
                            <div class="form-group">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Badge Text</label>
                                <input type="text" name="slider_{{ $i }}_badge" class="form-control" value="{{ $settings["slider_{$i}_badge"] ?? '' }}" placeholder="e.g. 🔥 Hot Deal, ✨ New" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <small style="color: var(--text-muted); display:block; margin-top: 4px;">Small tag above headline.</small>
                            </div>

                            {{-- Headline --}}
                            <div class="form-group">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Headline</label>
                                <input type="text" name="slider_{{ $i }}_headline" class="form-control" value="{{ $settings["slider_{$i}_headline"] ?? '' }}" placeholder="Main Headline" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            </div>

                            {{-- Button Text --}}
                            <div class="form-group">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Button Text</label>
                                <input type="text" name="slider_{{ $i }}_button_text" class="form-control" value="{{ $settings["slider_{$i}_button_text"] ?? '' }}" placeholder="Shop Now" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            </div>

                            {{-- Description --}}
                            <div class="form-group" style="grid-column: span 3;">
                                <label style="display:block; margin-bottom: 8px; font-weight: 600;">Description</label>
                                <textarea name="slider_{{ $i }}_description" class="form-control" rows="2" placeholder="Sub-headline or description..." style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">{{ $settings["slider_{$i}_description"] ?? '' }}</textarea>
                            </div>
                        </div>
                    </div>
                    @endfor
                </div>
            </div>
            @endif

            @if($tab == 'contact')
            {{-- CONTACT INFO & SOCIAL MEDIA LINKS --}}
            @php
                $socialPlatforms = \App\Support\SocialHelper::platforms();
                $activeSocialCount = count(\App\Support\SocialHelper::activeLinks($settings ?? []));
            @endphp
            <div style="grid-column: span 2;">
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">📞 Contact Info</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 30px;">
                    <div class="form-group">
                        <label for="contact_email" style="display:block; margin-bottom: 8px;">Contact Email</label>
                        <input type="email" name="contact_email" id="contact_email" class="form-control" value="{{ $settings['contact_email'] ?? '' }}" placeholder="support@nawarika.store" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                    </div>
                    <div class="form-group">
                        <label for="contact_phone" style="display:block; margin-bottom: 8px;">Contact Phone</label>
                        <input type="text" name="contact_phone" id="contact_phone" class="form-control" value="{{ $settings['contact_phone'] ?? '' }}" placeholder="+880 1234 567890" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px;">
                    </div>
                </div>

                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-bottom: 16px;">
                    <div>
                        <h3 style="margin: 0;">🌐 Social Media Links</h3>
                        <p style="margin: 4px 0 0; font-size: 0.82rem; color: var(--text-muted);">
                            Leave any platform blank to hide it. Active links appear automatically in the storefront <strong>Footer</strong>, <strong>Mobile Menu</strong>, <strong>Contact Us page</strong>, and <strong>Google SEO schema (sameAs)</strong>.
                        </p>
                    </div>
                    <span style="padding: 5px 12px; border-radius: 999px; font-size: 0.76rem; font-weight: 800; background: rgba(16,185,129,0.14); color: #10b981; border: 1px solid rgba(16,185,129,0.35);">
                        {{ $activeSocialCount }} Active {{ $activeSocialCount === 1 ? 'Link' : 'Links' }}
                    </span>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
                    @foreach($socialPlatforms as $socialKey => $meta)
                        @php
                            $val = $settings[$socialKey] ?? '';
                        @endphp
                        <div class="form-group" style="background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: 12px; padding: 14px;">
                            <label for="{{ $socialKey }}" style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom: 8px; font-weight: 700; font-size: 0.88rem; color: var(--text-primary);">
                                <span style="display:inline-flex; align-items:center; gap:8px;">
                                    <span style="width: 24px; height: 24px; border-radius: 7px; background: {{ $meta['hover_bg'] }}; color: #fff; display:inline-flex; align-items:center; justify-content:center; font-size: 0.72rem; font-weight: 800; flex-shrink:0;">
                                        {{ strtoupper(substr($meta['label'], 0, 1)) }}
                                    </span>
                                    <span>{{ $meta['label'] }}</span>
                                </span>
                                @if(!empty($val))
                                    <a href="{{ \App\Support\SocialHelper::sanitizeUrl($val) }}" target="_blank" rel="noopener noreferrer" style="font-size: 0.72rem; font-weight: 600; color: var(--accent-primary); text-decoration: none;">Open ↗</a>
                                @endif
                            </label>
                            <input type="text"
                                   name="{{ $socialKey }}"
                                   id="{{ $socialKey }}"
                                   class="form-control"
                                   value="{{ $val }}"
                                   placeholder="{{ $meta['placeholder'] }}"
                                   style="width: 100%; padding: 10px 12px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 8px; font-size: 0.86rem;">
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            @if($tab == 'chat')
            {{-- FLOATING WHATSAPP & MESSENGER CHAT SETTINGS --}}
            @php
                $chatEnabled = ($settings['floating_chat_enabled'] ?? '1') == '1';
                $chatDisplayMode = $settings['floating_chat_display_mode'] ?? 'icon_and_text';
                $chatLayout = $settings['floating_chat_layout'] ?? 'stacked';
                $chatSize = $settings['floating_chat_size'] ?? 'medium';
                $chatShape = $settings['floating_chat_shape'] ?? 'pill';
                $chatAnimation = $settings['floating_chat_animation'] ?? 'pulse';
                $chatVisibility = $settings['floating_chat_visibility'] ?? 'all';
                $chatHideMobileLabels = ($settings['floating_chat_hide_mobile_labels'] ?? '0') == '1';
                $chatBottomOffset = $settings['floating_chat_bottom_offset'] ?? '24';
                $chatRightOffset = $settings['floating_chat_right_offset'] ?? '24';
                $chatGap = $settings['floating_chat_gap'] ?? '10';
                $chatLauncherLabel = $settings['floating_chat_launcher_label'] ?? 'Chat with Us';
                $chatLauncherColor = $settings['floating_chat_launcher_color'] ?? '#10b981';

                $waEnabled = ($settings['whatsapp_enabled'] ?? '1') == '1';
                $waNumber = $settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '');
                $waLabel = $settings['whatsapp_label'] ?? 'Chat in WhatsApp';
                $waMessage = $settings['whatsapp_prefill_message'] ?? 'Hello! I would like to know more about {page_title} ({page_url})';
                $waBg = $settings['whatsapp_bg_color'] ?? '#25D366';
                $waText = $settings['whatsapp_text_color'] ?? '#ffffff';

                $msgEnabled = ($settings['messenger_enabled'] ?? '1') == '1';
                $msgUsername = $settings['messenger_username'] ?? '';
                $msgLabel = $settings['messenger_label'] ?? 'Messenger';
                $msgBg = $settings['messenger_bg_color'] ?? '#0084FF';
                $msgText = $settings['messenger_text_color'] ?? '#ffffff';
            @endphp
            <div style="grid-column: span 2;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-bottom: 20px;">
                    <div>
                        <h3 style="margin: 0;">💬 Floating WhatsApp & Messenger Chat Buttons</h3>
                        <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.85rem;">
                            Configure bottom-right floating chat buttons, display style (icon, text, or both), colors, spacing, and visibility.
                        </p>
                    </div>
                    <label style="display: flex; align-items: center; gap: 10px; background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.35); padding: 8px 14px; border-radius: 999px; cursor: pointer;">
                        <input type="hidden" name="floating_chat_enabled" value="0">
                        <input type="checkbox" id="floating_chat_enabled" name="floating_chat_enabled" value="1" {{ $chatEnabled ? 'checked' : '' }} onchange="updateChatPreview()" style="width: 18px; height: 18px; accent-color: #10b981;">
                        <span style="font-weight: 700; font-size: 0.88rem; color: #34d399;">Widget Enabled</span>
                    </label>
                </div>

                {{-- LIVE PREVIEW STAGE --}}
                <div style="background: rgba(15, 23, 42, 0.7); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px 20px; margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <strong style="font-size: 0.9rem; color: #cbd5e1;">👁️ Live Bottom-Right Preview</strong>
                        <span style="font-size: 0.78rem; color: var(--text-muted);">Updates instantly as you change settings below</span>
                    </div>
                    <div style="position: relative; height: 165px; background: linear-gradient(135deg, rgba(255,255,255,0.03), rgba(255,255,255,0.01)); border: 1px dashed var(--border-color); border-radius: 10px; overflow: hidden;">
                        <div style="position: absolute; top: 12px; left: 14px; font-size: 0.75rem; color: var(--text-muted);">Storefront Viewport Preview</div>
                        <div id="chatLivePreviewBox" style="position: absolute; bottom: 18px; right: 18px; display: flex; flex-direction: column; align-items: flex-end; gap: 10px;">
                            <div id="previewMessengerBtn" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 999px; background: {{ $msgBg }}; color: {{ $msgText }}; font-weight: 600; font-size: 0.88rem; box-shadow: 0 6px 18px rgba(0,0,0,0.3);">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.477 2 2 6.145 2 11.243c0 2.912 1.454 5.512 3.728 7.21V22l3.405-1.869c.907.251 1.867.386 2.867.386 5.523 0 10-4.145 10-9.274S17.523 2 12 2zm1.005 12.444l-2.548-2.719-4.97 2.719 5.467-5.802 2.61 2.719 4.908-2.719-5.467 5.802z"/></svg>
                                <span id="previewMsgText">{{ $msgLabel }}</span>
                            </div>
                            <div id="previewWhatsappBtn" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 999px; background: {{ $waBg }}; color: {{ $waText }}; font-weight: 600; font-size: 0.88rem; box-shadow: 0 6px 18px rgba(0,0,0,0.3);">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm5.813 14.125c-.25.703-1.438 1.344-1.984 1.422-.516.078-1.172.109-1.891-.125-.438-.141-1-.328-1.719-.641-3.016-1.297-4.984-4.344-5.141-4.547-.141-.203-1.234-1.641-1.234-3.125s.781-2.219 1.063-2.516c.266-.297.594-.375.797-.375h.563c.188 0 .438-.078.688.516.25.609.859 2.094.938 2.25.078.156.125.344.016.547-.094.203-.141.328-.297.516-.156.172-.313.391-.453.516-.156.156-.313.313-.141.625.188.297.813 1.344 1.75 2.172 1.203 1.078 2.219 1.406 2.516 1.563.313.156.484.125.672-.078.188-.219.797-.922 1.016-1.25.203-.313.422-.266.703-.156.297.109 1.844.875 2.156 1.031.313.156.516.234.594.359.078.141.078.797-.172 1.5z"/></svg>
                                <span id="previewWaText">{{ $waLabel }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- CHANNEL CARDS: WHATSAPP & MESSENGER --}}
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 24px;">
                    {{-- WHATSAPP CONFIG --}}
                    <div style="background: rgba(37, 211, 102, 0.06); border: 1px solid rgba(37, 211, 102, 0.28); border-radius: 12px; padding: 20px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px;">
                            <h4 style="margin: 0; color: #4ade80; display: flex; align-items: center; gap: 8px;">
                                <span>🟢</span> WhatsApp Button
                            </h4>
                            <label style="display: flex; align-items: center; gap: 6px; font-size: 0.82rem; color: #cbd5e1; cursor: pointer;">
                                <input type="hidden" name="whatsapp_enabled" value="0">
                                <input type="checkbox" id="whatsapp_enabled" name="whatsapp_enabled" value="1" {{ $waEnabled ? 'checked' : '' }} onchange="updateChatPreview()" style="accent-color: #25D366;">
                                Show WhatsApp
                            </label>
                        </div>

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label for="whatsapp_number" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">WhatsApp Number (with country code)</label>
                            <input type="text" name="whatsapp_number" id="whatsapp_number" class="form-control" value="{{ $waNumber }}" placeholder="e.g. 8801884031111" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Enter digits with country code (BD <code>01...</code> auto-converts to <code>8801...</code>).</small>
                        </div>

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label for="whatsapp_label" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Button Text</label>
                            <input type="text" name="whatsapp_label" id="whatsapp_label" class="form-control" value="{{ $waLabel }}" oninput="updateChatPreview()" placeholder="Chat in WhatsApp" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label for="whatsapp_prefill_message" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Pre-filled Message (Optional)</label>
                            <textarea name="whatsapp_prefill_message" id="whatsapp_prefill_message" rows="2" class="form-control" placeholder="Hello! I have a question about {page_title}" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">{{ $waMessage }}</textarea>
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Supports <code>{page_title}</code> and <code>{page_url}</code> placeholders.</small>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                            <div class="form-group">
                                <label for="whatsapp_bg_color" style="display:block; margin-bottom: 6px; font-size: 0.82rem;">Background Color</label>
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <input type="color" id="whatsapp_bg_picker" value="{{ $waBg }}" oninput="document.getElementById('whatsapp_bg_color').value = this.value; updateChatPreview();" style="width: 42px; height: 38px; border: none; background: transparent; cursor: pointer;">
                                    <input type="text" name="whatsapp_bg_color" id="whatsapp_bg_color" class="form-control" value="{{ $waBg }}" oninput="document.getElementById('whatsapp_bg_picker').value = this.value; updateChatPreview();" style="width: 100%; padding: 8px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace;">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="whatsapp_text_color" style="display:block; margin-bottom: 6px; font-size: 0.82rem;">Text & Icon Color</label>
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <input type="color" id="whatsapp_text_picker" value="{{ $waText }}" oninput="document.getElementById('whatsapp_text_color').value = this.value; updateChatPreview();" style="width: 42px; height: 38px; border: none; background: transparent; cursor: pointer;">
                                    <input type="text" name="whatsapp_text_color" id="whatsapp_text_color" class="form-control" value="{{ $waText }}" oninput="document.getElementById('whatsapp_text_picker').value = this.value; updateChatPreview();" style="width: 100%; padding: 8px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace;">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- MESSENGER CONFIG --}}
                    <div style="background: rgba(0, 132, 255, 0.07); border: 1px solid rgba(0, 132, 255, 0.3); border-radius: 12px; padding: 20px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px;">
                            <h4 style="margin: 0; color: #60a5fa; display: flex; align-items: center; gap: 8px;">
                                <span>🔵</span> Messenger Button
                            </h4>
                            <label style="display: flex; align-items: center; gap: 6px; font-size: 0.82rem; color: #cbd5e1; cursor: pointer;">
                                <input type="hidden" name="messenger_enabled" value="0">
                                <input type="checkbox" id="messenger_enabled" name="messenger_enabled" value="1" {{ $msgEnabled ? 'checked' : '' }} onchange="updateChatPreview()" style="accent-color: #0084FF;">
                                Show Messenger
                            </label>
                        </div>

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label for="messenger_username" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Facebook Page Username / ID or m.me Link</label>
                            <input type="text" name="messenger_username" id="messenger_username" class="form-control" value="{{ $msgUsername }}" placeholder="e.g. nawarikastore or https://m.me/nawarikastore" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <small style="color: var(--text-muted); display:block; margin-top: 4px;">Enter your Facebook Page username (auto-links to <code>https://m.me/username</code>) or paste a full URL.</small>
                        </div>

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label for="messenger_label" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Button Text</label>
                            <input type="text" name="messenger_label" id="messenger_label" class="form-control" value="{{ $msgLabel }}" oninput="updateChatPreview()" placeholder="Messenger" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 30px;">
                            <div class="form-group">
                                <label for="messenger_bg_color" style="display:block; margin-bottom: 6px; font-size: 0.82rem;">Background Color</label>
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <input type="color" id="messenger_bg_picker" value="{{ $msgBg }}" oninput="document.getElementById('messenger_bg_color').value = this.value; updateChatPreview();" style="width: 42px; height: 38px; border: none; background: transparent; cursor: pointer;">
                                    <input type="text" name="messenger_bg_color" id="messenger_bg_color" class="form-control" value="{{ $msgBg }}" oninput="document.getElementById('messenger_bg_picker').value = this.value; updateChatPreview();" style="width: 100%; padding: 8px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace;">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="messenger_text_color" style="display:block; margin-bottom: 6px; font-size: 0.82rem;">Text & Icon Color</label>
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <input type="color" id="messenger_text_picker" value="{{ $msgText }}" oninput="document.getElementById('messenger_text_color').value = this.value; updateChatPreview();" style="width: 42px; height: 38px; border: none; background: transparent; cursor: pointer;">
                                    <input type="text" name="messenger_text_color" id="messenger_text_color" class="form-control" value="{{ $msgText }}" oninput="document.getElementById('messenger_text_picker').value = this.value; updateChatPreview();" style="width: 100%; padding: 8px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace;">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- APPEARANCE & LAYOUT CUSTOMIZATION --}}
                <div style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
                    <h4 style="margin: 0 0 16px; color: #fff;">🎨 Appearance, Layout & Positioning</h4>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px;">
                        <div class="form-group">
                            <label for="floating_chat_display_mode" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Button Display Mode</label>
                            <select name="floating_chat_display_mode" id="floating_chat_display_mode" class="form-control" onchange="updateChatPreview()" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="icon_and_text" {{ $chatDisplayMode === 'icon_and_text' ? 'selected' : '' }}>Icon + Text</option>
                                <option value="icon_only" {{ $chatDisplayMode === 'icon_only' ? 'selected' : '' }}>Icon Only (Compact)</option>
                                <option value="text_only" {{ $chatDisplayMode === 'text_only' ? 'selected' : '' }}>Text Only</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_layout" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Layout Mode</label>
                            <select name="floating_chat_layout" id="floating_chat_layout" class="form-control" onchange="updateChatPreview()" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="stacked" {{ $chatLayout === 'stacked' ? 'selected' : '' }}>Stacked (Vertical)</option>
                                <option value="side_by_side" {{ $chatLayout === 'side_by_side' ? 'selected' : '' }}>Side by Side (Row)</option>
                                <option value="launcher" {{ $chatLayout === 'launcher' ? 'selected' : '' }}>Expandable Chat Bubble</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_size" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Button Size</label>
                            <select name="floating_chat_size" id="floating_chat_size" class="form-control" onchange="updateChatPreview()" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="small" {{ $chatSize === 'small' ? 'selected' : '' }}>Small</option>
                                <option value="medium" {{ $chatSize === 'medium' ? 'selected' : '' }}>Medium (Default)</option>
                                <option value="large" {{ $chatSize === 'large' ? 'selected' : '' }}>Large</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_shape" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Corner Shape</label>
                            <select name="floating_chat_shape" id="floating_chat_shape" class="form-control" onchange="updateChatPreview()" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="pill" {{ $chatShape === 'pill' ? 'selected' : '' }}>Pill / Circle</option>
                                <option value="rounded" {{ $chatShape === 'rounded' ? 'selected' : '' }}>Rounded Box (12px)</option>
                                <option value="square" {{ $chatShape === 'square' ? 'selected' : '' }}>Sharp / Square (4px)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_animation" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Attention Animation</label>
                            <select name="floating_chat_animation" id="floating_chat_animation" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="pulse" {{ $chatAnimation === 'pulse' ? 'selected' : '' }}>Soft Pulse Glow</option>
                                <option value="float" {{ $chatAnimation === 'float' ? 'selected' : '' }}>Gentle Floating</option>
                                <option value="none" {{ $chatAnimation === 'none' ? 'selected' : '' }}>None (Static)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_visibility" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Device Visibility</label>
                            <select name="floating_chat_visibility" id="floating_chat_visibility" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                                <option value="all" {{ $chatVisibility === 'all' ? 'selected' : '' }}>Desktop & Mobile</option>
                                <option value="desktop_only" {{ $chatVisibility === 'desktop_only' ? 'selected' : '' }}>Desktop Only</option>
                                <option value="mobile_only" {{ $chatVisibility === 'mobile_only' ? 'selected' : '' }}>Mobile Only</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_bottom_offset" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Bottom Offset (px)</label>
                            <input type="number" name="floating_chat_bottom_offset" id="floating_chat_bottom_offset" min="8" max="200" value="{{ $chatBottomOffset }}" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_right_offset" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Right Offset (px)</label>
                            <input type="number" name="floating_chat_right_offset" id="floating_chat_right_offset" min="8" max="200" value="{{ $chatRightOffset }}" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_gap" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Gap Between Buttons (px)</label>
                            <input type="number" name="floating_chat_gap" id="floating_chat_gap" min="4" max="32" value="{{ $chatGap }}" oninput="updateChatPreview()" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_launcher_label" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Expandable Bubble Label</label>
                            <input type="text" name="floating_chat_launcher_label" id="floating_chat_launcher_label" value="{{ $chatLauncherLabel }}" class="form-control" placeholder="Chat with Us" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        </div>

                        <div class="form-group">
                            <label for="floating_chat_launcher_color" style="display:block; margin-bottom: 6px; font-size: 0.85rem;">Expandable Bubble Color</label>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <input type="color" id="launcher_color_picker" value="{{ $chatLauncherColor }}" oninput="document.getElementById('floating_chat_launcher_color').value = this.value;" style="width: 42px; height: 38px; border: none; background: transparent; cursor: pointer;">
                                <input type="text" name="floating_chat_launcher_color" id="floating_chat_launcher_color" value="{{ $chatLauncherColor }}" oninput="document.getElementById('launcher_color_picker').value = this.value;" class="form-control" style="width: 100%; padding: 8px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace;">
                            </div>
                        </div>

                        <div class="form-group" style="display: flex; align-items: flex-end; padding-bottom: 8px;">
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem; color: #cbd5e1;">
                                <input type="hidden" name="floating_chat_hide_mobile_labels" value="0">
                                <input type="checkbox" name="floating_chat_hide_mobile_labels" value="1" {{ $chatHideMobileLabels ? 'checked' : '' }} style="width: 16px; height: 16px; accent-color: var(--accent-primary);">
                                Auto-switch to Icon Only on mobile
                            </label>
                        </div>
                    </div>
                </div>

                {{-- DIRECT BUY VIA WHATSAPP / MESSENGER BUTTONS ON PRODUCT & COMBO PAGES --}}
                @php
                    $buyWaEnabled = ($settings['buy_via_whatsapp_enabled'] ?? '1') === '1';
                    $buyWaLabel = $settings['buy_via_whatsapp_label'] ?? 'Buy via WhatsApp';
                    $buyWaMessage = $settings['buy_via_whatsapp_message'] ?? "Assalamu Alaikum! I want to order:\nProduct: {product_name}\nQty: {qty}\nTotal: ৳{total}\nLink: {product_url}";
                    $buyMsgEnabled = ($settings['buy_via_messenger_enabled'] ?? '1') === '1';
                    $buyMsgLabel = $settings['buy_via_messenger_label'] ?? 'Buy via Messenger';
                @endphp
                <div style="background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 12px; padding: 20px;">
                    <div style="margin-bottom: 14px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                        <h4 style="margin: 0; color: #6ee7b7;">🛍️ Product & Combo "Buy via WhatsApp / Messenger" Buttons</h4>
                        <small style="color: var(--text-muted);">Show direct order buttons right below the Buy button on every product page and custom combo page. Uses your WhatsApp Number & Messenger Username above.</small>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px;">
                        <div style="background: rgba(37, 211, 102, 0.06); border: 1px solid rgba(37, 211, 102, 0.25); border-radius: 10px; padding: 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                                <strong style="color: #4ade80;">🟢 Buy via WhatsApp</strong>
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; cursor: pointer;">
                                    <input type="hidden" name="buy_via_whatsapp_enabled" value="0">
                                    <input type="checkbox" name="buy_via_whatsapp_enabled" value="1" {{ $buyWaEnabled ? 'checked' : '' }} style="width: 16px; height: 16px; accent-color: #25D366;">
                                    Turn ON
                                </label>
                            </div>
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label for="buy_via_whatsapp_label" style="display:block; margin-bottom: 5px; font-size: 0.82rem;">Button Text</label>
                                <input type="text" name="buy_via_whatsapp_label" id="buy_via_whatsapp_label" class="form-control" value="{{ $buyWaLabel }}" placeholder="Buy via WhatsApp" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="buy_via_whatsapp_message" style="display:block; margin-bottom: 5px; font-size: 0.82rem;">Order Message Template</label>
                                <textarea name="buy_via_whatsapp_message" id="buy_via_whatsapp_message" rows="3" class="form-control" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-size: 0.82rem;">{{ $buyWaMessage }}</textarea>
                                <small style="color: var(--text-muted); display:block; margin-top: 4px;">Placeholders: <code>{product_name}</code>, <code>{price}</code>, <code>{qty}</code>, <code>{total}</code>, <code>{product_url}</code></small>
                            </div>
                        </div>

                        <div style="background: rgba(0, 132, 255, 0.06); border: 1px solid rgba(0, 132, 255, 0.25); border-radius: 10px; padding: 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                                <strong style="color: #60a5fa;">🔵 Buy via Messenger</strong>
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; cursor: pointer;">
                                    <input type="hidden" name="buy_via_messenger_enabled" value="0">
                                    <input type="checkbox" name="buy_via_messenger_enabled" value="1" {{ $buyMsgEnabled ? 'checked' : '' }} style="width: 16px; height: 16px; accent-color: #0084FF;">
                                    Turn ON
                                </label>
                            </div>
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label for="buy_via_messenger_label" style="display:block; margin-bottom: 5px; font-size: 0.82rem;">Button Text</label>
                                <input type="text" name="buy_via_messenger_label" id="buy_via_messenger_label" class="form-control" value="{{ $buyMsgLabel }}" placeholder="Buy via Messenger" style="width: 100%; padding: 9px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            </div>
                            <small style="color: var(--text-muted); display:block; line-height: 1.5;">
                                Opens your Facebook Page Messenger (<code>m.me</code>) with the product order summary pre-filled &amp; auto-copied to clipboard for instant paste on mobile.
                            </small>
                        </div>
                    </div>
                </div>

                <script>
                    function updateChatPreview() {
                        const box = document.getElementById('chatLivePreviewBox');
                        const waBtn = document.getElementById('previewWhatsappBtn');
                        const msgBtn = document.getElementById('previewMessengerBtn');
                        const waTextEl = document.getElementById('previewWaText');
                        const msgTextEl = document.getElementById('previewMsgText');
                        if (!box || !waBtn || !msgBtn) return;

                        const enabled = document.getElementById('floating_chat_enabled')?.checked ?? true;
                        const waOn = document.getElementById('whatsapp_enabled')?.checked ?? true;
                        const msgOn = document.getElementById('messenger_enabled')?.checked ?? true;
                        const mode = document.getElementById('floating_chat_display_mode')?.value || 'icon_and_text';
                        const layout = document.getElementById('floating_chat_layout')?.value || 'stacked';
                        const size = document.getElementById('floating_chat_size')?.value || 'medium';
                        const shape = document.getElementById('floating_chat_shape')?.value || 'pill';
                        const gap = parseInt(document.getElementById('floating_chat_gap')?.value || '10', 10);

                        box.style.opacity = enabled ? '1' : '0.35';
                        box.style.flexDirection = (layout === 'side_by_side') ? 'row' : 'column';
                        box.style.alignItems = (layout === 'side_by_side') ? 'center' : 'flex-end';
                        box.style.gap = gap + 'px';

                        waBtn.style.display = waOn ? 'inline-flex' : 'none';
                        msgBtn.style.display = msgOn ? 'inline-flex' : 'none';

                        waBtn.style.background = document.getElementById('whatsapp_bg_color')?.value || '#25D366';
                        waBtn.style.color = document.getElementById('whatsapp_text_color')?.value || '#ffffff';
                        msgBtn.style.background = document.getElementById('messenger_bg_color')?.value || '#0084FF';
                        msgBtn.style.color = document.getElementById('messenger_text_color')?.value || '#ffffff';

                        waTextEl.textContent = document.getElementById('whatsapp_label')?.value || 'Chat in WhatsApp';
                        msgTextEl.textContent = document.getElementById('messenger_label')?.value || 'Messenger';

                        const radius = shape === 'pill' ? '999px' : (shape === 'rounded' ? '12px' : '4px');
                        const pad = mode === 'icon_only'
                            ? (size === 'small' ? '9px' : (size === 'large' ? '14px' : '11px'))
                            : (size === 'small' ? '7px 12px' : (size === 'large' ? '12px 20px' : '10px 16px'));
                        const fontSize = size === 'small' ? '0.78rem' : (size === 'large' ? '0.96rem' : '0.88rem');

                        [waBtn, msgBtn].forEach(btn => {
                            const svg = btn.querySelector('svg');
                            const span = btn.querySelector('span');
                            if (svg) svg.style.display = (mode === 'text_only') ? 'none' : 'block';
                            if (span) span.style.display = (mode === 'icon_only') ? 'none' : 'inline';
                            btn.style.borderRadius = radius;
                            btn.style.padding = pad;
                            btn.style.fontSize = fontSize;
                        });
                    }
                    document.addEventListener('DOMContentLoaded', updateChatPreview);
                </script>
            </div>
            @endif

            @if($tab == 'checkout')
            {{-- CHECKOUT SETTINGS --}}
            <div style="grid-column: span 2;">
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">Checkout Settings</h3>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="cod_banner_title" style="display:block; margin-bottom: 8px;">COD Banner Title</label>
                    <input type="text" name="cod_banner_title" id="cod_banner_title" class="form-control" value="{{ $settings['cod_banner_title'] ?? 'Cash on Delivery' }}" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="cod_banner_text" style="display:block; margin-bottom: 8px;">COD Banner Text</label>
                    <textarea name="cod_banner_text" id="cod_banner_text" class="form-control" rows="2" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">{{ $settings['cod_banner_text'] ?? 'Pay when you receive your order. No online payment hassle — just shop, checkout, and pay at your doorstep.' }}</textarea>
                </div>
                
                <div class="form-group">
                    <label for="checkout_warning_text" style="display:block; margin-bottom: 8px;">Checkout Warning Text</label>
                    <textarea name="checkout_warning_text" id="checkout_warning_text" class="form-control" placeholder="e.g. Please double check your phone number..." style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; min-height: 80px;">{{ $settings['checkout_warning_text'] ?? '' }}</textarea>
                    <small style="color: var(--text-muted); display:block; margin-top: 4px;">This text will appear as a warning box at the top of the checkout form.</small>
                </div>
            </div>
            @endif

            @if($tab == 'tracking')
            {{-- TRACKING AND API --}}
            <div style="grid-column: span 2;">
                <h3 style="margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">Tracking & Integrations</h3>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label for="fb_pixel_id" style="display:block; margin-bottom: 8px;">Facebook Pixel ID</label>
                        <input type="text" name="fb_pixel_id" id="fb_pixel_id" class="form-control" value="{{ $settings['fb_pixel_id'] ?? '' }}" placeholder="e.g., 123456789012345" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>

                    <div class="form-group">
                        <label for="gtm_id" style="display:block; margin-bottom: 8px;">Google Tag Manager ID</label>
                        <input type="text" name="gtm_id" id="gtm_id" class="form-control" value="{{ $settings['gtm_id'] ?? '' }}" placeholder="e.g., GTM-XXXXXXX" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>

                    <div class="form-group">
                        <label for="ga4_measurement_id" style="display:block; margin-bottom: 8px;">Google Analytics 4 (GA4) Measurement ID</label>
                        <input type="text" name="ga4_measurement_id" id="ga4_measurement_id" class="form-control" value="{{ $settings['ga4_measurement_id'] ?? '' }}" placeholder="e.g., G-XXXXXXXXXX" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        <small style="color: var(--text-muted); display:block; margin-top: 4px;">Auto-tracks <code>view_item</code>, <code>add_to_cart</code>, <code>begin_checkout</code>, and <code>purchase</code> (BDT).</small>
                    </div>

                    <div class="form-group">
                        <label for="google_ads_id" style="display:block; margin-bottom: 8px;">Google Ads Conversion ID (Optional)</label>
                        <input type="text" name="google_ads_id" id="google_ads_id" class="form-control" value="{{ $settings['google_ads_id'] ?? '' }}" placeholder="e.g., AW-123456789" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    </div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label for="google_ads_purchase_label" style="display:block; margin-bottom: 8px;">Google Ads Purchase Conversion Label (Optional)</label>
                        <input type="text" name="google_ads_purchase_label" id="google_ads_purchase_label" class="form-control" value="{{ $settings['google_ads_purchase_label'] ?? '' }}" placeholder="e.g., AbC-DEfGhIjkLmNoPQ" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        <small style="color: var(--text-muted); display:block; margin-top: 4px;">Used with Google Ads Conversion ID to send deduplicated Purchase conversion value &amp; transaction ID on Order Confirmation.</small>
                    </div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label for="capi_token" style="display:block; margin-bottom: 8px;">Facebook Conversions API (CAPI) Token</label>
                        <input type="text" name="capi_token" id="capi_token" class="form-control" value="{{ $settings['capi_token'] ?? '' }}" placeholder="Long CAPI Token string..." style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        <small style="color: var(--text-muted); display:block; margin-top: 4px;">Generated from Meta Events Manager &rarr; Settings &rarr; Conversions API &rarr; Generate access token.</small>
                    </div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label for="capi_test_code" style="display:block; margin-bottom: 8px;">Meta CAPI Test Event Code (Optional)</label>
                        <input type="text" name="capi_test_code" id="capi_test_code" class="form-control" value="{{ $settings['capi_test_code'] ?? '' }}" placeholder="e.g., TEST12345" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                        <small style="color: var(--text-muted); display:block; margin-top: 4px;">Copy from Meta Events Manager &rarr; Test Events tab. Leave blank for live production events.</small>
                    </div>

                    {{-- META PURCHASE TRIGGER MODE (AD OPTIMIZATION) --}}
                    @php $purchaseMode = $settings['meta_purchase_trigger_mode'] ?? 'confirm_only'; @endphp
                    <div style="grid-column: span 2; padding: 16px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 10px;">
                        <label for="meta_purchase_trigger_mode" style="display:block; margin-bottom: 6px; font-weight: 700; color: #6ee7b7; font-size: 0.95rem;">
                            🚀 Meta <code>Purchase</code> Event Trigger Mode (Fixes Low Purchase Signal in Meta Ads)
                        </label>
                        <select name="meta_purchase_trigger_mode" id="meta_purchase_trigger_mode" class="form-control" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <option value="smart_checkout" {{ $purchaseMode === 'smart_checkout' ? 'selected' : '' }}>
                                ⭐ Smart Fraud-Safe Checkout (Recommended) — Fire Purchase immediately on Low/Medium/New-risk orders, hold only HIGH RISK orders until Confirm
                            </option>
                            <option value="all_checkout" {{ $purchaseMode === 'all_checkout' ? 'selected' : '' }}>
                                ⚡ All Checkout Orders — Fire Purchase immediately on every order (fastest Meta Learning Phase exit)
                            </option>
                            <option value="confirm_only" {{ $purchaseMode === 'confirm_only' ? 'selected' : '' }}>
                                🔒 Strict Admin Confirm Only — Hold Purchase until order is marked Confirm / Delivered (fewer Purchase signals for Meta Ads)
                            </option>
                        </select>
                        <small style="color: var(--text-muted); display:block; margin-top: 6px; line-height: 1.45;">
                            Meta Ads needs ~50 <code>Purchase</code> events/week to exit Learning Limited and target buyers instead of browsers. <strong>Smart Fraud-Safe Checkout</strong> sends real buyer Purchase signals instantly while still blocking high-risk fake orders (and courier cancel webhooks automatically fire <code>CancelOrder</code>).
                        </small>
                        @if($purchaseMode === 'confirm_only')
                            <div style="margin-top: 10px; padding: 10px 12px; border-radius: 8px; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(245, 158, 11, 0.45); color: #fde68a; font-size: 0.82rem; line-height: 1.45;">
                                ⚠️ <strong>Running Purchase-Only Ads?</strong> Currently your store is set to <strong>Strict Admin Confirm Only</strong>, which blocks Browser Pixel <code>Purchase</code> on checkout and delays CAPI Purchase until manual confirmation. Switch to <strong>Smart Fraud-Safe Checkout</strong> and click Save Settings to send maximum real-time Purchase data (Browser + CAPI deduplicated) to Meta!
                            </div>
                        @endif
                    </div>

                    {{-- META PIXEL & CAPI PURCHASE EMQ ANALYTICS DASHBOARD --}}
                    @if(!empty($metaDiagnostics))
                    @php $cov = $metaDiagnostics['coverage'] ?? []; @endphp
                    <div style="grid-column: span 2; padding: 18px; background: rgba(124, 58, 237, 0.06); border: 1px solid rgba(124, 58, 237, 0.3); border-radius: 10px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                            <div>
                                <strong style="color:#c4b5fd; font-size:0.98rem;">📊 Meta Purchase EMQ &amp; Signal Coverage Analytics</strong>
                                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">
                                    Based on last {{ (int) ($metaDiagnostics['sample_size'] ?? 0) }} orders • Purchase CAPI Sent:
                                    <strong style="color:#34d399;">{{ (int) ($metaDiagnostics['purchase_sent_count'] ?? 0) }}</strong>
                                    @if((int) ($metaDiagnostics['purchase_unsent_count'] ?? 0) > 0)
                                        • Unsent (Non-cancelled): <strong style="color:#fbbf24;">{{ (int) $metaDiagnostics['purchase_unsent_count'] }}</strong>
                                    @endif
                                </div>
                            </div>
                            <span style="font-size:0.74rem; padding:4px 10px; border-radius:999px; background:rgba(16,185,129,0.14); color:#6ee7b7; font-weight:700;">
                                Active Events: PageView • ViewContent • AddToCart • InitiateCheckout • AddPaymentInfo • Purchase • CancelOrder
                            </span>
                        </div>

                        @if(($metaDiagnostics['sample_size'] ?? 0) > 0)
                            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:10px; margin-bottom:14px;">
                                @foreach([
                                    ['key' => 'purchase_sent', 'label' => 'Purchase Sent'],
                                    ['key' => 'phone', 'label' => 'Phone (ph)'],
                                    ['key' => 'name', 'label' => 'Name (fn/ln)'],
                                    ['key' => 'city', 'label' => 'City/Div (ct/st)'],
                                    ['key' => 'fbp', 'label' => 'Browser ID (fbp)'],
                                    ['key' => 'fbc', 'label' => 'Ad Click ID (fbc)'],
                                    ['key' => 'external_id', 'label' => 'External ID'],
                                    ['key' => 'ip', 'label' => 'Real IP'],
                                    ['key' => 'user_agent', 'label' => 'User Agent'],
                                ] as $metric)
                                    @php
                                        $val = (int) ($cov[$metric['key']] ?? 0);
                                        $barColor = $val >= 80 ? '#10b981' : ($val >= 40 ? '#f59e0b' : '#ef4444');
                                    @endphp
                                    <div style="padding:10px; border-radius:8px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                                        <div style="display:flex; justify-content:space-between; font-size:0.75rem; margin-bottom:5px;">
                                            <span style="color:var(--text-secondary);">{{ $metric['label'] }}</span>
                                            <strong style="color:{{ $barColor }};">{{ $val }}%</strong>
                                        </div>
                                        <div style="height:5px; border-radius:999px; background:rgba(255,255,255,0.08); overflow:hidden;">
                                            <div style="height:100%; width:{{ $val }}%; background:{{ $barColor }};"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div style="font-size:0.82rem; color:var(--text-muted); margin-bottom:12px;">No orders recorded yet — EMQ coverage bars will populate automatically once orders come in.</div>
                        @endif

                        @php $recentCapiEvents = is_array($metaDiagnostics['recent_events'] ?? null) ? $metaDiagnostics['recent_events'] : []; @endphp
                        <details {{ !empty($recentCapiEvents) ? 'open' : '' }} style="margin-top:6px;">
                            <summary style="cursor:pointer; font-size:0.82rem; font-weight:700; color:#c4b5fd;">
                                📡 Live Recent CAPI Events ({{ count($recentCapiEvents) }})
                            </summary>
                            @if(!empty($recentCapiEvents))
                                <div style="overflow-x:auto; margin-top:10px;">
                                    <table style="width:100%; border-collapse:collapse; font-size:0.76rem;">
                                        <thead>
                                            <tr style="color:var(--text-muted); border-bottom:1px solid var(--border-color); text-align:left;">
                                                <th style="padding:6px 4px;">Time (BD)</th>
                                                <th style="padding:6px 4px;">Event</th>
                                                <th style="padding:6px 4px;">Value</th>
                                                <th style="padding:6px 4px;">EMQ Signals Sent</th>
                                                <th style="padding:6px 4px;">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach(array_slice($recentCapiEvents, 0, 12) as $ev)
                                                <tr style="border-bottom:1px solid rgba(255,255,255,0.04);">
                                                    <td style="padding:6px 4px; color:var(--text-muted); white-space:nowrap;">{{ $ev['sent_at'] ?? '' }}</td>
                                                    <td style="padding:6px 4px; font-weight:700;">
                                                        {{ $ev['event_name'] ?? '' }}
                                                        @if(!empty($ev['action_source']))
                                                            <span style="font-size:0.65rem; font-weight:700; padding:1px 5px; border-radius:4px; margin-left:4px; background:rgba(99,102,241,0.16); color:#c4b5fd; font-family:monospace;">{{ $ev['action_source'] }}</span>
                                                        @endif
                                                        @if(!empty($ev['event_id']))
                                                            <div style="font-size:0.68rem; color:var(--text-muted); font-family:monospace;">{{ Str::limit($ev['event_id'], 22) }}</div>
                                                        @endif
                                                    </td>
                                                    <td style="padding:6px 4px;">{{ isset($ev['value']) && $ev['value'] !== null ? '৳' . number_format((float) $ev['value'], 0) : '—' }}</td>
                                                    <td style="padding:6px 4px;">
                                                        <strong>{{ (int) ($ev['signal_count'] ?? 0) }}</strong>
                                                        <span style="color:var(--text-muted); font-family:monospace; font-size:0.69rem;">({{ implode(', ', $ev['signals'] ?? []) }})</span>
                                                    </td>
                                                    <td style="padding:6px 4px;">
                                                        @if(!empty($ev['ok']))
                                                            <span style="color:#34d399; font-weight:700;">✓ OK ({{ $ev['http_status'] ?? 200 }})</span>
                                                        @else
                                                            <span style="color:#f87171; font-weight:700;" title="{{ $ev['error'] ?? '' }}">✕ Failed ({{ $ev['http_status'] ?? 0 }})</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:8px;">No server CAPI events logged in cache yet. Browse your store or place a test order to see live event telemetry here.</div>
                            @endif
                        </details>
                    </div>
                    @endif

                    {{-- CAPI TEST CONNECTION BUTTON & RESULT --}}
                    <div style="grid-column: span 2; padding: 16px; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: 10px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <strong style="color: #93c5fd; font-size: 0.95rem;">⚡ Test Meta CAPI Real-time Connection</strong>
                                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.82rem;">
                                    Send an instant diagnostic test event to Meta Graph API to verify your Pixel ID and Access Token.
                                </p>
                            </div>
                            <button type="button" id="btnTestCapi" onclick="testCapiConnection()" class="btn btn-outline" style="background: rgba(59, 130, 246, 0.15); border-color: rgba(59, 130, 246, 0.4); color: #60a5fa; font-weight: 600; padding: 8px 18px; border-radius: 6px; cursor: pointer;">
                                <span id="capiSpinner" style="display:none;">⏳ </span><span id="capiBtnText">Test CAPI Now</span>
                            </button>
                        </div>
                        <div id="capiResultBox" style="display:none; margin-top: 14px; padding: 12px 16px; border-radius: 8px; font-size: 0.85rem;"></div>
                    </div>

                    {{-- FACEBOOK PRODUCT CATALOG FEED BOX --}}
                    <div style="grid-column: span 2; padding: 16px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 10px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <strong style="color: #6ee7b7; font-size: 0.95rem;">📦 Live Facebook Product Catalog Feed (XML)</strong>
                                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.82rem;">
                                    Use this URL in Meta Commerce Manager &rarr; Catalog &rarr; Data Sources to sync your products automatically and fix catalog mismatch warnings.
                                </p>
                            </div>
                            <button type="button" onclick="navigator.clipboard.writeText('{{ url('/facebook-catalog.xml') }}'); this.innerText='Copied!'; setTimeout(()=>this.innerText='Copy Feed URL', 2000)" class="btn btn-outline" style="background: rgba(16, 185, 129, 0.15); border-color: rgba(16, 185, 129, 0.4); color: #34d399; font-weight: 600; padding: 8px 18px; border-radius: 6px; cursor: pointer;">
                                Copy Feed URL
                            </button>
                        </div>
                        <div style="margin-top: 10px; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 6px; font-family: monospace; font-size: 0.85rem; color: #a7f3d0; word-break: break-all;">
                            {{ url('/facebook-catalog.xml') }}
                        </div>

                        <div class="form-group" style="margin-top: 14px; border-top: 1px solid rgba(16, 185, 129, 0.2); padding-top: 12px;">
                            <label for="catalog_base_product_id" style="display:block; margin-bottom: 6px; color: #a7f3d0; font-weight: 600;">
                                Facebook Catalog Base Product ID (Starting Serial)
                            </label>
                            <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                                <input type="text" name="catalog_base_product_id" id="catalog_base_product_id" class="form-control" 
                                       value="{{ $settings['catalog_base_product_id'] ?? '40109574718641534' }}" 
                                       style="max-width: 260px; padding: 8px 12px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: #34d399; font-weight: 700; font-family: monospace; border-radius: 8px;" 
                                       placeholder="e.g. 40109574718641534">
                                <span style="font-size: 0.82rem; color: var(--text-muted);">
                                    Products in feed auto-organize high-to-low from this serial (40109574718641534 down) based on Product Organizer.
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- GOOGLE MERCHANT CENTER PRODUCT FEED BOX --}}
                    <div style="grid-column: span 2; padding: 16px; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.28); border-radius: 10px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <strong style="color: #93c5fd; font-size: 0.95rem;">🛍️ Live Google Merchant Center Product Feed (XML)</strong>
                                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.82rem;">
                                    Paste this link into Google Merchant Center &rarr; Add product source &rarr; Add products from a file &rarr; Enter a link to your file. Includes BD shipping, sale price dates, gender, size, variant groups, and <code>identifier_exists=no</code>.
                                </p>
                            </div>
                            <button type="button" onclick="navigator.clipboard.writeText('{{ url('/google-merchant-feed.xml') }}'); this.innerText='Copied!'; setTimeout(()=>this.innerText='Copy GMC Feed URL', 2000)" class="btn btn-outline" style="background: rgba(59, 130, 246, 0.16); border-color: rgba(59, 130, 246, 0.42); color: #93c5fd; font-weight: 600; padding: 8px 18px; border-radius: 6px; cursor: pointer;">
                                Copy GMC Feed URL
                            </button>
                        </div>
                        <div style="margin-top: 10px; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 6px; font-family: monospace; font-size: 0.85rem; color: #bfdbfe; word-break: break-all;">
                            {{ url('/google-merchant-feed.xml') }}
                        </div>
                    </div>

                    {{-- GOOGLE PRODUCT REVIEWS XML FEED BOX --}}
                    <div style="grid-column: span 2; padding: 16px; background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.28); border-radius: 10px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <strong style="color: #fcd34d; font-size: 0.95rem;">⭐ Live Google Product Reviews Feed (XML v2.3)</strong>
                                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.82rem;">
                                    Exports all approved genuine customer reviews for Google Merchant Center Product Ratings (matched by SKU &amp; MPN to your GMC feed). Customers can submit reviews directly on every product page for your approval.
                                </p>
                            </div>
                            <button type="button" onclick="navigator.clipboard.writeText('{{ url('/google-product-reviews.xml') }}'); this.innerText='Copied!'; setTimeout(()=>this.innerText='Copy Reviews Feed URL', 2000)" class="btn btn-outline" style="background: rgba(245, 158, 11, 0.16); border-color: rgba(245, 158, 11, 0.42); color: #fcd34d; font-weight: 600; padding: 8px 18px; border-radius: 6px; cursor: pointer;">
                                Copy Reviews Feed URL
                            </button>
                        </div>
                        <div style="margin-top: 10px; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 6px; font-family: monospace; font-size: 0.85rem; color: #fde68a; word-break: break-all;">
                            {{ url('/google-product-reviews.xml') }}
                        </div>
                    </div>
                </div>

                <script>
                    function testCapiConnection() {
                        const pixelId = document.getElementById('fb_pixel_id').value.trim();
                        const token = document.getElementById('capi_token').value.trim();
                        const testCode = document.getElementById('capi_test_code').value.trim();
                        const resultBox = document.getElementById('capiResultBox');
                        const btn = document.getElementById('btnTestCapi');
                        const spinner = document.getElementById('capiSpinner');
                        const btnText = document.getElementById('capiBtnText');

                        if (!pixelId || !token) {
                            resultBox.style.display = 'block';
                            resultBox.style.background = 'rgba(239, 68, 68, 0.15)';
                            resultBox.style.border = '1px solid rgba(239, 68, 68, 0.3)';
                            resultBox.style.color = '#fca5a5';
                            resultBox.innerHTML = '❌ Please enter both Facebook Pixel ID and CAPI Token first.';
                            return;
                        }

                        btn.disabled = true;
                        btn.style.opacity = '0.7';
                        spinner.style.display = 'inline';
                        btnText.textContent = 'Contacting Meta...';
                        resultBox.style.display = 'none';

                        fetch('{{ route("admin.settings.test-capi") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                fb_pixel_id: pixelId,
                                capi_token: token,
                                capi_test_code: testCode
                            })
                        })
                        .then(r => r.json())
                        .then(data => {
                            resultBox.style.display = 'block';
                            if (data.success) {
                                resultBox.style.background = 'rgba(16, 185, 129, 0.15)';
                                resultBox.style.border = '1px solid rgba(16, 185, 129, 0.4)';
                                resultBox.style.color = '#6ee7b7';
                                resultBox.innerHTML = '✅ <strong>CAPI is working perfectly!</strong><br><span style="font-size:0.82rem; color:#a7f3d0;">Meta received event successfully (Trace ID: ' + (data.fbtrace_id || 'N/A') + '). Check your Meta Events Manager Test Events tab!</span>';
                            } else {
                                resultBox.style.background = 'rgba(239, 68, 68, 0.15)';
                                resultBox.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                                resultBox.style.color = '#fca5a5';
                                resultBox.innerHTML = '❌ <strong>CAPI Test Failed:</strong><br><span style="font-size:0.82rem;">' + (data.message || 'Check your Pixel ID and Access Token.') + '</span>';
                            }
                        })
                        .catch(err => {
                            resultBox.style.display = 'block';
                            resultBox.style.background = 'rgba(239, 68, 68, 0.15)';
                            resultBox.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                            resultBox.style.color = '#fca5a5';
                            resultBox.innerHTML = '❌ Network error when testing CAPI connection.';
                        })
                        .finally(() => {
                            btn.disabled = false;
                            btn.style.opacity = '1';
                            spinner.style.display = 'none';
                            btnText.textContent = 'Test CAPI Now';
                        });
                    }
                </script>
            </div>
            @endif

            @if($tab == 'ai')
            {{-- AI & GEMINI SETTINGS --}}
            <div style="grid-column: span 2;">
                <div style="background: linear-gradient(135deg, rgba(124, 58, 237, 0.12) 0%, rgba(59, 130, 246, 0.08) 100%); border: 1px solid rgba(124, 58, 237, 0.3); border-radius: 12px; padding: 24px; margin-bottom: 24px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div style="width: 44px; height: 44px; border-radius: 10px; background: linear-gradient(135deg, #7c3aed 0%, #3b82f6 100%); display: flex; align-items: center; justify-content: center; font-size: 1.5rem; box-shadow: 0 4px 12px rgba(124, 58, 237, 0.3);">
                                🤖
                            </div>
                            <div>
                                <h3 style="margin: 0; color: #fff; font-size: 1.25rem; font-weight: 700;">Google Gemini AI Settings</h3>
                                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.88rem;">
                                    Configure Google Gemini API for automated customer review generation on product edit pages.
                                </p>
                            </div>
                        </div>
                        <span style="font-size: 0.75rem; padding: 4px 10px; background: rgba(59, 130, 246, 0.2); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.4); border-radius: 20px; font-weight: 600;">
                            Endpoint: v1beta/interactions
                        </span>
                    </div>

                    <div style="background: rgba(0, 0, 0, 0.25); border-radius: 8px; padding: 12px 16px; font-size: 0.82rem; color: #cbd5e1; border-left: 3px solid #7c3aed;">
                        💡 <strong>How it works:</strong> Product title, category, price, and description are passed to Google Gemini to synthesize realistic, authentic reviews with customizable ratings and languages (Bengali, Banglish, English).
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
                    {{-- API Key --}}
                    <div class="form-group" style="grid-column: span 2;">
                        <label for="gemini_api_key" style="display:flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-weight: 600;">
                            <span>Google Gemini API Key <span style="color: #ef4444;">*</span></span>
                            <a href="https://aistudio.google.com/app/apikey" target="_blank" style="font-size: 0.8rem; color: #a78bfa; text-decoration: none; display: flex; align-items: center; gap: 4px;">
                                🔑 Get Gemini API Key (Google AI Studio) ↗
                            </a>
                        </label>
                        <div style="position: relative;">
                            <input type="password" name="gemini_api_key" id="gemini_api_key" class="form-control" value="{{ $settings['gemini_api_key'] ?? '' }}" placeholder="AIzaSy..." style="width: 100%; padding: 12px 90px 12px 14px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace; font-size: 0.95rem;">
                            <button type="button" onclick="toggleApiKeyVisibility()" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.08); border: 1px solid var(--border-color); color: #cbd5e1; padding: 4px 10px; border-radius: 6px; font-size: 0.75rem; cursor: pointer;">
                                <span id="toggleKeyText">Show</span>
                            </button>
                        </div>
                        <small style="color: var(--text-muted); display:block; margin-top: 6px;">Your API key is stored securely in your database settings.</small>
                    </div>

                    {{-- Model Selection --}}
                    <div class="form-group" style="grid-column: span 2;">
                        <label for="gemini_model" style="display:block; margin-bottom: 8px; font-weight: 600;">Gemini Model</label>
                        <input type="text" name="gemini_model" id="gemini_model" class="form-control" value="{{ $settings['gemini_model'] ?? 'gemini-2.5-flash' }}" placeholder="e.g. gemini-2.5-flash, gemini-3.8-flash" style="width: 100%; padding: 12px 14px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px; font-family: monospace; font-size: 0.95rem;">
                        <div style="margin-top: 8px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <span style="font-size: 0.78rem; color: var(--text-muted);">Quick Select:</span>
                            <button type="button" class="btn-model-chip" onclick="selectModel('gemini-2.5-flash')" style="padding: 4px 10px; background: rgba(124,58,237,0.15); border: 1px solid rgba(124,58,237,0.4); color: #c4b5fd; border-radius: 14px; font-size: 0.75rem; cursor: pointer;">gemini-2.5-flash (Recommended)</button>
                            <button type="button" class="btn-model-chip" onclick="selectModel('gemini-3.8-flash')" style="padding: 4px 10px; background: rgba(59,130,246,0.15); border: 1px solid rgba(59,130,246,0.4); color: #93c5fd; border-radius: 14px; font-size: 0.75rem; cursor: pointer;">gemini-3.8-flash</button>
                            <button type="button" class="btn-model-chip" onclick="selectModel('gemini-2.0-flash')" style="padding: 4px 10px; background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: #cbd5e1; border-radius: 14px; font-size: 0.75rem; cursor: pointer;">gemini-2.0-flash</button>
                            <button type="button" class="btn-model-chip" onclick="selectModel('gemini-1.5-flash')" style="padding: 4px 10px; background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: #cbd5e1; border-radius: 14px; font-size: 0.75rem; cursor: pointer;">gemini-1.5-flash</button>
                            <button type="button" class="btn-model-chip" onclick="selectModel('gemini-1.5-pro')" style="padding: 4px 10px; background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: #cbd5e1; border-radius: 14px; font-size: 0.75rem; cursor: pointer;">gemini-1.5-pro</button>
                        </div>
                    </div>

                    {{-- Default Review Language --}}
                    <div class="form-group">
                        <label for="gemini_default_review_lang" style="display:block; margin-bottom: 8px; font-weight: 600;">Default Review Language</label>
                        <select name="gemini_default_review_lang" id="gemini_default_review_lang" class="form-control" style="width: 100%; padding: 12px 14px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <option value="mixed" {{ ($settings['gemini_default_review_lang'] ?? 'mixed') == 'mixed' ? 'selected' : '' }}>Natural Mix (Bangla, English & Banglish)</option>
                            <option value="bangla" {{ ($settings['gemini_default_review_lang'] ?? 'mixed') == 'bangla' ? 'selected' : '' }}>Bengali only (বাংলা)</option>
                            <option value="banglish" {{ ($settings['gemini_default_review_lang'] ?? 'mixed') == 'banglish' ? 'selected' : '' }}>Banglish only (English script)</option>
                            <option value="english" {{ ($settings['gemini_default_review_lang'] ?? 'mixed') == 'english' ? 'selected' : '' }}>English only</option>
                        </select>
                        <small style="color: var(--text-muted); display:block; margin-top: 4px;">Default language used when generating product reviews.</small>
                    </div>

                    {{-- Default Rating Style --}}
                    <div class="form-group">
                        <label for="gemini_default_rating_style" style="display:block; margin-bottom: 8px; font-weight: 600;">Default Rating Style</label>
                        <select name="gemini_default_rating_style" id="gemini_default_rating_style" class="form-control" style="width: 100%; padding: 12px 14px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                            <option value="mostly_5" {{ ($settings['gemini_default_rating_style'] ?? 'mostly_5') == 'mostly_5' ? 'selected' : '' }}>⭐⭐⭐⭐⭐ Mostly 5 Stars (Realistic 4-5 stars)</option>
                            <option value="all_5" {{ ($settings['gemini_default_rating_style'] ?? 'mostly_5') == 'all_5' ? 'selected' : '' }}>⭐⭐⭐⭐⭐ 5 Stars Only (Pristine)</option>
                            <option value="mixed" {{ ($settings['gemini_default_rating_style'] ?? 'mostly_5') == 'mixed' ? 'selected' : '' }}>⭐⭐⭐ to ⭐⭐⭐⭐⭐ Balanced (3 to 5 stars)</option>
                        </select>
                        <small style="color: var(--text-muted); display:block; margin-top: 4px;">Rating distribution when generating batches of reviews.</small>
                    </div>

                    {{-- Test Connection Box --}}
                    <div style="grid-column: span 2; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px; margin-top: 8px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <h4 style="margin: 0 0 4px; color: var(--text-primary); font-size: 1rem;">⚡ Test Gemini API Connection</h4>
                                <p style="margin: 0; color: var(--text-muted); font-size: 0.85rem;">Send a test ping to Google Gemini to verify your API Key and Model before saving.</p>
                            </div>
                            <button type="button" id="btnTestGemini" onclick="testGeminiConnection()" style="padding: 10px 20px; background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%); color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: opacity 0.2s;">
                                <span id="testBtnSpinner" style="display: none;">⏳</span>
                                <span id="testBtnText">⚡ Test Connection</span>
                            </button>
                        </div>
                        <div id="testResultBox" style="display: none; margin-top: 14px; padding: 12px 16px; border-radius: 8px; font-size: 0.88rem;"></div>
                    </div>

                    {{-- HYBRID ML + GEMINI SEMANTIC RECOMMENDATION ENGINE PANEL --}}
                    @php
                        $mlH = $mlHealth ?? app(\App\Services\BehavioralRecommendationService::class)->getAdminHealthStatus();
                    @endphp
                    <div id="mlRecommendationPanel" style="grid-column: span 2; background: linear-gradient(135deg, rgba(16, 185, 129, 0.08), rgba(124, 58, 237, 0.08)); border: 1.5px solid {{ !empty($mlH['has_warning']) ? 'rgba(245, 158, 11, 0.55)' : 'rgba(16, 185, 129, 0.35)' }}; border-radius: 12px; padding: 20px; margin-top: 12px;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
                            <div>
                                <h4 style="margin:0 0 4px; color:var(--text-primary); font-size:1.04rem; font-weight:800;">
                                    🧠 Behavioral ML &amp; Semantic Product Recommendations (Tier 1 + Tier 2)
                                </h4>
                                <p style="margin:0; font-size:0.82rem; color:var(--text-secondary); line-height:1.5;">
                                    <strong>Tier 1 (Free, Local):</strong> Tracks visitor taste via lightweight first-party cookie (zero DB writes per click) + real order &amp; custom combo co-occurrence.<br>
                                    <strong>Tier 2 (Optional Gemini Embeddings):</strong> Pre-computes compact 256-dim semantic vectors per product. If Gemini API ever fails or reaches quota, storefront silently falls back to Tier 1 with zero visitor impact and shows a warning here.
                                </p>
                            </div>
                            <span id="mlStatusBadge" style="padding:5px 12px; border-radius:999px; font-size:0.76rem; font-weight:800; white-space:nowrap; {{ $mlH['status'] === 'api_error' ? 'background:rgba(245,158,11,0.18); color:#f59e0b; border:1px solid rgba(245,158,11,0.45);' : ($mlH['status'] === 'hybrid_active' ? 'background:rgba(16,185,129,0.18); color:#10b981; border:1px solid rgba(16,185,129,0.45);' : 'background:rgba(59,130,246,0.16); color:#60a5fa; border:1px solid rgba(59,130,246,0.4);') }}">
                                @if($mlH['status'] === 'api_error')
                                    ⚠️ Tier 2 API Warning (Tier 1 Fallback Active)
                                @elseif($mlH['status'] === 'hybrid_active')
                                    ✅ Tier 1 + Tier 2 Hybrid Active
                                @else
                                    🟢 Tier 1 Active (Sync Embeddings for Tier 2)
                                @endif
                            </span>
                        </div>

                        <label style="display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:8px; background:var(--bg-tertiary); border:1px solid var(--border-color); cursor:pointer; margin-bottom:14px;">
                            <input type="hidden" name="ml_recommendations_enabled" value="0">
                            <input type="checkbox" name="ml_recommendations_enabled" value="1" {{ ($settings['ml_recommendations_enabled'] ?? '1') == '1' ? 'checked' : '' }} style="width:18px; height:18px; accent-color:#10b981;">
                            <span style="font-weight:700; color:var(--text-primary); font-size:0.86rem;">
                                Enable Personalized "Picked For You" &amp; Smart Checkout Upsells on Storefront
                            </span>
                        </label>

                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:10px; margin-bottom:14px;">
                            <div style="padding:12px; border-radius:10px; background:var(--bg-card); border:1px solid var(--border-color);">
                                <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Tier 2 Embeddings</div>
                                <div id="mlEmbedCountVal" style="font-size:1.15rem; font-weight:900; color:var(--text-primary); margin-top:2px;">
                                    {{ $mlH['embedded_count'] }} / {{ $mlH['total_active'] }} ({{ $mlH['coverage_percent'] }}%)
                                </div>
                                <div style="height:5px; background:var(--bg-tertiary); border-radius:999px; overflow:hidden; margin-top:6px;">
                                    <div id="mlEmbedBar" style="height:100%; width:{{ $mlH['coverage_percent'] }}%; background:linear-gradient(90deg, #10b981, #7c3aed); transition:width 0.3s ease;"></div>
                                </div>
                            </div>
                            <div style="padding:12px; border-radius:10px; background:var(--bg-card); border:1px solid var(--border-color);">
                                <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Order / Combo Pairs</div>
                                <div id="mlCoOccurVal" style="font-size:1.15rem; font-weight:900; color:var(--text-primary); margin-top:2px;">
                                    {{ $mlH['co_occurrence_products'] }} products
                                </div>
                                <div style="font-size:0.72rem; color:var(--text-muted); margin-top:3px;">Auto-scales as orders grow</div>
                            </div>
                            <div style="padding:12px; border-radius:10px; background:var(--bg-card); border:1px solid var(--border-color);">
                                <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Last Sync / Model</div>
                                <div id="mlLastSyncVal" style="font-size:0.86rem; font-weight:700; color:var(--text-primary); margin-top:4px;">
                                    {{ $mlH['last_sync_at'] ?: 'Not synced yet' }}
                                </div>
                                <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">
                                    {{ $mlH['embed_model'] ?: 'gemini-embedding-001' }}
                                </div>
                            </div>
                        </div>

                        @if(!empty($mlH['has_warning']))
                            <div id="mlWarningInlineBox" style="padding:12px 14px; border-radius:8px; background:rgba(245,158,11,0.14); border:1px solid rgba(245,158,11,0.45); margin-bottom:14px; font-size:0.82rem; color:var(--text-primary);">
                                <strong style="color:#f59e0b;">⚠️ Last Embedding API Error{{ !empty($mlH['warning_at']) ? ' (' . $mlH['warning_at'] . ')' : '' }}:</strong>
                                <div style="margin-top:4px; color:var(--text-secondary);">{{ $mlH['warning_message'] }}</div>
                            </div>
                        @endif

                        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                            <button type="button" id="btnSyncMlEmbeddings" onclick="syncMlEmbeddingsAll(false)" class="btn btn-primary btn-sm" style="font-weight:700; padding:9px 16px;">
                                🚀 Sync Product Embeddings (Tier 2)
                            </button>
                            <button type="button" id="btnForceMlEmbeddings" onclick="syncMlEmbeddingsAll(true)" class="btn btn-outline btn-sm" style="font-weight:700; padding:9px 14px;">
                                ♻️ Re-Embed All
                            </button>
                            <button type="button" id="btnRebuildCoOccur" onclick="rebuildMlCoOccurrence()" class="btn btn-outline btn-sm" style="font-weight:700; padding:9px 14px;">
                                📊 Rebuild Order &amp; Combo Pairings
                            </button>
                        </div>
                        <div id="mlSyncStatusMsg" style="display:none; margin-top:12px; padding:10px 14px; border-radius:8px; font-size:0.83rem;"></div>
                    </div>
                </div>

                <script>
                    async function syncMlEmbeddingsAll(force) {
                        const btn = document.getElementById('btnSyncMlEmbeddings');
                        const forceBtn = document.getElementById('btnForceMlEmbeddings');
                        const msgBox = document.getElementById('mlSyncStatusMsg');
                        if (btn) btn.disabled = true;
                        if (forceBtn) forceBtn.disabled = true;

                        let totalProcessed = 0;
                        let pass = 0;
                        const maxPasses = 30;
                        let useForce = !!force;

                        function setMsg(html, isErr) {
                            if (!msgBox) return;
                            msgBox.style.display = 'block';
                            msgBox.style.background = isErr ? 'rgba(245,158,11,0.16)' : 'rgba(16,185,129,0.14)';
                            msgBox.style.border = isErr ? '1px solid rgba(245,158,11,0.45)' : '1px solid rgba(16,185,129,0.4)';
                            msgBox.style.color = isErr ? '#fbbf24' : '#6ee7b7';
                            msgBox.innerHTML = html;
                        }

                        setMsg('⏳ Syncing product embeddings in safe batches (shared-hosting friendly)...', false);

                        try {
                            while (pass < maxPasses) {
                                pass++;
                                const res = await fetch('{{ route("admin.settings.ml.sync-embeddings") }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json'
                                    },
                                    body: JSON.stringify({ batch_size: 12, force: useForce })
                                });
                                const data = await res.json();
                                useForce = false; // only force on first pass
                                totalProcessed += Number(data.processed || 0);

                                if (data.health) {
                                    const cntEl = document.getElementById('mlEmbedCountVal');
                                    const barEl = document.getElementById('mlEmbedBar');
                                    const syncEl = document.getElementById('mlLastSyncVal');
                                    if (cntEl) cntEl.textContent = `${data.health.embedded_count} / ${data.health.total_active} (${data.health.coverage_percent}%)`;
                                    if (barEl) barEl.style.width = `${data.health.coverage_percent}%`;
                                    if (syncEl && data.health.last_sync_at) syncEl.textContent = data.health.last_sync_at;
                                }

                                if (!data.success) {
                                    setMsg(`⚠️ <strong>Embedding API Error (Storefront safely using Tier 1 fallback):</strong><br>${data.error || 'Unknown error'} (Synced ${totalProcessed} before pause)`, true);
                                    break;
                                }

                                if (!data.remaining || data.remaining <= 0) {
                                    setMsg(`✅ <strong>All ${data.embedded_total}/${data.total_active} active products embedded cleanly!</strong> (Processed ${totalProcessed} in this run)`, false);
                                    const warnBanner = document.getElementById('adminGlobalMlApiWarning');
                                    const warnInline = document.getElementById('mlWarningInlineBox');
                                    if (warnBanner) warnBanner.style.display = 'none';
                                    if (warnInline) warnInline.style.display = 'none';
                                    break;
                                }

                                setMsg(`⏳ Embedded ${data.embedded_total}/${data.total_active} products (${data.remaining} remaining)...`, false);
                            }
                        } catch (err) {
                            setMsg(`⚠️ <strong>Network error while syncing embeddings:</strong> ${err.message}. Storefront Tier 1 fallback remains active.`, true);
                        } finally {
                            if (btn) btn.disabled = false;
                            if (forceBtn) forceBtn.disabled = false;
                        }
                    }

                    async function rebuildMlCoOccurrence() {
                        const btn = document.getElementById('btnRebuildCoOccur');
                        const msgBox = document.getElementById('mlSyncStatusMsg');
                        if (btn) btn.disabled = true;
                        try {
                            const res = await fetch('{{ route("admin.settings.ml.rebuild-cooccurrence") }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                    'Accept': 'application/json'
                                }
                            });
                            const data = await res.json();
                            if (document.getElementById('mlCoOccurVal')) {
                                document.getElementById('mlCoOccurVal').textContent = `${data.indexed_products || 0} products`;
                            }
                            if (msgBox) {
                                msgBox.style.display = 'block';
                                msgBox.style.background = 'rgba(16,185,129,0.14)';
                                msgBox.style.border = '1px solid rgba(16,185,129,0.4)';
                                msgBox.style.color = '#6ee7b7';
                                msgBox.innerHTML = '✅ ' + (data.message || 'Co-occurrence rebuilt!');
                            }
                        } catch (err) {
                            if (msgBox) {
                                msgBox.style.display = 'block';
                                msgBox.style.background = 'rgba(239,68,68,0.14)';
                                msgBox.style.color = '#fca5a5';
                                msgBox.textContent = '❌ ' + err.message;
                            }
                        } finally {
                            if (btn) btn.disabled = false;
                        }
                    }
                </script>

                <script>
                    function toggleApiKeyVisibility() {
                        const input = document.getElementById('gemini_api_key');
                        const btnText = document.getElementById('toggleKeyText');
                        if (input.type === 'password') {
                            input.type = 'text';
                            btnText.textContent = 'Hide';
                        } else {
                            input.type = 'password';
                            btnText.textContent = 'Show';
                        }
                    }

                    function selectModel(modelName) {
                        document.getElementById('gemini_model').value = modelName;
                    }

                    function testGeminiConnection() {
                        const apiKey = document.getElementById('gemini_api_key').value.trim();
                        const model = document.getElementById('gemini_model').value.trim();
                        const resultBox = document.getElementById('testResultBox');
                        const btn = document.getElementById('btnTestGemini');
                        const spinner = document.getElementById('testBtnSpinner');
                        const btnText = document.getElementById('testBtnText');

                        if (!apiKey) {
                            resultBox.style.display = 'block';
                            resultBox.style.background = 'rgba(239, 68, 68, 0.15)';
                            resultBox.style.border = '1px solid rgba(239, 68, 68, 0.3)';
                            resultBox.style.color = '#fca5a5';
                            resultBox.innerHTML = '❌ Please enter an API key to test.';
                            return;
                        }

                        btn.disabled = true;
                        btn.style.opacity = '0.7';
                        spinner.style.display = 'inline';
                        btnText.textContent = 'Testing...';
                        resultBox.style.display = 'none';

                        fetch('{{ route("admin.settings.test-gemini") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                gemini_api_key: apiKey,
                                gemini_model: model
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            resultBox.style.display = 'block';
                            if (data.success) {
                                resultBox.style.background = 'rgba(16, 185, 129, 0.15)';
                                resultBox.style.border = '1px solid rgba(16, 185, 129, 0.4)';
                                resultBox.style.color = '#6ee7b7';
                                resultBox.innerHTML = '✅ <strong>Connection Successful!</strong><br><span style="font-size:0.82rem; color:#a7f3d0;">' + data.message + '</span>';
                            } else {
                                resultBox.style.background = 'rgba(239, 68, 68, 0.15)';
                                resultBox.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                                resultBox.style.color = '#fca5a5';
                                resultBox.innerHTML = '❌ <strong>Connection Failed:</strong><br><span style="font-size:0.82rem;">' + (data.message || 'Unknown error occurred.') + '</span>';
                            }
                        })
                        .catch(err => {
                            resultBox.style.display = 'block';
                            resultBox.style.background = 'rgba(239, 68, 68, 0.15)';
                            resultBox.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                            resultBox.style.color = '#fca5a5';
                            resultBox.innerHTML = '❌ <strong>Request Error:</strong> ' + err.message;
                        })
                        .finally(() => {
                            btn.disabled = false;
                            btn.style.opacity = '1';
                            spinner.style.display = 'none';
                            btnText.textContent = '⚡ Test Connection';
                        });
                    }
                </script>
            </div>
            @endif

            @if($tab == 'policies')
            {{-- POLICY PAGES SETTINGS --}}
            <div style="grid-column: span 2;">
                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
                    <div>
                        <h3 style="margin: 0; color: var(--text-primary); font-size: 1.3rem;">📜 Policy & Legal Pages Management</h3>
                        <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.9rem;">
                            Edit content for Return Policy, Shipping Policy, and Privacy Policy using HTML. Changes appear live on the front-end.
                        </p>
                    </div>
                </div>

                {{-- Policy Sub-Tabs --}}
                <div style="display: flex; gap: 10px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; flex-wrap: wrap;">
                    <button type="button" class="policy-tab-btn active" id="btn_tab_return" onclick="switchPolicySubtab('return')" style="padding: 10px 20px; border-radius: 8px; border: 1px solid var(--accent-primary, #13b461); background: var(--accent-primary, #13b461); color: white; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.2s;">
                        <span>🔄</span> রিটার্ন পলিসি (Return Policy)
                    </button>
                    <button type="button" class="policy-tab-btn" id="btn_tab_shipping" onclick="switchPolicySubtab('shipping')" style="padding: 10px 20px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-tertiary); color: var(--text-secondary); font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.2s;">
                        <span>🚚</span> শিপিং পলিসি (Shipping Policy)
                    </button>
                    <button type="button" class="policy-tab-btn" id="btn_tab_privacy" onclick="switchPolicySubtab('privacy')" style="padding: 10px 20px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-tertiary); color: var(--text-secondary); font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.2s;">
                        <span>🔒</span> প্রাইভেসি পলিসি (Privacy Policy)
                    </button>
                </div>

                {{-- 1. RETURN POLICY PANEL --}}
                <div class="policy-editor-panel" id="panel_policy_return" style="display: block;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span style="font-size: 1.1rem; font-weight: 700; color: var(--text-primary);">🔄 Return Policy Content</span>
                            <span style="font-size: 0.8rem; padding: 2px 8px; background: rgba(19, 180, 97, 0.15); color: #10b981; border-radius: 12px; font-weight: 600;">Live Route: /return-policy</span>
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <a href="{{ route('return.policy') }}" target="_blank" style="padding: 6px 14px; background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 6px; font-size: 0.85rem; text-decoration: none; display: flex; align-items: center; gap: 6px;">
                                🌐 View Live Page ↗
                            </a>
                        </div>
                    </div>

                    {{-- HTML Quick Toolbar --}}
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-bottom: none; border-radius: 8px 8px 0 0; padding: 8px 12px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                        <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                            <span style="font-size: 0.8rem; color: var(--text-muted); margin-right: 4px;">Insert HTML:</span>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<h3>', '</h3>', 'শিরোনাম লিখুন')" title="Heading 3">H3</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<h4>', '</h4>', 'উপ-শিরোনাম')" title="Heading 4">H4</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<p>', '</p>', 'প্যারাগ্রাফ লিখুন')" title="Paragraph">&lt;p&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<strong>', '</strong>', 'বোল্ড লেখা')" title="Bold">&lt;b&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<ul>\n  <li>', '</li>\n</ul>', 'তালিকা পয়েন্ট')" title="Bullet List">&lt;ul&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<div class=\"policy-highlight-box\" style=\"background: rgba(19, 180, 97, 0.08); border-left: 4px solid #13b461; padding: 16px; border-radius: 8px; margin-bottom: 20px;\">\n  <h4 style=\"margin-top:0; color:#13b461;\">বিজ্ঞপ্তি</h4>\n  <p>', '</p>\n</div>', 'জরুরি বার্তা')" title="Notice Box">💡 Notice Box</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<a href=\"#\" style=\"color: #13b461; text-decoration: underline;\">', '</a>', 'লিংক টেক্সট')" title="Link">🔗 Link</button>
                            <button type="button" class="btn-tool" onclick="insertTag('return_policy_content', '<br>', '', '')" title="Line Break">&lt;br&gt;</button>
                        </div>
                        <div style="display: flex; gap: 6px;">
                            <button type="button" class="btn-view active" id="btn_view_code_return" onclick="toggleViewMode('return', 'code')">💻 HTML Code</button>
                            <button type="button" class="btn-view" id="btn_view_preview_return" onclick="toggleViewMode('return', 'preview')">👁️ Live Preview</button>
                        </div>
                    </div>

                    {{-- Textarea Editor --}}
                    <div id="editor_wrap_return">
                        <textarea name="return_policy_content" id="return_policy_content" rows="18" class="form-control html-code-editor" style="width: 100%; padding: 14px; background: #0f111a; border: 1px solid var(--border-color); color: #e2e8f0; border-radius: 0 0 8px 8px; font-family: 'Consolas', 'Fira Code', 'Courier New', monospace; font-size: 0.95rem; line-height: 1.6; min-height: 440px; resize: vertical;" placeholder="Enter return policy HTML content here...">{{ $settings['return_policy_content'] ?? '' }}</textarea>
                    </div>

                    {{-- Live Preview Box --}}
                    <div id="preview_wrap_return" style="display: none; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 0 0 8px 8px; padding: 32px; min-height: 440px; color: var(--text-secondary); line-height: 1.8;">
                    </div>
                </div>

                {{-- 2. SHIPPING POLICY PANEL --}}
                <div class="policy-editor-panel" id="panel_policy_shipping" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span style="font-size: 1.1rem; font-weight: 700; color: var(--text-primary);">🚚 Shipping Policy Content</span>
                            <span style="font-size: 0.8rem; padding: 2px 8px; background: rgba(19, 180, 97, 0.15); color: #10b981; border-radius: 12px; font-weight: 600;">Live Route: /shipping-policy</span>
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <a href="{{ route('shipping.policy') }}" target="_blank" style="padding: 6px 14px; background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 6px; font-size: 0.85rem; text-decoration: none; display: flex; align-items: center; gap: 6px;">
                                🌐 View Live Page ↗
                            </a>
                        </div>
                    </div>

                    {{-- HTML Quick Toolbar --}}
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-bottom: none; border-radius: 8px 8px 0 0; padding: 8px 12px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                        <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                            <span style="font-size: 0.8rem; color: var(--text-muted); margin-right: 4px;">Insert HTML:</span>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<h3>', '</h3>', 'শিরোনাম লিখুন')" title="Heading 3">H3</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<h4>', '</h4>', 'উপ-শিরোনাম')" title="Heading 4">H4</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<p>', '</p>', 'প্যারাগ্রাফ লিখুন')" title="Paragraph">&lt;p&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<strong>', '</strong>', 'বোল্ড লেখা')" title="Bold">&lt;b&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<ul>\n  <li>', '</li>\n</ul>', 'তালিকা পয়েন্ট')" title="Bullet List">&lt;ul&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<div class=\"policy-highlight-box\" style=\"background: rgba(19, 180, 97, 0.08); border-left: 4px solid #13b461; padding: 16px; border-radius: 8px; margin-bottom: 20px;\">\n  <h4 style=\"margin-top:0; color:#13b461;\">বিজ্ঞপ্তি</h4>\n  <p>', '</p>\n</div>', 'জরুরি বার্তা')" title="Notice Box">💡 Notice Box</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<a href=\"#\" style=\"color: #13b461; text-decoration: underline;\">', '</a>', 'লিংক টেক্সট')" title="Link">🔗 Link</button>
                            <button type="button" class="btn-tool" onclick="insertTag('shipping_policy_content', '<br>', '', '')" title="Line Break">&lt;br&gt;</button>
                        </div>
                        <div style="display: flex; gap: 6px;">
                            <button type="button" class="btn-view active" id="btn_view_code_shipping" onclick="toggleViewMode('shipping', 'code')">💻 HTML Code</button>
                            <button type="button" class="btn-view" id="btn_view_preview_shipping" onclick="toggleViewMode('shipping', 'preview')">👁️ Live Preview</button>
                        </div>
                    </div>

                    {{-- Textarea Editor --}}
                    <div id="editor_wrap_shipping">
                        <textarea name="shipping_policy_content" id="shipping_policy_content" rows="18" class="form-control html-code-editor" style="width: 100%; padding: 14px; background: #0f111a; border: 1px solid var(--border-color); color: #e2e8f0; border-radius: 0 0 8px 8px; font-family: 'Consolas', 'Fira Code', 'Courier New', monospace; font-size: 0.95rem; line-height: 1.6; min-height: 440px; resize: vertical;" placeholder="Enter shipping policy HTML content here...">{{ $settings['shipping_policy_content'] ?? '' }}</textarea>
                    </div>

                    {{-- Live Preview Box --}}
                    <div id="preview_wrap_shipping" style="display: none; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 0 0 8px 8px; padding: 32px; min-height: 440px; color: var(--text-secondary); line-height: 1.8;">
                    </div>
                </div>

                {{-- 3. PRIVACY POLICY PANEL --}}
                <div class="policy-editor-panel" id="panel_policy_privacy" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span style="font-size: 1.1rem; font-weight: 700; color: var(--text-primary);">🔒 Privacy Policy Content</span>
                            <span style="font-size: 0.8rem; padding: 2px 8px; background: rgba(19, 180, 97, 0.15); color: #10b981; border-radius: 12px; font-weight: 600;">Live Route: /privacy-policy</span>
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <a href="{{ route('privacy.policy') }}" target="_blank" style="padding: 6px 14px; background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 6px; font-size: 0.85rem; text-decoration: none; display: flex; align-items: center; gap: 6px;">
                                🌐 View Live Page ↗
                            </a>
                        </div>
                    </div>

                    {{-- HTML Quick Toolbar --}}
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-bottom: none; border-radius: 8px 8px 0 0; padding: 8px 12px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                        <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                            <span style="font-size: 0.8rem; color: var(--text-muted); margin-right: 4px;">Insert HTML:</span>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<h3>', '</h3>', 'শিরোনাম লিখুন')" title="Heading 3">H3</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<h4>', '</h4>', 'উপ-শিরোনাম')" title="Heading 4">H4</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<p>', '</p>', 'প্যারাগ্রাফ লিখুন')" title="Paragraph">&lt;p&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<strong>', '</strong>', 'বোল্ড লেখা')" title="Bold">&lt;b&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<ul>\n  <li>', '</li>\n</ul>', 'তালিকা পয়েন্ট')" title="Bullet List">&lt;ul&gt;</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<div class=\"policy-highlight-box\" style=\"background: rgba(19, 180, 97, 0.08); border-left: 4px solid #13b461; padding: 16px; border-radius: 8px; margin-bottom: 20px;\">\n  <h4 style=\"margin-top:0; color:#13b461;\">বিজ্ঞপ্তি</h4>\n  <p>', '</p>\n</div>', 'জরুরি বার্তা')" title="Notice Box">💡 Notice Box</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<a href=\"#\" style=\"color: #13b461; text-decoration: underline;\">', '</a>', 'লিংক টেক্সট')" title="Link">🔗 Link</button>
                            <button type="button" class="btn-tool" onclick="insertTag('privacy_policy_content', '<br>', '', '')" title="Line Break">&lt;br&gt;</button>
                        </div>
                        <div style="display: flex; gap: 6px;">
                            <button type="button" class="btn-view active" id="btn_view_code_privacy" onclick="toggleViewMode('privacy', 'code')">💻 HTML Code</button>
                            <button type="button" class="btn-view" id="btn_view_preview_privacy" onclick="toggleViewMode('privacy', 'preview')">👁️ Live Preview</button>
                        </div>
                    </div>

                    {{-- Textarea Editor --}}
                    <div id="editor_wrap_privacy">
                        <textarea name="privacy_policy_content" id="privacy_policy_content" rows="18" class="form-control html-code-editor" style="width: 100%; padding: 14px; background: #0f111a; border: 1px solid var(--border-color); color: #e2e8f0; border-radius: 0 0 8px 8px; font-family: 'Consolas', 'Fira Code', 'Courier New', monospace; font-size: 0.95rem; line-height: 1.6; min-height: 440px; resize: vertical;" placeholder="Enter privacy policy HTML content here...">{{ $settings['privacy_policy_content'] ?? '' }}</textarea>
                    </div>

                    {{-- Live Preview Box --}}
                    <div id="preview_wrap_privacy" style="display: none; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 0 0 8px 8px; padding: 32px; min-height: 440px; color: var(--text-secondary); line-height: 1.8;">
                    </div>
                </div>

                {{-- CSS for Policy Editor in Admin --}}
                <style>
                    .btn-tool {
                        background: rgba(255,255,255,0.06);
                        border: 1px solid var(--border-color);
                        color: var(--text-primary);
                        padding: 4px 10px;
                        border-radius: 4px;
                        font-size: 0.78rem;
                        font-family: inherit;
                        cursor: pointer;
                        transition: background 0.15s;
                    }
                    .btn-tool:hover {
                        background: rgba(255,255,255,0.15);
                        border-color: var(--accent-primary, #13b461);
                    }
                    .btn-view {
                        background: transparent;
                        border: 1px solid transparent;
                        color: var(--text-muted);
                        padding: 4px 12px;
                        border-radius: 4px;
                        font-size: 0.8rem;
                        font-weight: 600;
                        cursor: pointer;
                    }
                    .btn-view.active {
                        background: rgba(19, 180, 97, 0.2);
                        color: #10b981;
                        border-color: rgba(19, 180, 97, 0.4);
                    }
                    .html-code-editor:focus {
                        outline: none;
                        border-color: var(--accent-primary, #13b461) !important;
                        box-shadow: 0 0 0 2px rgba(19, 180, 97, 0.2);
                    }
                </style>

                {{-- JavaScript for Policy Editor --}}
                <script>
                    function switchPolicySubtab(type) {
                        ['return', 'shipping', 'privacy'].forEach(t => {
                            const btn = document.getElementById('btn_tab_' + t);
                            const panel = document.getElementById('panel_policy_' + t);
                            if (t === type) {
                                btn.style.background = 'var(--accent-primary, #13b461)';
                                btn.style.borderColor = 'var(--accent-primary, #13b461)';
                                btn.style.color = '#fff';
                                panel.style.display = 'block';
                            } else {
                                btn.style.background = 'var(--bg-tertiary)';
                                btn.style.borderColor = 'var(--border-color)';
                                btn.style.color = 'var(--text-secondary)';
                                panel.style.display = 'none';
                            }
                        });
                    }

                    function toggleViewMode(type, mode) {
                        const editorWrap = document.getElementById('editor_wrap_' + type);
                        const previewWrap = document.getElementById('preview_wrap_' + type);
                        const btnCode = document.getElementById('btn_view_code_' + type);
                        const btnPreview = document.getElementById('btn_view_preview_' + type);
                        const textarea = document.getElementById(type + '_policy_content');

                        if (mode === 'preview') {
                            previewWrap.innerHTML = textarea.value || '<p style="color:var(--text-muted); text-align:center;">কোনো কনটেন্ট লেখা হয়নি</p>';
                            editorWrap.style.display = 'none';
                            previewWrap.style.display = 'block';
                            btnPreview.classList.add('active');
                            btnCode.classList.remove('active');
                        } else {
                            editorWrap.style.display = 'block';
                            previewWrap.style.display = 'none';
                            btnCode.classList.add('active');
                            btnPreview.classList.remove('active');
                        }
                    }

                    function insertTag(textareaId, openTag, closeTag, defaultText) {
                        const textarea = document.getElementById(textareaId);
                        if (!textarea) return;

                        const start = textarea.selectionStart;
                        const end = textarea.selectionEnd;
                        const selectedText = textarea.value.substring(start, end) || defaultText;
                        const replacement = openTag + selectedText + closeTag;

                        textarea.focus();
                        textarea.setRangeText(replacement, start, end, 'end');
                    }
                </script>
            </div>
            @endif

            @if($tab == 'courier')
                @include('admin.settings._courier_tab')
            @endif

        </div>

        <div style="margin-top: 32px; border-top: 1px solid var(--border-color); padding-top: 24px; text-align: right;">
            <button type="submit" class="btn" style="background: var(--accent-gradient); color: white; padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold;">
                Save Settings
            </button>
        </div>
    </form>
    @endif

    @if($tab == 'general')
    <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid var(--border-color);">
        <h3 style="margin: 0 0 8px; font-size: 1.05rem;">🛠️ System Maintenance, WebP Optimization &amp; Database Backup</h3>
        <p style="margin: 0 0 16px; color: var(--text-secondary); font-size: 0.85rem;">
            Run secure admin-only maintenance tasks directly without public URLs. New product/category/slider uploads are automatically optimized to WebP; use the button below to convert older JPG/PNG images too.
        </p>
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center;">
            <form action="{{ route('admin.settings.clear-cache') }}" method="POST" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm" style="padding: 10px 16px; font-weight: 600;">
                    🧹 Clear All Caches
                </button>
            </form>
            <form action="{{ route('admin.settings.run-migrations') }}" method="POST" style="margin:0;" onsubmit="return confirm('Run pending database migrations now?');">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm" style="padding: 10px 16px; font-weight: 600;">
                    🗄️ Run Pending Migrations
                </button>
            </form>
            <form action="{{ route('admin.settings.optimize-images') }}" method="POST" style="margin:0;" onsubmit="return confirm('Convert existing product/category/slider JPG/PNG images to WebP and clean unreferenced orphan files?');">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm" style="padding: 10px 16px; font-weight: 600; border-color: rgba(16, 185, 129, 0.45); color: #34d399;">
                    🖼️ Optimize Uploads to WebP
                </button>
            </form>
            <a href="{{ route('admin.settings.backup-db') }}" class="btn btn-primary btn-sm" style="padding: 10px 16px; font-weight: 700;">
                💾 Download Database Backup (.json)
            </a>
        </div>
    </div>
    @endif
</div>
@endsection
