@php
    $availablePerfumes = $availablePerfumes ?? collect();
    $existingItems = isset($product) && $product->relationLoaded('comboItems')
        ? $product->comboItems
        : collect();

    $selectedIds = old('combo_item_ids', $existingItems->pluck('id')->all());
    $selectedIds = array_map('intval', is_array($selectedIds) ? $selectedIds : []);

    $selectedQtyMap = old('combo_item_qty');
    if (!is_array($selectedQtyMap)) {
        $selectedQtyMap = [];
        foreach ($existingItems as $ex) {
            $selectedQtyMap[$ex->id] = (int) ($ex->pivot->quantity ?? 1);
        }
    }

    $sizeCategories = $availablePerfumes
        ->map(fn ($p) => $p->category ? trim($p->category->name) : '')
        ->filter(fn ($n) => $n !== '')
        ->unique()
        ->values();
@endphp

<div style="background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 14px 16px; margin-bottom: 18px;" id="includedPerfumesBox">
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; flex-wrap: wrap;">
        <div>
            <strong style="font-size: 0.94rem; color: #6ee7b7;">🧴 Included Single Perfumes (Optional — For Combo Products)</strong>
            <small style="display: block; color: var(--text-muted); margin-top: 2px;">
                Select multiple single perfumes included in this combo. Their photos will automatically show as additional gallery images and as clickable linked cards (name, ml & photo) on the product page.
            </small>
        </div>
        <span id="comboSelectedCountBadge" style="font-size: 0.74rem; font-weight: 700; padding: 4px 10px; border-radius: 999px; background: rgba(16, 185, 129, 0.2); color: #6ee7b7;">
            {{ count($selectedIds) }} selected
        </span>
    </div>

    {{-- Live selected chips summary --}}
    <div id="comboSelectedChipsAdmin" style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px;"></div>

    @if($availablePerfumes->count() > 0)
        {{-- Search & Category Filter Row --}}
        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 10px;">
            <input type="text" id="comboPerfumeSearch" class="form-control" placeholder="Search perfume name (e.g. Sauvage, Bleu, SRK)..."
                   style="flex: 1; min-width: 200px; padding: 7px 10px; font-size: 0.84rem;"
                   oninput="filterIncludedPerfumes()">
            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                <button type="button" class="btn btn-primary btn-sm combo-filter-btn active" data-cat="all"
                        onclick="setIncludedPerfumeCat('all', this)" style="padding: 5px 10px; font-size: 0.74rem;">All</button>
                @foreach($sizeCategories as $catName)
                    <button type="button" class="btn btn-outline btn-sm combo-filter-btn" data-cat="{{ strtolower($catName) }}"
                            onclick="setIncludedPerfumeCat({{ json_encode(strtolower($catName)) }}, this)"
                            style="padding: 5px 10px; font-size: 0.74rem;">{{ $catName }}</button>
                @endforeach
            </div>
        </div>

        {{-- Scrollable Checklist Grid --}}
        <div id="comboPerfumesChecklist" style="max-height: 280px; overflow-y: auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 8px; padding: 8px; background: rgba(15, 23, 42, 0.45); border: 1px solid var(--border-color); border-radius: 8px;">
            @foreach($availablePerfumes as $opt)
                @php
                    $isChecked = in_array((int) $opt->id, $selectedIds, true);
                    $qtyVal = max(1, (int) ($selectedQtyMap[$opt->id] ?? 1));
                    $catName = $opt->category ? trim($opt->category->name) : '';
                    $mlBadge = $opt->ml_label;
                    $imgUrl = $opt->image ? asset('uploads/' . $opt->image) : '';
                @endphp
                <div class="combo-pick-item"
                     data-name="{{ strtolower($opt->name) }}"
                     data-cat="{{ strtolower($catName) }}"
                     style="display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-radius: 8px; border: 1px solid {{ $isChecked ? '#10b981' : 'var(--border-color)' }}; background: {{ $isChecked ? 'rgba(16, 185, 129, 0.14)' : 'var(--bg-tertiary)' }}; transition: all 0.15s ease;">
                    <label style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 0; cursor: pointer; margin: 0;">
                        <input type="checkbox"
                               name="combo_item_ids[]"
                               value="{{ $opt->id }}"
                               class="combo-pick-checkbox"
                               data-id="{{ $opt->id }}"
                               data-title="{{ $opt->name }}"
                               data-ml="{{ $mlBadge ?? $catName }}"
                               {{ $isChecked ? 'checked' : '' }}
                               onchange="syncIncludedPerfumesUI()"
                               style="accent-color: #10b981; flex-shrink: 0;">
                        @if($imgUrl)
                            <img src="{{ $imgUrl }}" alt="{{ $opt->name }}"
                                 style="width: 34px; height: 42px; object-fit: contain; background: #0b0f17; border-radius: 4px; flex-shrink: 0; border: 1px solid var(--border-color);">
                        @else
                            <div style="width: 34px; height: 42px; display: flex; align-items: center; justify-content: center; background: #0b0f17; border-radius: 4px; font-size: 0.9rem; flex-shrink: 0; border: 1px solid var(--border-color);">🧴</div>
                        @endif
                        <div style="min-width: 0; flex: 1;">
                            <div style="font-size: 0.78rem; font-weight: 700; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $opt->name }}">
                                {{ $opt->name }}
                            </div>
                            <div style="display: flex; align-items: center; gap: 5px; margin-top: 2px;">
                                @if($mlBadge)
                                    <span style="font-size: 0.65rem; font-weight: 700; padding: 1px 6px; border-radius: 999px; background: rgba(168, 85, 247, 0.25); color: #e9d5ff;">{{ $mlBadge }}</span>
                                @elseif($catName)
                                    <span style="font-size: 0.65rem; color: var(--text-muted);">{{ $catName }}</span>
                                @endif
                                <span style="font-size: 0.66rem; color: var(--text-muted);">৳{{ number_format((float) $opt->display_price, 0) }}</span>
                            </div>
                        </div>
                    </label>
                    <input type="number"
                           name="combo_item_qty[{{ $opt->id }}]"
                           value="{{ $qtyVal }}"
                           min="1"
                           max="99"
                           title="Quantity in combo"
                           style="width: 44px; padding: 3px 4px; font-size: 0.74rem; text-align: center; background: var(--bg-card); border: 1px solid var(--border-color); color: #fff; border-radius: 5px; flex-shrink: 0;"
                           onchange="syncIncludedPerfumesUI()">
                </div>
            @endforeach
        </div>
    @else
        <div style="font-size: 0.82rem; color: var(--text-muted);">
            No other products found yet. Create single perfume products first to link them here.
        </div>
    @endif

    @error('combo_item_ids') <div class="form-error" style="margin-top: 6px;">{{ $message }}</div> @enderror
    @error('combo_item_ids.*') <div class="form-error" style="margin-top: 6px;">{{ $message }}</div> @enderror
