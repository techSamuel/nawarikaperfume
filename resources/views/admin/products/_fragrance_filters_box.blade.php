@php
    $pfGender = old('gender', $product->gender ?? '');
    $pfSize = old('bottle_size', $product->bottle_size ?? '');
    $pfNotes = old('scent_notes', $product->scent_notes ?? '');
    $pfFamily = old('fragrance_family', $product->fragrance_family ?? '');
    $pfOccasion = old('occasion', $product->occasion ?? '');

    $selectedFamilies = array_values(array_filter(array_map('trim', explode(',', (string) $pfFamily))));
    $selectedOccasions = array_values(array_filter(array_map('trim', explode(',', (string) $pfOccasion))));
@endphp

<div style="margin: 18px 0; padding: 16px; border-radius: 10px; background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.25);">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
        <div>
            <strong style="color: #6ee7b7; font-size: 0.94rem;">🌿 Fragrance Filter Attributes (Shop Filters & Similar Items)</strong>
            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                Leave any field blank to auto-detect from product name, description, or linked combo perfumes.
            </div>
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="gender">Gender</label>
            <select id="gender" name="gender" class="form-control">
                <option value="">Auto-detect</option>
                @foreach(\App\Services\ProductFilterMetadataService::GENDERS as $gKey => $gLabel)
                    <option value="{{ $gKey }}" {{ $pfGender === $gKey ? 'selected' : '' }}>{{ $gLabel }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="bottle_size">Bottle Size / Type</label>
            <select id="bottle_size" name="bottle_size" class="form-control">
                <option value="">Auto-detect</option>
                @foreach(\App\Services\ProductFilterMetadataService::BOTTLE_SIZES as $sKey => $sLabel)
                    <option value="{{ $sKey }}" {{ strtolower((string) $pfSize) === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="form-group" style="margin-bottom: 12px;">
        <label for="scent_notes">Scent Notes <small style="color: var(--text-muted);">(Comma separated, e.g. Bergamot, Lavender, Ambroxan, Vanilla)</small></label>
        <input type="text" id="scent_notes" name="scent_notes" class="form-control" value="{{ $pfNotes }}" placeholder="e.g. Calabrian Bergamot, Sichuan Pepper, Lavender, Ambroxan">
    </div>

    <div class="form-group" style="margin-bottom: 12px;">
        <label style="display:block; margin-bottom: 6px;">Fragrance Family</label>
        <div style="display: flex; flex-wrap: wrap; gap: 8px;">
            @foreach(\App\Services\ProductFilterMetadataService::FRAGRANCE_FAMILIES as $fam)
                <label style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 999px; background: var(--bg-tertiary); border: 1px solid var(--border-color); font-size: 0.78rem; cursor: pointer;">
                    <input type="checkbox" name="fragrance_family_list[]" value="{{ $fam }}" {{ in_array($fam, $selectedFamilies, true) ? 'checked' : '' }} style="accent-color: #10b981;">
                    <span>{{ $fam }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="form-group" style="margin-bottom: 0;">
        <label style="display:block; margin-bottom: 6px;">Best Occasion / Season</label>
        <div style="display: flex; flex-wrap: wrap; gap: 8px;">
            @foreach(\App\Services\ProductFilterMetadataService::OCCASIONS as $occ)
                <label style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 999px; background: var(--bg-tertiary); border: 1px solid var(--border-color); font-size: 0.78rem; cursor: pointer;">
                    <input type="checkbox" name="occasion_list[]" value="{{ $occ }}" {{ in_array($occ, $selectedOccasions, true) ? 'checked' : '' }} style="accent-color: #3b82f6;">
                    <span>{{ $occ }}</span>
                </label>
            @endforeach
        </div>
    </div>
</div>
