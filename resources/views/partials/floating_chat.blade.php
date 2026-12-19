@php
    $chatEnabled = ($settings['floating_chat_enabled'] ?? '1') === '1';

    $waEnabled = ($settings['whatsapp_enabled'] ?? '1') === '1';
    $rawWaNumber = trim((string) ($settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '')));
    $waDigits = preg_replace('/[^0-9]/', '', $rawWaNumber);
    if (strlen($waDigits) === 11 && str_starts_with($waDigits, '01')) {
        $waDigits = '88' . $waDigits;
    }
    $hasWhatsapp = $waEnabled && $waDigits !== '';

    $msgEnabled = ($settings['messenger_enabled'] ?? '1') === '1';
    $rawMsgUser = trim((string) ($settings['messenger_username'] ?? ''));
    $hasMessenger = $msgEnabled && $rawMsgUser !== '';

    $waUrl = '';
    if ($hasWhatsapp) {
        $waUrl = 'https://wa.me/' . $waDigits;
        $rawTemplate = trim((string) ($settings['whatsapp_prefill_message'] ?? ''));
        if ($rawTemplate !== '') {
            $pageTitle = trim($__env->yieldContent('title')) ?: ($settings['site_name'] ?? 'Store');
            $resolvedMessage = str_replace(
                ['{page_title}', '{page_url}'],
                [$pageTitle, url()->current()],
                $rawTemplate
            );
            $waUrl .= '?text=' . rawurlencode($resolvedMessage);
        }
    }

    $msgUrl = '';
    if ($hasMessenger) {
        if (preg_match('/^https?:\/\//i', $rawMsgUser)) {
            $msgUrl = $rawMsgUser;
        } else {
            $cleanUser = ltrim($rawMsgUser, '@/');
            $msgUrl = 'https://m.me/' . $cleanUser;
        }
    }

    $displayMode = $settings['floating_chat_display_mode'] ?? 'icon_and_text';
    $layoutMode = $settings['floating_chat_layout'] ?? 'stacked';
    $sizeMode = $settings['floating_chat_size'] ?? 'medium';
    $shapeMode = $settings['floating_chat_shape'] ?? 'pill';
    $animMode = $settings['floating_chat_animation'] ?? 'pulse';
    $visibilityMode = $settings['floating_chat_visibility'] ?? 'all';
    $hideMobileLabels = ($settings['floating_chat_hide_mobile_labels'] ?? '0') === '1';

    $bottomOffset = max(8, min(200, (int) ($settings['floating_chat_bottom_offset'] ?? 24)));
    $rightOffset = max(8, min(200, (int) ($settings['floating_chat_right_offset'] ?? 24)));
    $gapPx = max(4, min(32, (int) ($settings['floating_chat_gap'] ?? 10)));

    $waLabel = $settings['whatsapp_label'] ?? 'Chat in WhatsApp';
    $waBg = $settings['whatsapp_bg_color'] ?? '#25D366';
    $waText = $settings['whatsapp_text_color'] ?? '#ffffff';

    $msgLabel = $settings['messenger_label'] ?? 'Messenger';
    $msgBg = $settings['messenger_bg_color'] ?? '#0084FF';
    $msgText = $settings['messenger_text_color'] ?? '#ffffff';

    $launcherLabel = $settings['floating_chat_launcher_label'] ?? 'Chat with Us';
    $launcherColor = $settings['floating_chat_launcher_color'] ?? '#10b981';

    $hasBottomCart = ($cartCount ?? 0) > 0;
@endphp

