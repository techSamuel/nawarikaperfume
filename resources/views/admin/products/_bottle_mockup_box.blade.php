@if(!empty($regularMockupEnabled))
    <div style="background: rgba(168, 85, 247, 0.08); border: 1px solid rgba(168, 85, 247, 0.35); border-radius: 10px; padding: 14px 16px; margin-bottom: 18px;">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; flex-wrap: wrap;">
            <strong style="font-size: 0.92rem; color: #e9d5ff;">🍾 Bottle + Sticker Auto-Generator (Optional)</strong>
            <span style="font-size: 0.72rem; color: #c4b5fd;">Overrides Main Product Image when a sticker is uploaded</span>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="mockup_variation_id">1A. Choose Saved Bottle Variation</label>
                <select id="mockup_variation_id" name="mockup_variation_id" class="form-control">
                    <option value="">-- Select Base Bottle --</option>
                    @foreach(($bottleVariations ?? collect()) as $var)
                        <option value="{{ $var->id }}" {{ old('mockup_variation_id') == $var->id ? 'selected' : '' }}>
                            {{ $var->name }}{{ $var->description ? ' — ' . $var->description : '' }}
                        </option>
                    @endforeach
                </select>
                @error('mockup_variation_id') <div class="form-error">{{ $message }}</div> @enderror
            </div>

            <div class="form-group">
                <label for="mockup_base_bottle">1B. Or Upload Custom Base Bottle (Black Sticker Box)</label>
                <input type="file" id="mockup_base_bottle" name="mockup_base_bottle" class="form-control" accept="image/*">
                @error('mockup_base_bottle') <div class="form-error">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
            <label for="mockup_sticker_image">2. Upload Perfume Sticker Image</label>
            <input type="file" id="mockup_sticker_image" name="mockup_sticker_image" class="form-control" accept="image/*"
                   onchange="var mainImg = document.getElementById('image'); if (mainImg) { if (this.files && this.files.length) { mainImg.removeAttribute('required'); } else if (mainImg.dataset.wasRequired === '1') { mainImg.setAttribute('required', 'required'); } }">
            <small style="color: var(--text-muted); display: block; margin-top: 4px;">
                The sticker will be cropped if wide and auto-placed onto the bottle's black label area on save.
            </small>
            @error('mockup_sticker_image') <div class="form-error">{{ $message }}</div> @enderror
        </div>
    </div>
@endif
