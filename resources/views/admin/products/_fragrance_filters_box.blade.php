@php
    $pfGender = old('gender', $product->gender ?? '');
    $pfSize = old('bottle_size', $product->bottle_size ?? '');
    $pfBottleOpt = old('bottle_type_option', $product->bottle_type_option ?? '');
    $pfDefaultBottle = old('default_bottle_type', $product->default_bottle_type ?? 'spray');
    if (!in_array($pfDefaultBottle, ['spray', 'roll_on'], true)) {
        $pfDefaultBottle = 'spray';
    }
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

    {{-- SPRAY / ROLL-ON BOTTLE OPTION --}}
    <div style="margin: 4px 0 14px; padding: 14px; border-radius: 8px; background: rgba(99, 102, 241, 0.06); border: 1px solid rgba(99, 102, 241, 0.25);">
        <div style="font-size: 0.86rem; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">
            🧴 Spray / Roll-on Option
        </div>
        <div class="form-row" style="margin-bottom: 6px;">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="bottle_type_option">Available Bottle Option</label>
                <select id="bottle_type_option" name="bottle_type_option" class="form-control" onchange="syncAdminBottleTypeUI()">
                    <option value="" {{ $pfBottleOpt === '' || $pfBottleOpt === 'auto' ? 'selected' : '' }}>Auto (6ml &amp; 15ml → Both [Default Spray]; Others → Spray Only)</option>
                    <option value="spray" {{ $pfBottleOpt === 'spray' ? 'selected' : '' }}>💨 Spray Only</option>
                    <option value="roll_on" {{ $pfBottleOpt === 'roll_on' ? 'selected' : '' }}>🫧 Roll-on Only</option>
                    <option value="both" {{ $pfBottleOpt === 'both' ? 'selected' : '' }}>💨 + 🫧 Both (Spray &amp; Roll-on)</option>
                </select>
                @error('bottle_type_option') <div class="form-error">{{ $message }}</div> @enderror
            </div>
            <div class="form-group" id="defaultBottleTypeGroup" style="margin-bottom: 0; display: {{ $pfBottleOpt === 'both' ? 'block' : 'none' }};">
                <label for="default_bottle_type">Default Selection (When Both Enabled)</label>
                <select id="default_bottle_type" name="default_bottle_type" class="form-control">
                    <option value="spray" {{ $pfDefaultBottle === 'spray' ? 'selected' : '' }}>💨 Spray (Default)</option>
                    <option value="roll_on" {{ $pfDefaultBottle === 'roll_on' ? 'selected' : '' }}>🫧 Roll-on (Default)</option>
                </select>
                @error('default_bottle_type') <div class="form-error">{{ $message }}</div> @enderror
            </div>
        </div>
        <small id="bottleTypeOptionHint" style="color: var(--text-muted); font-size: 0.76rem; display: block; margin-top: 4px;"></small>
    </div>

    <script>
        function syncAdminBottleTypeUI() {
            const optEl = document.getElementById('bottle_type_option');
            const defGroup = document.getElementById('defaultBottleTypeGroup');
            const hintEl = document.getElementById('bottleTypeOptionHint');
            if (!optEl) return;
            const val = optEl.value;
            if (defGroup) {
                defGroup.style.display = (val === 'both') ? 'block' : 'none';
            }
            if (hintEl) {
                if (val === 'both') {
                    hintEl.textContent = 'Customers can choose Spray or Roll-on on the product page, cart, and quick checkout. Your chosen default will be pre-selected.';
                } else if (val === 'roll_on') {
                    hintEl.textContent = 'This product will be sold as Roll-on Only (no Spray option shown; orders automatically tagged [Roll-on]).';
                } else if (val === 'spray') {
                    hintEl.textContent = 'This product will be sold as Spray Only (Roll-on selector hidden).';
                } else {
                    hintEl.textContent = 'Automatic rule: 6ml & 15ml single/combo products show Both (default Spray); 5ml, 30ml & other products are Spray Only.';
                }
            }
        }
        document.addEventListener('DOMContentLoaded', syncAdminBottleTypeUI);
        syncAdminBottleTypeUI();
    </script>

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
