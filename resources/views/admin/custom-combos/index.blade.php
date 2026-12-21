@extends('admin.layouts.app')
@section('title', 'Custom Combos')
@section('page_title', 'Custom Perfume Combo Builder')

@section('content')
@php
    $comboEnabled = ($settings['custom_combo_enabled'] ?? '1') === '1';
    $regularMockupEnabled = ($settings['regular_product_bottle_mockup_enabled'] ?? '0') === '1';
    $defaultImgPath = $settings['custom_combo_default_perfume_image'] ?? null;
    $defaultImgUrl = $defaultImgPath ? asset('uploads/' . $defaultImgPath) : \App\Models\ComboPerfume::fallbackPlaceholderDataUri();
    $variationMap = ($variations ?? collect())->keyBy(fn($v) => strtolower(trim($v->name)));
@endphp

<div style="display: flex; flex-direction: column; gap: 24px;">

    @if($errors->any())
        <div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; padding: 12px 16px; border-radius: 8px; font-size: 0.88rem;">
            <strong>⚠️ Please fix the following errors:</strong>
            <ul style="margin: 6px 0 0 18px; padding: 0;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 1. SECTION SETTINGS & DEFAULT IMAGE --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div>
                <h3 style="margin: 0; font-size: 1.05rem;">🧪 Custom Combo Storefront Page & Default Image</h3>
                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.83rem;">
                    Control whether the dedicated Customise Combo page & product-page buttons are active, and set the fallback image used when a perfume has no custom image.
                </p>
            </div>
            <span style="font-size: 0.8rem; font-weight: 700; padding: 5px 12px; border-radius: 999px; background: {{ $comboEnabled ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)' }}; color: {{ $comboEnabled ? '#34d399' : '#fca5a5' }};">
                {{ $comboEnabled ? 'Active (/custom-combo)' : 'Disabled' }}
            </span>
        </div>
        <div class="admin-card-body">
            <form action="{{ route('admin.custom-combos.settings') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="form-row">
                    <div class="form-group">
                        <label for="custom_combo_section_title">Section Title</label>
                        <input type="text" id="custom_combo_section_title" name="custom_combo_section_title" class="form-control"
                               value="{{ $settings['custom_combo_section_title'] ?? 'Customise Your Perfume Combo' }}"
                               placeholder="Customise Your Perfume Combo">
                    </div>
                    <div class="form-group">
                        <label for="custom_combo_section_subtitle">Section Subtitle</label>
                        <input type="text" id="custom_combo_section_subtitle" name="custom_combo_section_subtitle" class="form-control"
                               value="{{ $settings['custom_combo_section_subtitle'] ?? 'Pick your bottle pack (8 pcs 6ml, 4 pcs 15ml, 2 pcs 30ml) and choose your favourite scents.' }}"
                               placeholder="Choose your pack size and perfumes...">
                    </div>
                </div>

                <div class="form-row" style="align-items: center;">
                    <div class="form-group">
                        <label for="default_perfume_image">Default Perfume Image <small style="color: var(--text-muted);">(Used when no perfume image is uploaded)</small></label>
                        <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                            <img src="{{ $defaultImgUrl }}" alt="Default Perfume Image"
                                 style="width: 72px; height: 72px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-tertiary);">
                            <div style="flex: 1; min-width: 220px;">
                                <input type="file" id="default_perfume_image" name="default_perfume_image" class="form-control" accept="image/*">
                                @if($defaultImgPath)
                                    <label style="display: inline-flex; align-items: center; gap: 6px; margin-top: 6px; font-size: 0.78rem; color: #fca5a5; cursor: pointer;">
                                        <input type="checkbox" name="remove_default_image" value="1" style="accent-color: #ef4444;">
                                        Remove uploaded default image (revert to built-in bottle icon)
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; align-items: flex-end; justify-content: center; gap: 10px;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; color: #fff;">
                            <input type="hidden" name="custom_combo_enabled" value="0">
                            <input type="checkbox" name="custom_combo_enabled" value="1" {{ $comboEnabled ? 'checked' : '' }} style="width: 18px; height: 18px; accent-color: #10b981;">
                            Show Section on Home Page
                        </label>
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; color: #cbd5e1; font-size: 0.86rem;" title="Off by default. Turn on to allow Sticker-on-Bottle generation on Regular Product pages.">
                            <input type="hidden" name="regular_product_bottle_mockup_enabled" value="0">
                            <input type="checkbox" name="regular_product_bottle_mockup_enabled" value="1" {{ $regularMockupEnabled ? 'checked' : '' }} style="width: 17px; height: 17px; accent-color: #a855f7;">
                            Enable Bottle Sticker Generator for Regular Products
                        </label>
                        <button type="submit" class="btn btn-primary">💾 Save Section Settings</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 1.5 BOTTLE VARIATIONS (6ml, 15ml, 30ml, etc. WITH IMAGES) --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <h3 style="margin: 0; font-size: 1.05rem;">🍾 Bottle Variations ({{ $variations->count() }})</h3>
                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.83rem;">
                    Add bottle sizes like <strong>6ml</strong>, <strong>15ml</strong>, <strong>30ml</strong> with bottle images. Used on pack options and shown to customers when choosing sizes.
                </p>
            </div>
        </div>
        <div class="admin-card-body">
            {{-- Add Variation Form --}}
            <form action="{{ route('admin.custom-combos.variations.store') }}" method="POST" enctype="multipart/form-data"
                  style="background: rgba(168, 85, 247, 0.06); border: 1px solid rgba(168, 85, 247, 0.25); border-radius: 10px; padding: 16px; margin-bottom: 20px;">
                @csrf
                <h4 style="margin: 0 0 12px; font-size: 0.95rem; color: #c4b5fd;">+ Add Bottle Variation</h4>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; align-items: end;">
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Variation Name / Size *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. 6ml, 15ml, 30ml, 50ml" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Description (Optional)</label>
                        <input type="text" name="description" class="form-control" placeholder="e.g. Pocket spray bottle">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Base Bottle Image <small style="color:#a78bfa;">(Auto-detects black sticker area)</small></label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                    <div style="display: flex; align-items: center; gap: 12px; justify-content: flex-end;">
                        <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; cursor: pointer;">
                            <input type="checkbox" name="is_active" value="1" checked style="accent-color: #10b981;">
                            Active
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">+ Add Variation</button>
                    </div>
                </div>
            </form>

            {{-- Existing Variations Grid --}}
            @if($variations->count() > 0)
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px;">
                    @foreach($variations as $variation)
                        @php
                            $box = $variation->getLabelBox();
                        @endphp
                        <div style="background: var(--bg-tertiary); border: 1px solid {{ $variation->is_active ? 'var(--border-color)' : 'rgba(239,68,68,0.35)' }}; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; opacity: {{ $variation->is_active ? '1' : '0.68' }};">
                            <div style="position: relative; aspect-ratio: 3 / 4; background: #0b0f17; overflow: hidden;">
                                <img src="{{ $variation->getImageUrl($defaultImgPath) }}" alt="{{ $variation->name }}"
                                     style="width: 100%; height: 100%; object-fit: contain; padding: 6px; display: block;">
                                @if($variation->image && $box)
                                    <div title="Detected sticker box ({{ $box['x'] }}%, {{ $box['y'] }}%, {{ $box['w'] }}% × {{ $box['h'] }}%)"
                                         style="position: absolute; left: calc(6px + (100% - 12px) * {{ $box['x'] / 100 }}); top: calc(6px + (100% - 12px) * {{ $box['y'] / 100 }}); width: calc((100% - 12px) * {{ $box['w'] / 100 }}); height: calc((100% - 12px) * {{ $box['h'] / 100 }}); border: 1.5px dashed rgba(16, 185, 129, 0.85); background: rgba(16, 185, 129, 0.08); pointer-events: none;"></div>
                                @endif
                                <span style="position: absolute; top: 8px; left: 8px; font-size: 0.75rem; font-weight: 800; padding: 3px 10px; border-radius: 999px; background: rgba(16, 185, 129, 0.9); color: #000;">
                                    {{ $variation->name }}
                                </span>
                                <span style="position: absolute; top: 8px; right: 8px; font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(0,0,0,0.72); color: #fff;">
                                    #{{ $variation->sort_order }}
                                </span>
                                @if($box)
                                    <span style="position: absolute; bottom: 8px; left: 8px; font-size: 0.66rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.5); color: #6ee7b7;">
                                        ✓ Black Area Locked
                                    </span>
                                @endif
                            </div>
                            <div style="padding: 12px; display: flex; flex-direction: column; gap: 8px; flex: 1;">
                                <form action="{{ route('admin.custom-combos.variations.update', $variation) }}" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 8px;">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="name" value="{{ $variation->name }}" class="form-control" style="padding: 6px 8px; font-size: 0.84rem; font-weight: 700;" required>
                                    <input type="text" name="description" value="{{ $variation->description }}" placeholder="Description (optional)" class="form-control" style="padding: 6px 8px; font-size: 0.8rem;">
                                    <input type="file" name="image" accept="image/*" class="form-control" style="padding: 4px 6px; font-size: 0.75rem;">
                                    @if($variation->image)
                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap;">
                                            <label style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.72rem; color: #6ee7b7; cursor: pointer;">
                                                <input type="checkbox" name="auto_detect" value="1" style="accent-color: #10b981;">
                                                Auto-detect black area
                                            </label>
                                            <label style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.72rem; color: #fca5a5; cursor: pointer;">
                                                <input type="checkbox" name="remove_image" value="1" style="accent-color: #ef4444;">
                                                Remove image
                                            </label>
                                        </div>
                                        <details style="font-size: 0.72rem; color: var(--text-muted); background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 6px; padding: 6px 8px;">
                                            <summary style="cursor: pointer; color: #cbd5e1; font-weight: 600;">Fine-Tune Sticker Coordinates (%)</summary>
                                            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px; margin-top: 6px;">
                                                <label>X% <input type="number" step="0.1" min="0" max="100" name="label_x" value="{{ $variation->label_x }}" class="form-control" style="padding: 3px 6px; font-size: 0.74rem;"></label>
                                                <label>Y% <input type="number" step="0.1" min="0" max="100" name="label_y" value="{{ $variation->label_y }}" class="form-control" style="padding: 3px 6px; font-size: 0.74rem;"></label>
                                                <label>W% <input type="number" step="0.1" min="1" max="100" name="label_w" value="{{ $variation->label_w }}" class="form-control" style="padding: 3px 6px; font-size: 0.74rem;"></label>
                                                <label>H% <input type="number" step="0.1" min="1" max="100" name="label_h" value="{{ $variation->label_h }}" class="form-control" style="padding: 3px 6px; font-size: 0.74rem;"></label>
                                            </div>
                                        </details>
                                    @endif
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <label style="font-size: 0.75rem; color: var(--text-muted);">Serial:</label>
                                        <input type="number" name="sort_order" value="{{ $variation->sort_order }}" min="0" class="form-control" style="width: 65px; padding: 4px 6px; font-size: 0.8rem;">
                                        <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.78rem; margin-left: auto; cursor: pointer;">
                                            <input type="checkbox" name="is_active" value="1" {{ $variation->is_active ? 'checked' : '' }} style="accent-color: #10b981;">
                                            Active
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-outline btn-sm" style="width: 100%; font-size: 0.78rem;">💾 Save</button>
                                </form>
                                <form action="{{ route('admin.custom-combos.variations.destroy', $variation) }}" method="POST" onsubmit="return confirm('Delete this bottle variation?');" style="margin-top: auto;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm" style="width: 100%; font-size: 0.75rem;">🗑️ Delete</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <datalist id="bottleVariationOptions">
        @foreach($variations as $variation)
            <option value="{{ $variation->name }}">
        @endforeach
    </datalist>

    {{-- 2. COMBO PACKS (8 pcs 6ml, 4 pcs 15ml, 2 pcs 30ml, etc.) --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color);">
            <h3 style="margin: 0; font-size: 1.05rem;">📦 Combo Pack Options ({{ $packs->count() }})</h3>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.83rem;">
                Create or customize packs like <strong>8 Pcs 6ml</strong>, <strong>4 Pcs 15ml</strong>, <strong>2 Pcs 30ml</strong> with editable price, delivery charge, and pack image.
            </p>
        </div>
        <div class="admin-card-body">
            {{-- Add New Pack Form --}}
            <form action="{{ route('admin.custom-combos.packs.store') }}" method="POST" enctype="multipart/form-data"
                  style="background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 10px; padding: 16px; margin-bottom: 22px;">
                @csrf
                <h4 style="margin: 0 0 12px; font-size: 0.95rem; color: #34d399;">+ Add New Combo Pack</h4>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px;">
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Pack Title *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. 8 Pcs 6ml Custom Combo" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Bottle Size *</label>
                        <input type="text" name="bottle_size" list="bottleVariationOptions" class="form-control" placeholder="e.g. 6ml / 15ml / 30ml" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Perfume Count (Pcs) *</label>
                        <input type="number" name="item_count" class="form-control" min="1" max="50" placeholder="e.g. 8" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Price (৳) *</label>
                        <input type="number" name="price" class="form-control" step="0.01" min="0" placeholder="e.g. 999" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Original Price (৳)</label>
                        <input type="number" name="original_price" class="form-control" step="0.01" min="0" placeholder="Optional strike-through">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Delivery Charge (৳)</label>
                        <input type="number" name="delivery_charge" class="form-control" step="0.01" min="0" placeholder="Blank = Global charge">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Badge Text</label>
                        <input type="text" name="badge_text" class="form-control" placeholder="e.g. Most Popular">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.78rem; margin-bottom: 4px;">Pack Image (Optional)</label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                </div>
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 12px; flex-wrap: wrap;">
                    <input type="text" name="description" class="form-control" style="flex: 1; min-width: 240px;" placeholder="Short pack description (optional)">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; cursor: pointer;">
                        <input type="checkbox" name="is_active" value="1" checked style="accent-color: #10b981;">
                        Active
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">+ Add Combo Pack</button>
                </div>
            </form>

            {{-- Existing Packs List --}}
            <div style="display: flex; flex-direction: column; gap: 14px;">
                @foreach($packs as $pack)
                    @php
                        $matchedVar = $variationMap->get(strtolower(trim($pack->bottle_size)));
                        $packAdminThumb = $pack->image
                            ? asset('uploads/' . $pack->image)
                            : ($matchedVar && $matchedVar->image ? asset('uploads/' . $matchedVar->image) : $defaultImgUrl);
                    @endphp
                    <div style="background: var(--bg-tertiary); border: 1px solid {{ $pack->is_active ? 'var(--border-color)' : 'rgba(239,68,68,0.35)' }}; border-radius: 10px; padding: 14px;">
                        <form action="{{ route('admin.custom-combos.packs.update', $pack) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @method('PUT')
                            <div style="display: grid; grid-template-columns: 72px 1fr; gap: 14px; align-items: start;">
                                <div>
                                    <img src="{{ $packAdminThumb }}" alt="{{ $pack->name }}"
                                         style="width: 72px; height: 72px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color); display: block;">
                                    @if($pack->image)
                                        <label style="display: flex; align-items: center; gap: 4px; font-size: 0.7rem; color: #fca5a5; margin-top: 4px; cursor: pointer;">
                                            <input type="checkbox" name="remove_image" value="1" style="accent-color: #ef4444;">
                                            Remove
                                        </label>
                                    @endif
                                </div>

                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px;">
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Pack Title</label>
                                        <input type="text" name="name" value="{{ $pack->name }}" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;" required>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Size</label>
                                        <input type="text" name="bottle_size" list="bottleVariationOptions" value="{{ $pack->bottle_size }}" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;" required>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Pcs Count</label>
                                        <input type="number" name="item_count" value="{{ $pack->item_count }}" min="1" max="50" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;" required>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Price (৳)</label>
                                        <input type="number" name="price" value="{{ $pack->price }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;" required>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Original Price (৳)</label>
                                        <input type="number" name="original_price" value="{{ $pack->original_price }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;">
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Delivery Charge (৳)</label>
                                        <input type="number" name="delivery_charge" value="{{ $pack->delivery_charge }}" step="0.01" min="0" placeholder="Global" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;">
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Badge</label>
                                        <input type="text" name="badge_text" value="{{ $pack->badge_text }}" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;">
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Serial #</label>
                                        <input type="number" name="sort_order" value="{{ $pack->sort_order }}" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;">
                                    </div>
                                    <div style="grid-column: span 2;">
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Description</label>
                                        <input type="text" name="description" value="{{ $pack->description }}" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;">
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 3px;">Change Image</label>
                                        <input type="file" name="image" accept="image/*" class="form-control" style="padding: 4px 6px; font-size: 0.78rem;">
                                    </div>
                                    <div style="display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap;">
                                        <label style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.82rem; cursor: pointer;">
                                            <input type="checkbox" name="is_active" value="1" {{ $pack->is_active ? 'checked' : '' }} style="accent-color: #10b981;">
                                            Active
                                        </label>
                                        <button type="submit" class="btn btn-outline btn-sm">💾 Save</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                        <div style="display: flex; justify-content: flex-end; margin-top: 8px; border-top: 1px solid var(--border-color); padding-top: 8px;">
                            <form action="{{ route('admin.custom-combos.packs.destroy', $pack) }}" method="POST" onsubmit="return confirm('Delete this combo pack?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm" style="font-size: 0.75rem;">🗑️ Delete Pack</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- 3. PERFUME OPTIONS (WITH IMAGES OR FALLBACK DEFAULT IMAGE) --}}
    <div class="admin-card">
        <div class="admin-card-header" style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 1.05rem;">🧴 Perfume Choices for Custom Combos ({{ $perfumes->count() }})</h3>
                <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.83rem;">
                    Add perfume names with bottle stickers, sync any perfume to store products in one click, or download all images as a named ZIP.
                </p>
            </div>
            @if($perfumes->count() > 0)
                <form action="{{ route('admin.custom-combos.download-images') }}" method="GET" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 0;">
                    <select name="variation" class="form-control" style="width: auto; padding: 6px 10px; font-size: 0.8rem;">
                        <option value="">All Sizes (ZIP)</option>
                        @foreach($variations as $v)
                            @if($v->is_active)
                                <option value="{{ strtolower(trim($v->name)) }}">{{ $v->name }} Only</option>
                            @endif
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm" style="border-color: rgba(59,130,246,0.5); color: #93c5fd; font-weight: 700;">
                        📥 Download All Images (ZIP)
                    </button>
                </form>
            @endif
        </div>
        <div class="admin-card-body">
            {{-- Sync All Single Perfume Products Form --}}
            @php
                $syncPrice5ml = $settings['single_price_5ml'] ?? 149;
                $syncPrice6ml = $settings['single_price_6ml'] ?? 199;
                $syncPrice15ml = $settings['single_price_15ml'] ?? 349;
                $syncPrice30ml = $settings['single_price_30ml'] ?? 499;
                $syncDelivery = $settings['single_delivery_charge'] ?? 70;
                $syncStock = $settings['single_default_stock'] ?? 100;
            @endphp
            <form action="{{ route('admin.custom-combos.sync-single-products') }}" method="POST"
                  style="background: rgba(16, 185, 129, 0.07); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 14px 16px; margin-bottom: 18px;">
                @csrf
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
                    <div>
                        <strong style="font-size: 0.92rem; color: #6ee7b7;">🛍️ Create / Sync Single Perfume Products (From Perfumes & Bottle Stickers)</strong>
                        <p style="margin: 2px 0 0; font-size: 0.78rem; color: var(--text-muted);">
                            Creates/updates individual 5ml, 6ml, 15ml, and 30ml store products (each in its matching size category) using its bottle+sticker mockup.
                        </p>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; align-items: end;">
                    <div>
                        <label style="display:block; font-size: 0.74rem; margin-bottom: 3px;">5ml Price (৳)</label>
                        <input type="number" name="price_5ml" value="{{ $syncPrice5ml }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.85rem;" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.74rem; margin-bottom: 3px;">6ml Price (৳)</label>
                        <input type="number" name="price_6ml" value="{{ $syncPrice6ml }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.85rem;" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.74rem; margin-bottom: 3px;">15ml Price (৳)</label>
                        <input type="number" name="price_15ml" value="{{ $syncPrice15ml }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.85rem;" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.74rem; margin-bottom: 3px;">30ml Price (৳)</label>
                        <input type="number" name="price_30ml" value="{{ $syncPrice30ml }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.85rem;" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.74rem; margin-bottom: 3px;">Delivery Charge (৳)</label>
                        <input type="number" name="delivery_charge" value="{{ $syncDelivery }}" step="0.01" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.85rem;" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.74rem; margin-bottom: 3px;">Default Stock</label>
                        <input type="number" name="stock" value="{{ $syncStock }}" min="0" class="form-control" style="padding: 6px 8px; font-size: 0.85rem;">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary btn-sm" style="width: 100%; padding: 8px 12px;">
                            🔄 Generate / Sync All Products
                        </button>
                    </div>
                </div>
            </form>
            {{-- Add Perfume Form --}}
            <form action="{{ route('admin.custom-combos.perfumes.store') }}" method="POST" enctype="multipart/form-data"
                  style="background: rgba(59, 130, 246, 0.06); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: 10px; padding: 16px; margin-bottom: 22px;">
                @csrf
                <h4 style="margin: 0 0 12px; font-size: 0.95rem; color: #93c5fd;">+ Add Perfume Option(s)</h4>
                <div class="form-row">
                    <div class="form-group">
                        <label for="perfume_names">Perfume Name(s) * <small style="color:var(--text-muted);">(Enter one or paste multiple lines)</small></label>
                        <textarea id="perfume_names" name="name" rows="3" class="form-control" placeholder="e.g.&#10;Dior Sauvage&#10;Creed Aventus&#10;Bleu de Chanel" required></textarea>
                    </div>
                    <div class="form-group">
                        <label for="perfume_gender">Gender *</label>
                        <select id="perfume_gender" name="gender" class="form-control" style="margin-bottom: 10px;">
                            <option value="male">♂ Male</option>
                            <option value="female">♀ Female</option>
                            <option value="unisex" selected>⚧ Unisex (Both)</option>
                        </select>

                        <label for="perfume_notes">Scent Notes / Subtitle (Optional)</label>
                        <input type="text" id="perfume_notes" name="notes" class="form-control" placeholder="e.g. Woody, Fresh Citrus, Amber" style="margin-bottom: 10px;">

                        <label for="perfume_image">Perfume Image (Optional Fallback)</label>
                        <input type="file" id="perfume_image" name="image" class="form-control" accept="image/*">
                        <small style="color: var(--text-muted); display: block; margin-top: 4px;">Used if no per-bottle sticker is uploaded below.</small>
                    </div>
                </div>
                @if($variations->count() > 0)
                    <div style="margin-top: 10px; margin-bottom: 12px; padding: 12px; background: rgba(15, 23, 42, 0.45); border: 1px solid var(--border-color); border-radius: 8px;">
                        <div style="font-size: 0.8rem; font-weight: 700; color: #a7f3d0; margin-bottom: 8px;">
                            🏷️ Upload Separate Sticker per Bottle Variation (Auto-placed onto bottle black area)
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px;">
                            @foreach($variations as $variation)
                                <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 6px; padding: 8px;">
                                    <label style="display: block; font-size: 0.76rem; font-weight: 700; color: #fff; margin-bottom: 4px;">
                                        {{ $variation->name }} Sticker
                                        @if(!$variation->image)
                                            <span style="color: #fbbf24; font-weight: 500;">(No base bottle yet)</span>
                                        @endif
                                    </label>
                                    <input type="file" name="variation_stickers[{{ $variation->id }}]" accept="image/*" class="form-control" style="padding: 4px 6px; font-size: 0.74rem;">
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div style="display: flex; align-items: center; justify-content: flex-end; gap: 14px;">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; cursor: pointer;">
                        <input type="checkbox" name="is_active" value="1" checked style="accent-color: #10b981;">
                        Active
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">+ Add Perfume Option</button>
                </div>
            </form>

            {{-- Existing Perfumes Grid --}}
            @if($perfumes->count() > 0)
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;">
                    <div class="search-bar" style="flex: 1; min-width: 240px; max-width: 420px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.35-4.35"></path></svg>
                        <input type="text" id="adminComboPerfumeFilter" placeholder="Type to filter perfumes by name, gender, or notes..." autocomplete="off">
                    </div>
                    <span id="adminComboPerfumeCount" style="font-size: 0.8rem; color: var(--text-muted);">Showing {{ $perfumes->count() }} of {{ $perfumes->count() }}</span>
                </div>
                <div id="adminComboPerfumesGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px;">
                    @foreach($perfumes as $perfume)
                        @php
                            $genderBg = match($perfume->gender) {
                                'male' => 'rgba(59, 130, 246, 0.9)',
                                'female' => 'rgba(236, 72, 153, 0.9)',
                                default => 'rgba(139, 92, 246, 0.9)',
                            };
                            $genderIcon = match($perfume->gender) {
                                'male' => '♂ Male',
                                'female' => '♀ Female',
                                default => '⚧ Unisex',
                            };
                            $stickersByVar = $perfume->stickers->keyBy('combo_bottle_variation_id');
                            $firstGenerated = $perfume->stickers->first(fn($s) => !empty($s->generated_image));
                            $mainPreviewUrl = $firstGenerated
                                ? asset('uploads/' . $firstGenerated->generated_image)
                                : $perfume->getImageUrl($defaultImgPath);
                            $availableVarNames = $variations->filter(function ($v) use ($stickersByVar) {
                                if (!$v->is_active) return false;
                                $st = $stickersByVar->get($v->id);
                                return $st && ($st->generated_image || $st->sticker_image);
                            })->pluck('name')->values()->all();
                            $syncLabelSizes = !empty($availableVarNames)
                                ? implode(', ', $availableVarNames)
                                : $variations->where('is_active', true)->pluck('name')->implode(', ');
                        @endphp
                        <div class="admin-combo-perfume-card"
                             data-search-text="{{ strtolower(trim($perfume->name . ' ' . ($perfume->gender ?? 'unisex') . ' ' . ($perfume->notes ?? ''))) }}"
                             style="background: var(--bg-tertiary); border: 1px solid {{ $perfume->is_active ? 'var(--border-color)' : 'rgba(239,68,68,0.35)' }}; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; opacity: {{ $perfume->is_active ? '1' : '0.68' }};">
                            <div style="position: relative; aspect-ratio: 3 / 4; background: #0b0f17; overflow: hidden;">
                                <img id="adminPerfumePreview_{{ $perfume->id }}" src="{{ $mainPreviewUrl }}" alt="{{ $perfume->name }}"
                                     style="width: 100%; height: 100%; object-fit: contain; padding: 6px; display: block;">
                                <span style="position: absolute; top: 8px; left: 8px; font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: {{ $genderBg }}; color: #fff;">
                                    {{ $genderIcon }}
                                </span>
                                <span style="position: absolute; top: 8px; right: 8px; font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(0,0,0,0.72); color: #fff;">
                                    #{{ $perfume->sort_order }}
                                </span>
                                <span style="position: absolute; bottom: 8px; left: 8px; font-size: 0.68rem; font-weight: 600; padding: 2px 7px; border-radius: 999px; background: rgba(15,23,42,0.85); color: #cbd5e1;">
                                    @if($perfume->stickers->count() > 0)
                                        🏷️ {{ $perfume->stickers->count() }} Bottle Sticker(s)
                                    @else
                                        {{ $perfume->image ? 'Custom Image' : 'Default Image' }}
                                    @endif
                                </span>
                            </div>

                            @if($perfume->stickers->count() > 0)
                                <div style="display: flex; gap: 6px; padding: 8px 10px 0; flex-wrap: wrap;">
                                    @foreach($variations as $v)
                                        @php $st = $stickersByVar->get($v->id); @endphp
                                        @if($st && ($st->generated_image || $st->sticker_image))
                                            @php $thumbUrl = asset('uploads/' . ($st->generated_image ?: $st->sticker_image)); @endphp
                                            <button type="button"
                                                    onclick="document.getElementById('adminPerfumePreview_{{ $perfume->id }}').src='{{ $thumbUrl }}'"
                                                    style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 6px; background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.35); border-radius: 6px; color: #a7f3d0; font-size: 0.68rem; font-weight: 700; cursor: pointer;">
                                                <img src="{{ $thumbUrl }}" alt="{{ $v->name }}" style="width: 18px; height: 22px; object-fit: contain;">
                                                {{ $v->name }}
                                            </button>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            <div style="padding: 12px; display: flex; flex-direction: column; gap: 8px; flex: 1;">
                                <form action="{{ route('admin.custom-combos.perfumes.update', $perfume) }}" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 8px;">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="name" value="{{ $perfume->name }}" class="form-control" style="padding: 6px 8px; font-size: 0.84rem;" required>
                                    <select name="gender" class="form-control" style="padding: 6px 8px; font-size: 0.82rem;">
                                        <option value="male" {{ ($perfume->gender ?? 'unisex') === 'male' ? 'selected' : '' }}>♂ Male</option>
                                        <option value="female" {{ ($perfume->gender ?? 'unisex') === 'female' ? 'selected' : '' }}>♀ Female</option>
                                        <option value="unisex" {{ ($perfume->gender ?? 'unisex') === 'unisex' ? 'selected' : '' }}>⚧ Unisex</option>
                                    </select>
                                    <input type="text" name="notes" value="{{ $perfume->notes }}" placeholder="Notes (optional)" class="form-control" style="padding: 6px 8px; font-size: 0.8rem;">
                                    <input type="file" name="image" accept="image/*" class="form-control" style="padding: 4px 6px; font-size: 0.75rem;" title="Custom fallback image">
                                    @if($perfume->image)
                                        <label style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.72rem; color: #fca5a5; cursor: pointer;">
                                            <input type="checkbox" name="remove_image" value="1" style="accent-color: #ef4444;">
                                            Use default image instead
                                        </label>
                                    @endif

                                    @if($variations->count() > 0)
                                        <details style="background: rgba(15,23,42,0.5); border: 1px solid var(--border-color); border-radius: 6px; padding: 6px 8px;">
                                            <summary style="cursor: pointer; font-size: 0.76rem; font-weight: 700; color: #93c5fd;">
                                                🏷️ Bottle Stickers ({{ $stickersByVar->count() }}/{{ $variations->count() }})
                                            </summary>
                                            <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 8px;">
                                                @foreach($variations as $v)
                                                    @php $st = $stickersByVar->get($v->id); @endphp
                                                    <div style="padding: 6px; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 6px;">
                                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 4px;">
                                                            <span style="font-size: 0.74rem; font-weight: 700; color: #fff;">{{ $v->name }}</span>
                                                            @if($st && ($st->generated_image || $st->sticker_image))
                                                                <span style="font-size: 0.66rem; color: {{ $st->generated_image ? '#34d399' : '#fbbf24' }};">
                                                                    {{ $st->generated_image ? '✓ Bottle Merged' : 'Sticker Saved' }}
                                                                </span>
                                                            @endif
                                                        </div>
                                                        <input type="file" name="variation_stickers[{{ $v->id }}]" accept="image/*" class="form-control" style="padding: 3px 5px; font-size: 0.72rem;">
                                                        @if($st)
                                                            <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.68rem; color: #fca5a5; margin-top: 4px; cursor: pointer;">
                                                                <input type="checkbox" name="remove_variation_stickers[]" value="{{ $v->id }}" style="accent-color: #ef4444;">
                                                                Remove {{ $v->name }} sticker
                                                            </label>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif

                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <label style="font-size: 0.75rem; color: var(--text-muted);">Serial:</label>
                                        <input type="number" name="sort_order" value="{{ $perfume->sort_order }}" min="0" class="form-control" style="width: 65px; padding: 4px 6px; font-size: 0.8rem;">
                                        <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.78rem; margin-left: auto; cursor: pointer;">
                                            <input type="checkbox" name="is_active" value="1" {{ $perfume->is_active ? 'checked' : '' }} style="accent-color: #10b981;">
                                            Active
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-outline btn-sm" style="width: 100%; font-size: 0.78rem;">💾 Save</button>
                                </form>

                                <div style="display: flex; gap: 6px; margin-top: 2px;">
                                    <form action="{{ route('admin.custom-combos.perfumes.sync-products', $perfume) }}" method="POST" style="flex: 1; margin: 0;">
                                        @csrf
                                        <button type="submit" class="btn btn-sm" title="Create/update single perfume products in: {{ $syncLabelSizes ?: 'all active categories' }}"
                                                style="width: 100%; font-size: 0.73rem; font-weight: 700; background: rgba(16,185,129,0.16); color: #6ee7b7; border: 1px solid rgba(16,185,129,0.45); padding: 6px 8px;">
                                            🚀 To Products {{ $syncLabelSizes ? '(' . $syncLabelSizes . ')' : '' }}
                                        </button>
                                    </form>
                                    <a href="{{ route('admin.custom-combos.perfumes.download-images', $perfume) }}"
                                       class="btn btn-outline btn-sm"
                                       title="Download all images for {{ $perfume->name }} (ZIP)"
                                       style="font-size: 0.73rem; padding: 6px 9px; border-color: rgba(59,130,246,0.45); color: #93c5fd; white-space: nowrap;">
                                        📥 ZIP
                                    </a>
                                </div>

                                <form action="{{ route('admin.custom-combos.perfumes.destroy', $perfume) }}" method="POST" onsubmit="return confirm('Delete this perfume option?');" style="margin-top: auto;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm" style="width: 100%; font-size: 0.75rem;">🗑️ Delete</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
                <script>
                    (function () {
                        const input = document.getElementById('adminComboPerfumeFilter');
                        const countEl = document.getElementById('adminComboPerfumeCount');
                        const cards = Array.from(document.querySelectorAll('.admin-combo-perfume-card'));
                        if (!input || cards.length === 0) return;
                        input.addEventListener('input', function () {
                            const q = (this.value || '').trim().toLowerCase();
                            let visible = 0;
                            cards.forEach(card => {
                                const text = card.dataset.searchText || '';
                                const match = !q || text.includes(q);
                                card.style.display = match ? 'flex' : 'none';
                                if (match) visible++;
                            });
                            if (countEl) {
                                countEl.textContent = `Showing ${visible} of ${cards.length}`;
                            }
                        });
                    })();
                </script>
            @else
                <div class="empty-state">
                    <div class="empty-icon">🧪</div>
                    <h3>No perfume options added yet</h3>
                    <p>Add your perfume names above so customers can pick scents for their custom combos.</p>
                </div>
            @endif
        </div>
    </div>

</div>
@endsection
