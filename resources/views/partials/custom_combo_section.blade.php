@php
    $comboEnabled = ($settings['custom_combo_enabled'] ?? '1') === '1';
    $comboVariations = $comboVariations ?? collect();
    $comboPacks = $comboPacks ?? collect();
    $comboPerfumes = $comboPerfumes ?? collect();
    $defaultPerfumeImg = $settings['custom_combo_default_perfume_image'] ?? null;
    $defaultImgUrl = $defaultPerfumeImg
        ? asset('uploads/' . $defaultPerfumeImg)
        : \App\Models\ComboPerfume::fallbackPlaceholderDataUri();
    $sectionTitle = app()->getLocale() === 'bn'
        ? __('messages.customise_combo_title')
        : (!empty($settings['custom_combo_section_title'])
            ? $settings['custom_combo_section_title']
            : __('messages.customise_combo_title'));
    $sectionSubtitle = app()->getLocale() === 'bn'
        ? __('messages.customise_combo_subtitle')
        : (!empty($settings['custom_combo_section_subtitle'])
            ? $settings['custom_combo_section_subtitle']
            : __('messages.customise_combo_subtitle'));
    $globalDelivery = (float) ($settings['global_delivery_charge'] ?? 50);

    $variationMap = $comboVariations->keyBy(fn($v) => strtolower(trim($v->name)));
    $variationIdToKey = $comboVariations->mapWithKeys(fn($v) => [$v->id => strtolower(trim($v->name))])->toArray();
    $variationImagesJson = $comboVariations->mapWithKeys(function ($v) use ($defaultPerfumeImg) {
        return [strtolower(trim($v->name)) => $v->getImageUrl($defaultPerfumeImg)];
    })->toArray();

    $stickerImagesJson = [];
    foreach ($comboPerfumes as $p) {
        $pStickers = $p->relationLoaded('stickers') ? $p->stickers : $p->stickers()->get();
        foreach ($pStickers as $st) {
            $vKey = $variationIdToKey[$st->combo_bottle_variation_id] ?? null;
            $stFile = $st->generated_image ?: $st->sticker_image;
            if ($vKey && $stFile) {
                $stickerImagesJson[$p->id][$vKey] = asset('uploads/' . $stFile);
            }
        }
    }

    $firstPack = $comboPacks->first();
    $firstSizeKey = $firstPack ? strtolower(trim($firstPack->bottle_size)) : '';
    $firstPackSupportsRollOn = $firstPack ? $firstPack->supportsRollOn() : false;
    $firstVariationImg = $variationImagesJson[$firstSizeKey] ?? $defaultImgUrl;

    $maleCount = $comboPerfumes->where('gender', 'male')->count();
    $femaleCount = $comboPerfumes->where('gender', 'female')->count();
    $unisexCount = $comboPerfumes->whereNotIn('gender', ['male', 'female'])->count();

    $sharedComboPayload = $sharedComboData ?? [
        'is_shared' => false,
        'pack_id' => null,
        'bottle_type' => null,
        'perfumes' => [],
    ];
    $comboShareBaseUrl = route('custom-combo.index');
    $isDedicatedComboPage = request()->routeIs('custom-combo.*');
@endphp