@if($chatEnabled && ($hasWhatsapp || $hasMessenger))
<div id="floatingChatWidget"
     class="floating-chat-widget fc-layout-{{ $layoutMode }} fc-mode-{{ $displayMode }} fc-size-{{ $sizeMode }} fc-shape-{{ $shapeMode }} fc-anim-{{ $animMode }} fc-vis-{{ $visibilityMode }} {{ $hideMobileLabels ? 'fc-hide-mobile-labels' : '' }} {{ $hasBottomCart ? 'fc-has-bottom-bar' : '' }}"
     style="--fc-bottom: {{ $bottomOffset }}px; --fc-right: {{ $rightOffset }}px; --fc-gap: {{ $gapPx }}px;">

    <div class="floating-chat-items" id="floatingChatItems">
        @if($hasMessenger)
            <a href="{{ $msgUrl }}"
               target="_blank"
               rel="noopener noreferrer"
               class="floating-chat-btn floating-chat-messenger"
               aria-label="{{ $msgLabel }}"
               title="{{ $msgLabel }}"
               style="--fc-btn-bg: {{ $msgBg }}; --fc-btn-color: {{ $msgText }};">
                @if($displayMode !== 'text_only')
                    <span class="fc-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12 2C6.477 2 2 6.145 2 11.243c0 2.912 1.454 5.512 3.728 7.21V22l3.405-1.869c.907.251 1.867.386 2.867.386 5.523 0 10-4.145 10-9.274S17.523 2 12 2zm1.005 12.444l-2.548-2.719-4.97 2.719 5.467-5.802 2.61 2.719 4.908-2.719-5.467 5.802z"/>
                        </svg>
                    </span>
                @endif
                @if($displayMode !== 'icon_only')
                    <span class="fc-label">{{ $msgLabel }}</span>
                @endif
            </a>
        @endif

        @if($hasWhatsapp)
            <a href="{{ $waUrl }}"
               target="_blank"
               rel="noopener noreferrer"
               class="floating-chat-btn floating-chat-whatsapp"
               aria-label="{{ $waLabel }}"
               title="{{ $waLabel }}"
               style="--fc-btn-bg: {{ $waBg }}; --fc-btn-color: {{ $waText }};">
                @if($displayMode !== 'text_only')
                    <span class="fc-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm5.813 14.125c-.25.703-1.438 1.344-1.984 1.422-.516.078-1.172.109-1.891-.125-.438-.141-1-.328-1.719-.641-3.016-1.297-4.984-4.344-5.141-4.547-.141-.203-1.234-1.641-1.234-3.125s.781-2.219 1.063-2.516c.266-.297.594-.375.797-.375h.563c.188 0 .438-.078.688.516.25.609.859 2.094.938 2.25.078.156.125.344.016.547-.094.203-.141.328-.297.516-.156.172-.313.391-.453.516-.156.156-.313.313-.141.625.188.297.813 1.344 1.75 2.172 1.203 1.078 2.219 1.406 2.516 1.563.313.156.484.125.672-.078.188-.219.797-.922 1.016-1.25.203-.313.422-.266.703-.156.297.109 1.844.875 2.156 1.031.313.156.516.234.594.359.078.141.078.797-.172 1.5z"/>
                        </svg>
                    </span>
                @endif
                @if($displayMode !== 'icon_only')
                    <span class="fc-label">{{ $waLabel }}</span>
                @endif
            </a>
        @endif
    </div>

    @if($layoutMode === 'launcher')
        <button type="button"
                id="floatingChatLauncher"
                class="floating-chat-btn floating-chat-launcher"
                onclick="toggleFloatingChatLauncher()"
                aria-expanded="false"
                aria-label="{{ $launcherLabel }}"
                style="--fc-btn-bg: {{ $launcherColor }}; --fc-btn-color: #ffffff;">
            @if($displayMode !== 'text_only')
                <span class="fc-icon fc-icon-open" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                    </svg>
                </span>
                <span class="fc-icon fc-icon-close" aria-hidden="true" style="display: none;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </span>
            @endif
            @if($displayMode !== 'icon_only')
                <span class="fc-label">{{ $launcherLabel }}</span>
            @endif
        </button>

        <script>
            function toggleFloatingChatLauncher() {
                const widget = document.getElementById('floatingChatWidget');
                const launcher = document.getElementById('floatingChatLauncher');
                if (!widget || !launcher) return;
                const isOpen = widget.classList.toggle('is-open');
                launcher.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                const openIcon = launcher.querySelector('.fc-icon-open');
                const closeIcon = launcher.querySelector('.fc-icon-close');
                if (openIcon && closeIcon) {
                    openIcon.style.display = isOpen ? 'none' : 'inline-flex';
                    closeIcon.style.display = isOpen ? 'inline-flex' : 'none';
                }
            }
        </script>
    @endif
</div>
@endif
