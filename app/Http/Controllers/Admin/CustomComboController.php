<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CustomComboController extends Controller
{
    public function index()
    {
        $variations = ComboBottleVariation::ordered()->get();
        $packs = ComboPack::ordered()->get();
        $perfumes = ComboPerfume::ordered()->get();
        $settings = Setting::pluck('value', 'key')->toArray();

        return view('admin.custom-combos.index', compact('variations', 'packs', 'perfumes', 'settings'));
    }

    private function storePublicImage(UploadedFile $file, string $directory, string $errorKey): string
    {
        if (!$file->isValid()) {
            throw ValidationException::withMessages([
                $errorKey => $file->getErrorMessage() ?: 'Uploaded image failed.',
            ]);
        }

        $targetDir = Storage::disk('public')->path($directory);
        if (!File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $path = $file->store($directory, 'public');
        if ($path === false || empty($path)) {
            throw ValidationException::withMessages([
                $errorKey => 'Failed to save uploaded image to disk.',
            ]);
        }

        return $path;
    }

    public function updateSettings(Request $request)
    {
        $request->validate([
            'custom_combo_section_title' => 'nullable|string|max:255',
            'custom_combo_section_subtitle' => 'nullable|string|max:500',
            'default_perfume_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        Setting::updateOrCreate(
            ['key' => 'custom_combo_enabled'],
            ['value' => $request->has('custom_combo_enabled') && $request->input('custom_combo_enabled') == '1' ? '1' : '0']
        );

        Setting::updateOrCreate(
            ['key' => 'custom_combo_section_title'],
            ['value' => trim((string) $request->input('custom_combo_section_title', 'Customise Your Perfume Combo'))]
        );

        Setting::updateOrCreate(
            ['key' => 'custom_combo_section_subtitle'],
            ['value' => trim((string) $request->input('custom_combo_section_subtitle', ''))]
        );

        $currentDefault = Setting::get('custom_combo_default_perfume_image');

        if ($request->boolean('remove_default_image') && $currentDefault) {
            Storage::disk('public')->delete($currentDefault);
            Setting::updateOrCreate(['key' => 'custom_combo_default_perfume_image'], ['value' => null]);
            $currentDefault = null;
        }

        if ($request->hasFile('default_perfume_image')) {
            $newPath = $this->storePublicImage($request->file('default_perfume_image'), 'combos/defaults', 'default_perfume_image');
            if ($currentDefault) {
                Storage::disk('public')->delete($currentDefault);
            }
            Setting::updateOrCreate(['key' => 'custom_combo_default_perfume_image'], ['value' => $newPath]);
        }

        Cache::forget('site_settings');

        return redirect()->route('admin.custom-combos.index')->with('success', 'Custom combo section settings updated.');
    }

    public function storePack(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'bottle_size' => 'required|string|max:50',
            'item_count' => 'required|integer|min:1|max:50',
            'price' => 'required|numeric|min:0',
            'original_price' => 'nullable|numeric|min:0',
            'delivery_charge' => 'nullable|numeric|min:0',
            'badge_text' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:1000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'bottle_size' => trim($request->input('bottle_size')),
            'item_count' => (int) $request->input('item_count'),
            'price' => (float) $request->input('price'),
            'original_price' => $request->filled('original_price') ? (float) $request->input('original_price') : null,
            'delivery_charge' => $request->filled('delivery_charge') ? (float) $request->input('delivery_charge') : null,
            'badge_text' => $request->filled('badge_text') ? trim($request->input('badge_text')) : null,
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'sort_order' => (ComboPack::max('sort_order') ?? 0) + 1,
            'is_active' => $request->has('is_active'),
        ];

        if ($request->hasFile('image')) {
            $data['image'] = $this->storePublicImage($request->file('image'), 'combos/packs', 'image');
        }

        ComboPack::create($data);

        return redirect()->route('admin.custom-combos.index')->with('success', 'Combo pack created successfully.');
    }

    public function updatePack(Request $request, ComboPack $comboPack)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'bottle_size' => 'required|string|max:50',
            'item_count' => 'required|integer|min:1|max:50',
            'price' => 'required|numeric|min:0',
            'original_price' => 'nullable|numeric|min:0',
            'delivery_charge' => 'nullable|numeric|min:0',
            'badge_text' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'bottle_size' => trim($request->input('bottle_size')),
            'item_count' => (int) $request->input('item_count'),
            'price' => (float) $request->input('price'),
            'original_price' => $request->filled('original_price') ? (float) $request->input('original_price') : null,
            'delivery_charge' => $request->filled('delivery_charge') ? (float) $request->input('delivery_charge') : null,
            'badge_text' => $request->filled('badge_text') ? trim($request->input('badge_text')) : null,
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'sort_order' => (int) $request->input('sort_order', $comboPack->sort_order),
            'is_active' => $request->has('is_active'),
        ];

        if ($request->boolean('remove_image') && $comboPack->image) {
            Storage::disk('public')->delete($comboPack->image);
            $data['image'] = null;
        }

        if ($request->hasFile('image')) {
            $newImage = $this->storePublicImage($request->file('image'), 'combos/packs', 'image');
            if ($comboPack->image) {
                Storage::disk('public')->delete($comboPack->image);
            }
            $data['image'] = $newImage;
        }

        $comboPack->update($data);

        return redirect()->route('admin.custom-combos.index')->with('success', 'Combo pack updated successfully.');
    }

    public function destroyPack(ComboPack $comboPack)
    {
        if ($comboPack->image) {
            Storage::disk('public')->delete($comboPack->image);
        }
        $comboPack->delete();

        return redirect()->route('admin.custom-combos.index')->with('success', 'Combo pack deleted.');
    }

    public function storePerfume(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:1000',
            'gender' => 'nullable|in:male,female,unisex',
            'notes' => 'nullable|string|max:255',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $rawName = trim($request->input('name'));
        $gender = $request->input('gender', 'unisex');
        $notes = $request->filled('notes') ? trim($request->input('notes')) : null;
        $isActive = $request->has('is_active');
        $nextOrder = (ComboPerfume::max('sort_order') ?? 0) + 1;

        // Support adding multiple perfume names (one per line) when no single custom image is attached,
        // or a single perfume with optional custom image.
        $lines = preg_split('/\r\n|\r|\n/', $rawName);
        $names = array_values(array_filter(array_map('trim', $lines), fn($n) => $n !== ''));

        $uploadedPath = null;
        if ($request->hasFile('image')) {
            $uploadedPath = $this->storePublicImage($request->file('image'), 'combos/perfumes', 'image');
        }

        $createdCount = 0;
        foreach ($names as $index => $perfumeName) {
            ComboPerfume::create([
                'name' => mb_substr($perfumeName, 0, 255),
                'gender' => $gender,
                'notes' => $notes,
                'image' => ($index === 0) ? $uploadedPath : null,
                'sort_order' => $nextOrder++,
                'is_active' => $isActive,
            ]);
            $createdCount++;
        }

        return redirect()
            ->route('admin.custom-combos.index')
            ->with('success', $createdCount . ' perfume option(s) added to Custom Combo.');
    }

    public function updatePerfume(Request $request, ComboPerfume $comboPerfume)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'gender' => 'nullable|in:male,female,unisex',
            'notes' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'gender' => $request->input('gender', $comboPerfume->gender ?? 'unisex'),
            'notes' => $request->filled('notes') ? trim($request->input('notes')) : null,
            'sort_order' => (int) $request->input('sort_order', $comboPerfume->sort_order),
            'is_active' => $request->has('is_active'),
        ];

        if ($request->boolean('remove_image') && $comboPerfume->image) {
            Storage::disk('public')->delete($comboPerfume->image);
            $data['image'] = null;
        }

        if ($request->hasFile('image')) {
            $newImage = $this->storePublicImage($request->file('image'), 'combos/perfumes', 'image');
            if ($comboPerfume->image) {
                Storage::disk('public')->delete($comboPerfume->image);
            }
            $data['image'] = $newImage;
        }

        $comboPerfume->update($data);

        return redirect()->route('admin.custom-combos.index')->with('success', 'Perfume option updated.');
    }

    public function destroyPerfume(ComboPerfume $comboPerfume)
    {
        if ($comboPerfume->image) {
            Storage::disk('public')->delete($comboPerfume->image);
        }
        $comboPerfume->delete();

        return redirect()->route('admin.custom-combos.index')->with('success', 'Perfume option deleted.');
    }

    public function storeVariation(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:50|unique:combo_bottle_variations,name',
            'description' => 'nullable|string|max:255',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'sort_order' => (ComboBottleVariation::max('sort_order') ?? 0) + 1,
            'is_active' => $request->has('is_active'),
        ];

        if ($request->hasFile('image')) {
            $data['image'] = $this->storePublicImage($request->file('image'), 'combos/variations', 'image');
        }

        ComboBottleVariation::create($data);

        return redirect()->route('admin.custom-combos.index')->with('success', 'Bottle variation added.');
    }

    public function updateVariation(Request $request, ComboBottleVariation $variation)
    {
        $request->validate([
            'name' => 'required|string|max:50|unique:combo_bottle_variations,name,' . $variation->id,
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'sort_order' => (int) $request->input('sort_order', $variation->sort_order),
            'is_active' => $request->has('is_active'),
        ];

        if ($request->boolean('remove_image') && $variation->image) {
            Storage::disk('public')->delete($variation->image);
            $data['image'] = null;
        }

        if ($request->hasFile('image')) {
            $newImage = $this->storePublicImage($request->file('image'), 'combos/variations', 'image');
            if ($variation->image) {
                Storage::disk('public')->delete($variation->image);
            }
            $data['image'] = $newImage;
        }

        $variation->update($data);

        return redirect()->route('admin.custom-combos.index')->with('success', 'Bottle variation updated.');
    }

    public function destroyVariation(ComboBottleVariation $variation)
    {
        if ($variation->image) {
            Storage::disk('public')->delete($variation->image);
        }
        $variation->delete();

        return redirect()->route('admin.custom-combos.index')->with('success', 'Bottle variation deleted.');
    }
}