@if($comboEnabled && $comboPacks->count() > 0 && $comboPerfumes->count() > 0)
<section class="section custom-combo-section" id="custom-combo-builder">
    <div class="container">
        <div class="section-header">
            <h2>{{ $sectionTitle }}</h2>
            <p>{{ $sectionSubtitle }}</p>
        </div>

        {{-- BOTTLE VARIATIONS BAR (6ml, 15ml, 30ml WITH IMAGES) --}}
        @if($comboVariations->count() > 0)
            <div class="combo-variations-bar">
                @foreach($comboVariations as $variation)
                    @php
                        $varKey = strtolower(trim($variation->name));
                        $matchingPack = $comboPacks->first(fn($p) => strtolower(trim($p->bottle_size)) === $varKey);
                        $isActiveVar = $firstPack && strtolower(trim($firstPack->bottle_size)) === $varKey;
                    @endphp
                    <button type="button"
                            class="combo-variation-pill {{ $isActiveVar ? 'active' : '' }}"
                            data-variation-key="{{ $varKey }}"
                            onclick="selectBottleVariation('{{ $varKey }}', {{ $matchingPack ? $matchingPack->id : 'null' }})">
                        <span class="combo-variation-thumb">
                            <img src="{{ $variation->getImageUrl($defaultPerfumeImg) }}" alt="{{ $variation->name }}" loading="lazy">
                        </span>
                        <span class="combo-variation-meta">
                            <strong>{{ $variation->name }}</strong>
                            @if($variation->description)
                                <small>{{ $variation->description }}</small>
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>
        @endif

        {{-- STEP 1: PACK CARDS (Styled like Feature Product Cards with Images) --}}
        <div class="product-grid combo-pack-grid">
            @foreach($comboPacks as $index => $pack)
                @php
                    $sizeKey = strtolower(trim($pack->bottle_size));
                    $matchedVar = $variationMap->get($sizeKey);
                    $packImgUrl = $pack->image
                        ? asset('uploads/' . $pack->image)
                        : ($matchedVar && $matchedVar->image ? asset('uploads/' . $matchedVar->image) : $defaultImgUrl);
                    $deliveryText = $pack->delivery_charge !== null
                        ? ((float) $pack->delivery_charge == 0 ? 'Free Delivery' : 'Delivery ৳' . number_format((float) $pack->delivery_charge, 0))
                        : 'Delivery ৳' . number_format($globalDelivery, 0);
                @endphp
                <div class="product-card combo-pack-card {{ $index === 0 ? 'is-selected' : '' }}"
                     data-pack-id="{{ $pack->id }}"
                     data-pack-name="{{ $pack->name }}"
                     data-pack-size="{{ $pack->bottle_size }}"
                     data-pack-size-key="{{ $sizeKey }}"
                     data-pack-count="{{ $pack->item_count }}"
                     data-pack-price="{{ (float) $pack->price }}"
                     data-pack-delivery="{{ $deliveryText }}"
                     data-supports-roll-on="{{ $pack->supportsRollOn() ? '1' : '0' }}"
                     onclick="selectComboPack({{ $pack->id }})">
                    <div class="product-card-image" style="cursor: pointer;">
                        <img src="{{ $packImgUrl }}" alt="{{ $pack->name }}" loading="lazy">
                        @if($pack->discount_percent > 0)
                            <span class="product-card-badge badge-sale">-{{ $pack->discount_percent }}%</span>
                        @elseif($pack->badge_text)
                            <span class="product-card-badge badge-new">{{ $pack->badge_text }}</span>
                        @endif
                    </div>
                    <div class="product-card-body product-card-body-pad">
                        <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 8px; flex-wrap: wrap;">
                            <span class="combo-meta-chip">{{ $pack->item_count }} Pcs × {{ $pack->bottle_size }}</span>
                            <span class="combo-meta-chip combo-delivery-chip">{{ $deliveryText }}</span>
                            @if($pack->supportsRollOn())
                                <span class="combo-meta-chip" style="background: rgba(245, 158, 11, 0.14); color: #f59e0b; border-color: rgba(245, 158, 11, 0.32);">💨 {{ __('messages.bottle_type_spray') }} / 🫧 {{ __('messages.bottle_type_roll_on') }}</span>
                            @else
                                <span class="combo-meta-chip" style="background: rgba(99, 102, 241, 0.12); color: var(--accent-primary); border-color: rgba(99, 102, 241, 0.28);">💨 {{ __('messages.bottle_type_spray') }}</span>
                            @endif
                        </div>
                        <h3 class="product-card-title" style="margin-bottom: 8px; font-size: 1.1rem; font-weight: 700;">
                            {{ $pack->name }}
                        </h3>
                        @if($pack->description)
                            <p style="font-size: 0.84rem; color: var(--text-secondary); margin: 0 0 12px; line-height: 1.45;">
                                {{ $pack->description }}
                            </p>
                        @endif
                        <div class="product-card-price" style="margin-bottom: 14px; display: flex; gap: 8px; align-items: center;">
                            <span class="price-current" style="font-weight: 800; font-size: 1.15rem; color: var(--accent-primary);">৳{{ number_format((float) $pack->price, 2) }}</span>
                            @if($pack->original_price && (float) $pack->original_price > (float) $pack->price)
                                <span class="price-original" style="text-decoration: line-through; color: var(--text-muted); font-size: 0.9rem;">৳{{ number_format((float) $pack->original_price, 2) }}</span>
                            @endif
                        </div>
                        <button type="button"
                                class="btn {{ $index === 0 ? 'btn-primary' : 'btn-outline' }} btn-block combo-select-pack-btn"
                                style="margin-top: auto; border-radius: 0; padding: 12px;">
                            {{ $index === 0 ? __('messages.selected_pack') : __('messages.select_this_pack') }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- STEP 2: PERFUME PICKER WORKBENCH --}}
        <div class="combo-builder-workbench" id="comboWorkbench">
            @if(!empty($sharedComboPayload['is_shared']))
                <div class="offer-shared-banner" id="comboSharedLoadedBanner" style="margin-bottom: 16px;">
                    <span style="font-size:1.35rem;">✨</span>
                    <div style="flex:1;">
                        <strong style="color:#10b981; display:block; font-size:0.92rem;">{{ __('messages.offers_shared_banner_title') }}</strong>
                        <span style="font-size:0.82rem; color:var(--text-secondary);">{{ __('messages.offers_shared_banner_sub') }}</span>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" style="font-size:0.75rem; white-space:nowrap;" onclick="clearComboSelections()">
                        ↺ {{ __('messages.reset') }}
                    </button>
                </div>
            @endif
            <div class="combo-workbench-header">
                <div>
                    <h3 id="comboSelectedPackTitle" style="margin: 0; font-size: 1.15rem; font-weight: 800; color: var(--text-primary);">
                        {{ $firstPack->name }} — {{ __('messages.choose_perfumes') }} {{ $firstPack->item_count }} {{ __('messages.perfumes_word') }} ({{ $firstPack->bottle_size }})
                    </h3>
                    <p id="comboSelectionSummaryText" style="margin: 4px 0 0; font-size: 0.85rem; color: var(--text-secondary);">
                        {{ __('messages.combo_picker_hint') }}
                    </p>
                </div>

                <div class="combo-progress-pill" id="comboProgressPill">
                    <span id="comboProgressCount">0</span> / <span id="comboProgressTarget">{{ $firstPack->item_count }}</span> {{ __('messages.selected') }}
                </div>
            </div>

            {{-- Bottle Type Selector (Shown on every Custom Combo pack: Both for 6ml & 15ml, Spray Only for 5ml & 30ml) --}}
            <div class="bottle-type-selector" id="comboBottleTypeWrap" style="margin-bottom: 16px;">
                <div class="bottle-type-header">
                    <span class="bottle-type-label">🧴 {{ __('messages.bottle_type_label') }}</span>
                    <span class="bottle-type-hint" id="comboBottleTypeHint">{{ $firstPackSupportsRollOn ? __('messages.bottle_type_combo_hint') : __('messages.bottle_type_combo_spray_only_hint') }}</span>
                </div>
                <div class="bottle-type-grid {{ $firstPackSupportsRollOn ? '' : 'is-single-option' }}" id="comboBottleTypeGrid" role="radiogroup" aria-label="{{ __('messages.bottle_type_label') }}">
                    <label class="bottle-type-option is-selected" data-combo-bottle-option="spray">
                        <input type="radio" name="combo_bottle_type_ui" value="spray" checked onchange="setComboBottleType('spray')">
                        <span class="bottle-type-icon" aria-hidden="true">💨</span>
                        <span class="bottle-type-text">
                            <span class="bottle-type-title">
                                {{ __('messages.bottle_type_spray') }}
                                <span class="bottle-type-default-pill" id="comboBottleTypeSprayDefaultPill" style="display: {{ $firstPackSupportsRollOn ? 'inline-flex' : 'none' }};">{{ __('messages.bottle_type_default_tag') }}</span>
                            </span>
                            <span class="bottle-type-sub">{{ __('messages.bottle_type_spray_sub') }}</span>
                        </span>
                        <span class="bottle-type-check" aria-hidden="true">✓</span>
                    </label>
                    <label class="bottle-type-option" id="comboBottleTypeRollOnOption" data-combo-bottle-option="roll_on" style="display: {{ $firstPackSupportsRollOn ? 'flex' : 'none' }};">
                        <input type="radio" name="combo_bottle_type_ui" value="roll_on" onchange="setComboBottleType('roll_on')">
                        <span class="bottle-type-icon" aria-hidden="true">🫧</span>
                        <span class="bottle-type-text">
                            <span class="bottle-type-title">{{ __('messages.bottle_type_roll_on') }}</span>
                            <span class="bottle-type-sub">{{ __('messages.bottle_type_roll_on_sub') }}</span>
                        </span>
                        <span class="bottle-type-check" aria-hidden="true">✓</span>
                    </label>
                </div>
            </div>

            {{-- Gender Filter Pills + Live Type-and-Search --}}
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <div class="combo-gender-filters" role="tablist" aria-label="Filter perfumes by gender" style="margin-bottom: 0;">
                    <button type="button" class="combo-gender-tab active" data-gender="all" onclick="filterComboGender('all', this)">
                        {{ __('messages.all') }} ({{ $comboPerfumes->count() }})
                    </button>
                    @if($maleCount > 0)
                        <button type="button" class="combo-gender-tab" data-gender="male" onclick="filterComboGender('male', this)">
                            ♂ {{ __('messages.male') }} ({{ $maleCount }})
                        </button>
                    @endif
                    @if($femaleCount > 0)
                        <button type="button" class="combo-gender-tab" data-gender="female" onclick="filterComboGender('female', this)">
                            ♀ {{ __('messages.female') }} ({{ $femaleCount }})
                        </button>
                    @endif
                    @if($unisexCount > 0)
                        <button type="button" class="combo-gender-tab" data-gender="unisex" onclick="filterComboGender('unisex', this)">
                            ⚧ {{ __('messages.unisex') }} ({{ $unisexCount }})
                        </button>
                    @endif
                </div>
                <div style="position: relative; min-width: 220px; flex: 1; max-width: 340px;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-size: 0.9rem; pointer-events: none;">🔍</span>
                    <input type="text" id="comboPerfumeLiveSearch" placeholder="{{ __('messages.combo_search_placeholder') }}" autocomplete="off"
                           style="width: 100%; padding: 9px 12px 9px 34px; border-radius: 999px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-primary); font-size: 0.85rem; outline: none;">
                </div>
            </div>

            {{-- Visual Combo Box Progress Bar (Mini Bottle Slots) --}}
            <div id="comboSlotVisualWrap" style="margin-bottom: 14px; padding: 12px 14px; border-radius: 12px; background: var(--bg-secondary); border: 1px solid var(--border-color);">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom: 8px; gap: 8px; flex-wrap: wrap;">
                    <span style="font-size: 0.78rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-secondary);">
                        {{ __('messages.combo_box_slots_label') }}
                    </span>
                    <span id="comboSlotPercentText" style="font-size: 0.76rem; font-weight: 700; color: var(--accent-primary);">0%</span>
                </div>
                <div id="comboSlotVisualBar" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(56px, 1fr)); gap: 6px;"></div>
            </div>

            {{-- Selected Slots Summary Chips --}}
            <div class="combo-selected-chips" id="comboSelectedChips" style="display: none;"></div>

            {{-- Perfume Grid with Images (or Bottle Variation / Default Image) --}}
            <div class="combo-perfumes-grid">
                @foreach($comboPerfumes as $perfume)
                    @php
                        $hasCustomImg = !empty($perfume->image);
                        $customImgUrl = $hasCustomImg ? asset('uploads/' . $perfume->image) : '';
                        $pImg = $stickerImagesJson[$perfume->id][$firstSizeKey]
                            ?? ($hasCustomImg ? $customImgUrl : $firstVariationImg);
                        $genderVal = $perfume->gender ?: 'unisex';
                        $genderText = match($genderVal) {
                            'male' => '♂ Male',
                            'female' => '♀ Female',
                            default => '⚧ Unisex',
                        };
                    @endphp
                    <div class="combo-perfume-card"
                         data-perfume-id="{{ $perfume->id }}"
                         data-perfume-name="{{ $perfume->name }}"
                         data-search-text="{{ strtolower(trim($perfume->name . ' ' . ($perfume->notes ?? '') . ' ' . $genderVal)) }}"
                         data-gender="{{ $genderVal }}"
                         data-has-custom-img="{{ $hasCustomImg ? '1' : '0' }}"
                         data-custom-img="{{ $customImgUrl }}">
                        <div class="combo-perfume-thumb" onclick="adjustComboPerfume({{ $perfume->id }}, 1)">
                            <img src="{{ $pImg }}" alt="{{ $perfume->name }}" loading="lazy" class="combo-perfume-img">
                            <span class="combo-gender-badge combo-gender-{{ $genderVal }}">{{ $genderText }}</span>
                            <span class="combo-perfume-qty-badge" id="perfumeQtyBadge_{{ $perfume->id }}" style="display: none;">0</span>
                        </div>
                        <div class="combo-perfume-info">
                            <div class="combo-perfume-name" title="{{ $perfume->name }}">{{ $perfume->name }}</div>
                            @if($perfume->notes)
                                <div class="combo-perfume-notes" title="{{ $perfume->notes }}">{{ $perfume->notes }}</div>
                            @endif
                            <div class="combo-perfume-controls">
                                <button type="button" class="combo-qty-btn" onclick="adjustComboPerfume({{ $perfume->id }}, -1)" aria-label="Remove {{ $perfume->name }}">−</button>
                                <span class="combo-qty-val" id="perfumeQtyVal_{{ $perfume->id }}">0</span>
                                <button type="button" class="combo-qty-btn combo-qty-plus" onclick="adjustComboPerfume({{ $perfume->id }}, 1)" aria-label="Add {{ $perfume->name }}">+</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Footer Submit Bar (Sticky opaque surface so Order CTA stays crisp on scroll) --}}
            <form id="customComboAddForm" action="{{ route('cart.add-combo') }}" method="POST" class="combo-workbench-footer is-sticky-bar">
                @csrf
                <input type="hidden" name="combo_pack_id" id="comboPackIdInput" value="{{ $firstPack->id }}">
                <input type="hidden" name="bottle_type" id="comboBottleTypeInput" value="{{ $firstPackSupportsRollOn ? 'spray' : '' }}">
                <input type="hidden" name="quantity" value="1">
                <div id="comboHiddenPerfumeInputs"></div>

                <div class="combo-footer-meta">
                    <div>
                        <span style="font-size: 0.78rem; color: var(--text-muted); display: block;">{{ __('messages.combo_price') }}</span>
                        <strong id="comboFooterPrice" style="font-size: 1.3rem; color: var(--accent-primary);">৳{{ number_format((float) $firstPack->price, 2) }}</strong>
                        <span id="comboFooterDelivery" style="font-size: 0.78rem; color: var(--text-secondary); margin-left: 8px;">({{ $firstPack->delivery_charge !== null ? ((float)$firstPack->delivery_charge == 0 ? __('messages.free_delivery') : __('messages.shipping') . ' ৳' . number_format((float)$firstPack->delivery_charge, 0)) : __('messages.shipping') . ' ৳' . number_format($globalDelivery, 0) }})</span>
                    </div>
                </div>

                @php
                    $comboBuyWaEnabled = ($settings['buy_via_whatsapp_enabled'] ?? '1') === '1';
                    $comboRawWa = trim((string) ($settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '')));
                    $comboWaDigits = preg_replace('/[^0-9]/', '', $comboRawWa);
                    if (strlen($comboWaDigits) === 11 && str_starts_with($comboWaDigits, '01')) {
                        $comboWaDigits = '88' . $comboWaDigits;
                    }
                    $showComboWa = $comboBuyWaEnabled && $comboWaDigits !== '';
                    $comboBuyMsgEnabled = ($settings['buy_via_messenger_enabled'] ?? '1') === '1';
                    $comboRawMsg = trim((string) ($settings['messenger_username'] ?? ''));
                    $showComboMsg = $comboBuyMsgEnabled && $comboRawMsg !== '';
                    $comboMsgBase = $showComboMsg
                        ? (preg_match('/^https?:\/\//i', $comboRawMsg) ? rtrim($comboRawMsg, '/') : ('https://m.me/' . ltrim($comboRawMsg, '@/')))
                        : '';
                @endphp
                <div class="combo-footer-actions" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                    <button type="button" class="btn btn-outline btn-sm btn-autofill-combo" onclick="autoFillPopularCombo()">{{ __('messages.auto_fill_top_picks') }}</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="clearComboSelections()">{{ __('messages.reset') }}</button>
                    @if($showComboWa)
                        <button type="button" onclick="orderComboViaChat('whatsapp')" class="btn btn-sm btn-chat-wa" style="padding: 10px 14px; font-size: 0.84rem;">
                            🟢 {{ app()->getLocale() === 'bn' ? __('messages.buy_via_whatsapp') : ($settings['buy_via_whatsapp_label'] ?? __('messages.buy_via_whatsapp')) }}
                        </button>
                    @endif
                    @if($showComboMsg)
                        <button type="button" onclick="orderComboViaChat('messenger')" class="btn btn-sm btn-chat-msg" style="padding: 10px 14px; font-size: 0.84rem;">
                            🔵 {{ app()->getLocale() === 'bn' ? __('messages.buy_via_messenger') : ($settings['buy_via_messenger_label'] ?? __('messages.buy_via_messenger')) }}
                        </button>
                    @endif
                    <button type="submit" id="comboAddSubmitBtn" class="btn btn-primary" disabled style="padding: 13px 28px; font-weight: 700;">
                        {{ __('messages.select_perfumes_to_order', ['count' => $firstPack->item_count]) }}
                    </button>
                </div>
            </form>

            {{-- SHAREABLE CUSTOM COMBO LINK BAR --}}
            <div class="offer-share-box" style="margin-top: 16px;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <div style="font-size:0.86rem; font-weight:800; color:var(--text-primary);">
                        🔗 {{ __('messages.offers_share_section_title') }}
                    </div>
                    <span id="comboShareCustomBadge" class="offer-slot-rule-chip" style="display:none; background:rgba(16,185,129,0.16); color:#10b981; border-color:rgba(16,185,129,0.35);">
                        ✓ Customized Link Ready
                    </span>
                </div>
                <p style="margin:0; font-size:0.78rem; color:var(--text-secondary); line-height:1.5;">
                    {{ __('messages.offers_share_section_sub') }}
                </p>
                <div class="offer-share-input-row">
                    <input type="text" readonly id="comboLiveShareUrl" class="form-control" value="{{ $comboShareBaseUrl }}" onclick="this.select()" aria-label="Shareable custom combo link">
                    <button type="button" id="comboCopyLinkBtn" class="btn btn-primary btn-sm" style="white-space:nowrap; font-weight:700; padding:8px 14px;" onclick="copyComboShareLink(this)">
                        📋 {{ __('messages.offers_copy_share_link') }}
                    </button>
                </div>
                <div class="offer-share-actions">
                    <a href="#" id="comboShareWhatsappBtn" target="_blank" rel="noopener" class="offer-share-wa-btn">
                        💬 {{ __('messages.offers_share_whatsapp') }}
                    </a>
                    <button type="button" class="btn btn-outline btn-sm" style="padding:8px 14px; font-size:0.8rem; font-weight:700;" onclick="nativeShareCombo()">
                        📤 {{ __('messages.offers_share_native') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
    (function () {
        let activePackId = {{ $firstPack->id }};
        let activePackTarget = {{ $firstPack->item_count }};
        let activePackName = @json($firstPack->name);
        let activePackSize = @json($firstPack->bottle_size);
        let activePackPrice = {{ (float) $firstPack->price }};
        let activePackSupportsRollOn = {{ $firstPackSupportsRollOn ? 'true' : 'false' }};
        let activeComboBottleType = activePackSupportsRollOn ? 'spray' : '';
        const variationImages = @json($variationImagesJson);
        const stickerImages = @json($stickerImagesJson);
        const defaultFallbackImg = @json($defaultImgUrl);
        const COMBO_SHARE_BASE = @json($comboShareBaseUrl);
        const IS_DEDICATED_COMBO_PAGE = {{ $isDedicatedComboPage ? 'true' : 'false' }};
        const SHARED_COMBO_DATA = @json($sharedComboPayload);
        const COMBO_LINK_COPIED_MSG = @json(__('messages.offers_link_copied'));
        const selectedPerfumes = {}; // { perfumeId: { name, qty } }

        function buildComboShareUrl() {
            const params = new URLSearchParams();
            if (activePackId) {
                params.set('pack', String(activePackId));
            }
            if (activePackSupportsRollOn && activeComboBottleType === 'roll_on') {
                params.set('b', 'r');
            }
            const entries = Object.entries(selectedPerfumes);
            if (entries.length > 0) {
                params.set('p', entries.map(([pid, item]) => `${pid}:${item.qty}`).join(','));
            }
            const qs = params.toString();
            return qs ? `${COMBO_SHARE_BASE}?${qs}` : COMBO_SHARE_BASE;
        }

        function syncComboShareUI(pushHistory) {
            const url = buildComboShareUrl();
            const input = document.getElementById('comboLiveShareUrl');
            const waBtn = document.getElementById('comboShareWhatsappBtn');
            const badge = document.getElementById('comboShareCustomBadge');
            const entries = Object.values(selectedPerfumes);

            if (input) input.value = url;
            if (badge) badge.style.display = (entries.length > 0 || activeComboBottleType === 'roll_on') ? 'inline-flex' : 'none';

            if (waBtn) {
                const bottleLabel = (activePackSupportsRollOn && activeComboBottleType === 'roll_on') ? 'Roll-on' : 'Spray';
                let msg = `🧪 ${activePackName} (${activePackSize}, ${bottleLabel}) — ৳${Math.round(activePackPrice)}`;
                if (entries.length > 0) {
                    msg += '\n\n' + entries.map(i => `• ${i.name}${i.qty > 1 ? ' ×' + i.qty : ''}`).join('\n');
                }
                msg += `\n\n👉 ${url}`;
                waBtn.href = `https://wa.me/?text=${encodeURIComponent(msg)}`;
            }

            if (pushHistory && IS_DEDICATED_COMBO_PAGE && window.history && window.history.replaceState) {
                try { window.history.replaceState({}, '', url); } catch (e) {}
            }
        }

        window.copyComboShareLink = function (btn) {
            const url = buildComboShareUrl();
            const done = () => {
                if (btn) {
                    const orig = btn.innerHTML;
                    btn.textContent = '✓ ' + COMBO_LINK_COPIED_MSG;
                    setTimeout(() => { btn.innerHTML = orig; }, 2000);
                }
                if (typeof showToast === 'function') showToast(COMBO_LINK_COPIED_MSG, 'success');
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done).catch(() => {
                    const inp = document.getElementById('comboLiveShareUrl');
                    if (inp) { inp.select(); document.execCommand('copy'); }
                    done();
                });
            } else {
                const inp = document.getElementById('comboLiveShareUrl');
                if (inp) { inp.select(); document.execCommand('copy'); }
                done();
            }
        };

        window.nativeShareCombo = function () {
            const url = buildComboShareUrl();
            if (navigator.share) {
                navigator.share({
                    title: activePackName,
                    text: `🧪 ${activePackName} — ৳${Math.round(activePackPrice)}`,
                    url: url,
                }).catch(() => {});
            } else {
                copyComboShareLink(document.getElementById('comboCopyLinkBtn'));
            }
        };

        window.setComboBottleType = function (type, skipHistory) {
            const normalized = activePackSupportsRollOn
                ? (type === 'roll_on' ? 'roll_on' : 'spray')
                : '';
            activeComboBottleType = normalized;
            const hiddenInput = document.getElementById('comboBottleTypeInput');
            if (hiddenInput) hiddenInput.value = normalized;
            const wrap = document.getElementById('comboBottleTypeWrap');
            if (wrap) {
                wrap.querySelectorAll('.bottle-type-option').forEach(opt => {
                    const isSel = opt.dataset.comboBottleOption === (normalized || 'spray');
                    opt.classList.toggle('is-selected', isSel);
                    const radio = opt.querySelector('input[type="radio"]');
                    if (radio) radio.checked = isSel;
                });
            }
            syncComboShareUI(!skipHistory);
        };

        window.selectBottleVariation = function (varKey, matchingPackId) {
            document.querySelectorAll('.combo-variation-pill').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.variationKey === varKey);
            });

            updatePerfumeImagesForSize(varKey);

            if (matchingPackId) {
                selectComboPack(matchingPackId);
            }
        };

        function updatePerfumeImagesForSize(sizeKey) {
            const fallbackUrl = variationImages[sizeKey] || defaultFallbackImg;
            document.querySelectorAll('.combo-perfume-card').forEach(card => {
                const img = card.querySelector('.combo-perfume-img');
                if (!img) return;
                const pid = card.dataset.perfumeId;
                const customImg = card.dataset.customImg || '';
                const generatedUrl = stickerImages[pid] && stickerImages[pid][sizeKey] ? stickerImages[pid][sizeKey] : '';
                img.src = generatedUrl || customImg || fallbackUrl;
            });
        }

        let activeComboGender = 'all';

        function applyComboPerfumeFilters() {
            const q = (document.getElementById('comboPerfumeLiveSearch')?.value || '').trim().toLowerCase();
            document.querySelectorAll('.combo-perfume-card').forEach(card => {
                const cardGender = card.dataset.gender || 'unisex';
                const genderOk = activeComboGender === 'all' || cardGender === activeComboGender;
                const textOk = !q || (card.dataset.searchText || '').includes(q);
                card.style.display = (genderOk && textOk) ? 'flex' : 'none';
            });
        }

        document.getElementById('comboPerfumeLiveSearch')?.addEventListener('input', applyComboPerfumeFilters);

        window.filterComboGender = function (gender, btn) {
            activeComboGender = gender || 'all';
            document.querySelectorAll('.combo-gender-tab').forEach(b => b.classList.remove('active'));
            if (btn) btn.classList.add('active');
            applyComboPerfumeFilters();
        };

        window.orderComboViaChat = function (channel) {
            const entries = Object.values(selectedPerfumes);
            const listText = entries.length > 0
                ? entries.map(i => `${i.name} ×${i.qty}`).join(', ')
                : '(Not selected yet)';
            const bottleLine = `\nBottle Type: ${activePackSupportsRollOn && activeComboBottleType === 'roll_on' ? 'Roll-on' : 'Spray'}`;
            const customShareUrl = buildComboShareUrl();
            const message = `Assalamu Alaikum! I want to order a Custom Combo:\nPack: ${activePackName} (${activePackSize})${bottleLine}\nPrice: ৳${activePackPrice.toFixed(0)}\nPerfumes: ${listText}\nLink: ${customShareUrl}`;

            // Track deduplicated Meta Pixel + Server CAPI Contact event for Custom Combo chat buyers
            try {
                const comboChatEventId = 'chat_' + channel + '_combo_' + activePackId + '_' + Date.now() + '_' + Math.floor(Math.random() * 10000);
                const comboId = 'combo_' + activePackId;
                if (typeof fbq === 'function') {
                    fbq('track', 'Contact', {
                        content_name: activePackName,
                        content_ids: [comboId],
                        contents: [{ id: comboId, quantity: 1, item_price: Number(activePackPrice) }],
                        content_type: 'product',
                        value: Number(activePackPrice),
                        currency: 'BDT',
                        contact_channel: channel
                    }, { eventID: comboChatEventId });
                }
                fetch('{{ route("api.meta.chat-order") }}', {
                    method: 'POST',
                    keepalive: true,
                    headers: Object.assign({
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }, window.sendMetaHeaders ? window.sendMetaHeaders() : {}),
                    body: JSON.stringify({
                        channel: channel,
                        event_id: comboChatEventId,
                        product_id: comboId,
                        product_name: activePackName,
                        value: Number(activePackPrice),
                        quantity: 1
                    })
                }).catch(() => {});
            } catch (e) {}

            if (channel === 'whatsapp' && '{{ $comboWaDigits ?? '' }}' !== '') {
                window.open('https://wa.me/{{ $comboWaDigits ?? '' }}?text=' + encodeURIComponent(message), '_blank', 'noopener');
            } else if (channel === 'messenger' && '{{ $comboMsgBase ?? '' }}' !== '') {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(message).catch(() => {});
                }
                if (typeof showToast === 'function') {
                    showToast(@json(__('messages.combo_details_copied')), 'info');
                }
                const base = '{{ $comboMsgBase ?? '' }}';
                window.open(base + (base.includes('?') ? '&' : '?') + 'text=' + encodeURIComponent(message), '_blank', 'noopener');
            }
        };

        window.selectComboPack = function (packId, skipScroll) {
            const card = document.querySelector(`.combo-pack-card[data-pack-id="${packId}"]`);
            if (!card) return;

            activePackId = packId;
            activePackTarget = parseInt(card.dataset.packCount || '1', 10);
            activePackName = card.dataset.packName || 'Custom Combo';
            activePackSize = card.dataset.packSize || '';
            const sizeKey = card.dataset.packSizeKey || '';
            activePackPrice = parseFloat(card.dataset.packPrice || '0');
            const deliveryText = card.dataset.packDelivery || '';
            activePackSupportsRollOn = card.dataset.supportsRollOn === '1';

            const bottleGrid = document.getElementById('comboBottleTypeGrid');
            const rollOnOpt = document.getElementById('comboBottleTypeRollOnOption');
            const defaultPill = document.getElementById('comboBottleTypeSprayDefaultPill');
            const hintEl = document.getElementById('comboBottleTypeHint');
            if (bottleGrid) {
                bottleGrid.classList.toggle('is-single-option', !activePackSupportsRollOn);
            }
            if (rollOnOpt) {
                rollOnOpt.style.display = activePackSupportsRollOn ? 'flex' : 'none';
            }
            if (defaultPill) {
                defaultPill.style.display = activePackSupportsRollOn ? 'inline-flex' : 'none';
            }
            if (hintEl) {
                hintEl.textContent = activePackSupportsRollOn
                    ? @json(__('messages.bottle_type_combo_hint'))
                    : @json(__('messages.bottle_type_combo_spray_only_hint'));
            }
            window.setComboBottleType(activePackSupportsRollOn ? (activeComboBottleType || 'spray') : '', !!skipScroll);

            document.querySelectorAll('.combo-pack-card').forEach(c => {
                const isThis = parseInt(c.dataset.packId, 10) === packId;
                c.classList.toggle('is-selected', isThis);
                const btn = c.querySelector('.combo-select-pack-btn');
                if (btn) {
                    btn.classList.toggle('btn-primary', isThis);
                    btn.classList.toggle('btn-outline', !isThis);
                    btn.textContent = isThis ? @json(__('messages.selected_pack')) : @json(__('messages.select_this_pack'));
                }
            });

            document.querySelectorAll('.combo-variation-pill').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.variationKey === sizeKey);
            });
            updatePerfumeImagesForSize(sizeKey);

            document.getElementById('comboPackIdInput').value = String(packId);
            document.getElementById('comboSelectedPackTitle').textContent = `${activePackName} — ${@json(__('messages.choose_perfumes'))} ${activePackTarget} ${@json(__('messages.perfumes_word'))} (${activePackSize})`;
            document.getElementById('comboProgressTarget').textContent = String(activePackTarget);
            document.getElementById('comboFooterPrice').textContent = '৳' + activePackPrice.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            document.getElementById('comboFooterDelivery').textContent = deliveryText ? `(${deliveryText})` : '';

            // Trim excess selections if switching to a smaller pack
            let total = getTotalSelected();
            if (total > activePackTarget) {
                const keys = Object.keys(selectedPerfumes);
                for (let i = keys.length - 1; i >= 0 && total > activePackTarget; i--) {
                    const k = keys[i];
                    const take = Math.min(selectedPerfumes[k].qty, total - activePackTarget);
                    selectedPerfumes[k].qty -= take;
                    total -= take;
                    if (selectedPerfumes[k].qty <= 0) delete selectedPerfumes[k];
                }
            }

            syncComboUI(!skipScroll);
            if (!skipScroll) {
                document.getElementById('comboWorkbench')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        };

        window.adjustComboPerfume = function (perfumeId, delta) {
            const card = document.querySelector(`.combo-perfume-card[data-perfume-id="${perfumeId}"]`);
            if (!card) return;
            const name = card.dataset.perfumeName || 'Perfume';
            const currentTotal = getTotalSelected();
            const currentQty = selectedPerfumes[perfumeId]?.qty || 0;

            if (delta > 0) {
                if (currentTotal >= activePackTarget) {
                    if (typeof showToast === 'function') {
                        showToast(@json(__('messages.pack_limit_reached', ['count' => '__N__'])).replace('__N__', String(activePackTarget)), 'info');
                    }
                    return;
                }
                selectedPerfumes[perfumeId] = { name, qty: currentQty + 1 };
            } else if (delta < 0 && currentQty > 0) {
                if (currentQty === 1) {
                    delete selectedPerfumes[perfumeId];
                } else {
                    selectedPerfumes[perfumeId].qty = currentQty - 1;
                }
            }

            syncComboUI();
        };

        window.clearComboSelections = function () {
            Object.keys(selectedPerfumes).forEach(k => delete selectedPerfumes[k]);
            const sharedBanner = document.getElementById('comboSharedLoadedBanner');
            if (sharedBanner) sharedBanner.style.display = 'none';
            syncComboUI(true);
        };

        window.autoFillPopularCombo = function () {
            let remaining = Math.max(0, activePackTarget - getTotalSelected());
            if (remaining <= 0) {
                if (typeof showToast === 'function') {
                    showToast(@json(__('messages.combo_already_full')), 'info');
                }
                return;
            }
            const visibleCards = Array.from(document.querySelectorAll('.combo-perfume-card'))
                .filter(c => c.style.display !== 'none');
            const pool = visibleCards.length > 0
                ? visibleCards
                : Array.from(document.querySelectorAll('.combo-perfume-card'));

            // First pass: pick distinct scents not yet selected
            for (const card of pool) {
                if (remaining <= 0) break;
                const pid = card.dataset.perfumeId;
                const name = card.dataset.perfumeName || 'Perfume';
                if (!selectedPerfumes[pid]) {
                    selectedPerfumes[pid] = { name, qty: 1 };
                    remaining--;
                }
            }
            // Second pass: top up if pack size exceeds visible unique pool
            let idx = 0;
            while (remaining > 0 && pool.length > 0) {
                const card = pool[idx % pool.length];
                const pid = card.dataset.perfumeId;
                const name = card.dataset.perfumeName || 'Perfume';
                const curr = selectedPerfumes[pid]?.qty || 0;
                selectedPerfumes[pid] = { name, qty: curr + 1 };
                remaining--;
                idx++;
            }
            syncComboUI();
        };

        function getTotalSelected() {
            return Object.values(selectedPerfumes).reduce((sum, item) => sum + item.qty, 0);
        }

        function syncComboUI(pushHistory = true) {
            const total = getTotalSelected();
            const remaining = Math.max(0, activePackTarget - total);
            const isComplete = total === activePackTarget;

            document.getElementById('comboProgressCount').textContent = String(total);
            const pill = document.getElementById('comboProgressPill');
            if (pill) pill.classList.toggle('is-complete', isComplete);

            document.querySelectorAll('.combo-perfume-card').forEach(card => {
                const pid = card.dataset.perfumeId;
                const qty = selectedPerfumes[pid]?.qty || 0;
                card.classList.toggle('is-picked', qty > 0);
                const valEl = document.getElementById('perfumeQtyVal_' + pid);
                const badgeEl = document.getElementById('perfumeQtyBadge_' + pid);
                if (valEl) valEl.textContent = String(qty);
                if (badgeEl) {
                    badgeEl.textContent = String(qty);
                    badgeEl.style.display = qty > 0 ? 'inline-flex' : 'none';
                }
            });

            const chipsWrap = document.getElementById('comboSelectedChips');
            const hiddenWrap = document.getElementById('comboHiddenPerfumeInputs');
            const slotBar = document.getElementById('comboSlotVisualBar');
            const slotPctEl = document.getElementById('comboSlotPercentText');
            chipsWrap.innerHTML = '';
            hiddenWrap.innerHTML = '';

            const entries = Object.entries(selectedPerfumes);
            chipsWrap.style.display = entries.length > 0 ? 'flex' : 'none';

            const flatSlots = [];
            entries.forEach(([pid, item]) => {
                for (let s = 0; s < item.qty; s++) {
                    flatSlots.push({ pid, name: item.name });
                }
            });

            if (slotBar) {
                slotBar.innerHTML = '';
                const pct = activePackTarget > 0 ? Math.min(100, Math.round((total / activePackTarget) * 100)) : 0;
                if (slotPctEl) {
                    slotPctEl.textContent = `${total}/${activePackTarget} (${pct}%)`;
                    slotPctEl.style.color = isComplete ? '#34d399' : 'var(--accent-primary)';
                }
                for (let idx = 0; idx < activePackTarget; idx++) {
                    const slotItem = flatSlots[idx] || null;
                    const slotEl = document.createElement('div');
                    slotEl.style.cssText = slotItem
                        ? 'padding:6px 6px; border-radius:8px; background:linear-gradient(135deg, rgba(16,185,129,0.18), rgba(124,58,237,0.18)); border:1px solid rgba(16,185,129,0.5); text-align:center; font-size:0.7rem; font-weight:700; color:var(--text-primary); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; cursor:pointer;'
                        : 'padding:6px 6px; border-radius:8px; background:var(--bg-card); border:1px dashed var(--border-color); text-align:center; font-size:0.7rem; font-weight:600; color:var(--text-muted);';
                    if (slotItem) {
                        const shortLabel = slotItem.name.length > 10 ? slotItem.name.slice(0, 9) + '…' : slotItem.name;
                        slotEl.textContent = '🧴 ' + shortLabel;
                        slotEl.title = `${slotItem.name} (click to remove 1)`;
                        slotEl.onclick = () => adjustComboPerfume(slotItem.pid, -1);
                    } else {
                        slotEl.textContent = `#${idx + 1}`;
                    }
                    slotBar.appendChild(slotEl);
                }
            }

            entries.forEach(([pid, item]) => {
                const chip = document.createElement('span');
                chip.className = 'combo-chip';
                chip.innerHTML = `${escapeComboHtml(item.name)} <strong>×${item.qty}</strong> <button type="button" onclick="adjustComboPerfume(${pid}, -1)" aria-label="Decrease">×</button>`;
                chipsWrap.appendChild(chip);

                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `perfumes[${pid}]`;
                input.value = String(item.qty);
                hiddenWrap.appendChild(input);
            });

            const submitBtn = document.getElementById('comboAddSubmitBtn');
            if (submitBtn) {
                submitBtn.disabled = !isComplete;
                const priceText = activePackPrice.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const tplOne = @json(__('messages.select_more_perfume', ['count' => '__N__']));
                const tplMany = @json(__('messages.select_more_perfumes', ['count' => '__N__']));
                submitBtn.textContent = isComplete
                    ? (@json(__('messages.order_combo_now')) + ' — ৳' + priceText)
                    : (remaining === 1 ? tplOne : tplMany).replace('__N__', String(remaining));
            }
            syncComboShareUI(pushHistory);
        }

        function escapeComboHtml(str) {
            const d = document.createElement('div');
            d.textContent = str;
            return d.innerHTML;
        }

        document.getElementById('customComboAddForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (getTotalSelected() !== activePackTarget) return;

            const form = e.target;
            const btn = document.getElementById('comboAddSubmitBtn');
            const origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = @json(__('messages.adding_combo'));

            const formData = new FormData(form);
            try {
                const metaFbc = window.getMetaFbc ? window.getMetaFbc() : null;
                const metaFbp = window.getMetaFbp ? window.getMetaFbp() : null;
                const metaFbclid = window.getMetaFbclid ? window.getMetaFbclid() : null;
                if (metaFbc && !formData.has('fbc')) formData.append('fbc', metaFbc);
                if (metaFbp && !formData.has('fbp')) formData.append('fbp', metaFbp);
                if (metaFbclid && !formData.has('fbclid')) formData.append('fbclid', metaFbclid);
            } catch (err) {}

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
                if (data.success) {
                    if (typeof fbq === 'function' && data.product) {
                        const eventOptions = data.event_id ? { eventID: data.event_id } : {};
                        const qty = Number(data.product.quantity || 1);
                        const unitPrice = Number(data.product.price || 0);
                        fbq('track', 'AddToCart', {
                            content_name: data.product.name,
                            content_category: data.product.category || 'Custom Perfume Combo',
                            content_ids: [String(data.product.id)],
                            contents: [{ id: String(data.product.id), quantity: qty, item_price: unitPrice }],
                            content_type: 'product',
                            num_items: qty,
                            value: data.product.total,
                            currency: 'BDT'
                        }, eventOptions);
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
                                item_category: data.product.category || 'Custom Perfume Combo',
                                price: unitPrice,
                                quantity: qty
                            }]
                        });
                    }
                    if (typeof openCheckoutSidebar === 'function') {
                        openCheckoutSidebar();
                    } else {
                        window.location.href = '{{ route("cart.index") }}';
                    }
                } else {
                    alert(data.message || 'Could not add custom combo to cart.');
                }
            })
            .catch(() => {
                alert('Network error. Please try again.');
            })
            .finally(() => {
                btn.disabled = getTotalSelected() !== activePackTarget;
                btn.textContent = origText;
            });
        });

        // Hydrate any shared custom combo from URL (?pack=...&b=...&p=...)
        if (SHARED_COMBO_DATA && SHARED_COMBO_DATA.is_shared) {
            if (SHARED_COMBO_DATA.pack_id) {
                selectComboPack(Number(SHARED_COMBO_DATA.pack_id), true);
            }
            if (SHARED_COMBO_DATA.bottle_type) {
                setComboBottleType(SHARED_COMBO_DATA.bottle_type, true);
            }
            if (Array.isArray(SHARED_COMBO_DATA.perfumes)) {
                SHARED_COMBO_DATA.perfumes.forEach(item => {
                    if (item && item.id && item.qty > 0) {
                        selectedPerfumes[String(item.id)] = {
                            name: item.name || 'Perfume',
                            qty: Number(item.qty),
                        };
                    }
                });
            }
        }

        syncComboUI(false);
    })();
</script>
@endif