</div>

<script>
    (function () {
        let activeIncludedCat = 'all';

        window.setIncludedPerfumeCat = function (cat, btn) {
            activeIncludedCat = cat;
            document.querySelectorAll('.combo-filter-btn').forEach(b => {
                const isActive = b === btn;
                b.classList.toggle('btn-primary', isActive);
                b.classList.toggle('btn-outline', !isActive);
                b.classList.toggle('active', isActive);
            });
            window.filterIncludedPerfumes();
        };

        window.filterIncludedPerfumes = function () {
            const q = (document.getElementById('comboPerfumeSearch')?.value || '').trim().toLowerCase();
            document.querySelectorAll('#comboPerfumesChecklist .combo-pick-item').forEach(item => {
                const name = item.dataset.name || '';
                const cat = item.dataset.cat || '';
                const matchesSearch = !q || name.includes(q) || cat.includes(q);
                const matchesCat = activeIncludedCat === 'all' || cat === activeIncludedCat;
                item.style.display = (matchesSearch && matchesCat) ? 'flex' : 'none';
            });
        };

        window.removeIncludedPerfume = function (id) {
            const cb = document.querySelector(`.combo-pick-checkbox[data-id="${id}"]`);
            if (cb) {
                cb.checked = false;
                window.syncIncludedPerfumesUI();
            }
        };

        window.syncIncludedPerfumesUI = function () {
            const chipsWrap = document.getElementById('comboSelectedChipsAdmin');
            const badge = document.getElementById('comboSelectedCountBadge');
            if (!chipsWrap || !badge) return;

            chipsWrap.innerHTML = '';
            let count = 0;

            document.querySelectorAll('#comboPerfumesChecklist .combo-pick-item').forEach(item => {
                const cb = item.querySelector('.combo-pick-checkbox');
                const qtyInput = item.querySelector('input[type="number"]');
                if (!cb) return;

                item.style.borderColor = cb.checked ? '#10b981' : 'var(--border-color)';
                item.style.background = cb.checked ? 'rgba(16, 185, 129, 0.14)' : 'var(--bg-tertiary)';

                if (cb.checked) {
                    count++;
                    const qty = Math.max(1, parseInt(qtyInput?.value || '1', 10));
                    const chip = document.createElement('span');
                    chip.style.cssText = 'display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;background:rgba(16,185,129,0.18);border:1px solid rgba(16,185,129,0.45);color:#ecfdf5;font-size:0.74rem;font-weight:600;';
                    const label = document.createElement('span');
                    label.textContent = cb.dataset.title + (qty > 1 ? ` ×${qty}` : '');
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.textContent = '×';
                    rm.setAttribute('aria-label', 'Remove');
                    rm.style.cssText = 'background:none;border:none;color:#fca5a5;font-weight:800;cursor:pointer;padding:0 2px;font-size:0.9rem;line-height:1;';
                    rm.onclick = function () { window.removeIncludedPerfume(cb.dataset.id); };
                    chip.appendChild(label);
                    chip.appendChild(rm);
                    chipsWrap.appendChild(chip);
                }
            });

            badge.textContent = `${count} selected`;
        };

        document.addEventListener('DOMContentLoaded', window.syncIncludedPerfumesUI);
        window.syncIncludedPerfumesUI();
    })();
</script>
