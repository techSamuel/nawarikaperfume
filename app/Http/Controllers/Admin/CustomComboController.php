<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\ComboPerfumeSticker;
use App\Models\Setting;
use App\Services\BottleMockupService;
use App\Services\SinglePerfumeProductService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class CustomComboController extends Controller
{
    public function __construct(private BottleMockupService $mockupService)
    {
    }

    public function index()
    {
        $packs = ComboPack::orderBy('sort_order')->orderBy('id')->get();
        $perfumes = ComboPerfume::with('stickers')->orderBy('sort_order')->orderBy('id')->get();
        $variations = ComboBottleVariation::orderBy('sort_order')->orderBy('id')->get();
        $settings = Setting::pluck('value', 'key')->toArray();

        return view('admin.custom-combos.index', compact('packs', 'perfumes', 'variations', 'settings'));
    }

    private function storePublicImage(UploadedFile $file, string $directory, string $errorKey = 'image'): string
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

    private function syncPerfumeStickers(Request $request, ComboPerfume $perfume): void
    {
        $removeIds = array_map('intval', (array) $request->input('remove_variation_stickers', []));
        if (!empty($removeIds)) {
            $toRemove = ComboPerfumeSticker::where('combo_perfume_id', $perfume->id)
                ->whereIn('combo_bottle_variation_id', $removeIds)
                ->get();

            foreach ($toRemove as $sticker) {
                if ($sticker->sticker_image) {
                    Storage::disk('public')->delete($sticker->sticker_image);
                }
                if ($sticker->generated_image) {
                    Storage::disk('public')->delete($sticker->generated_image);
                }
                $sticker->delete();
            }
        }

        $uploadedStickers = $request->file('variation_stickers', []);
        if (!is_array($uploadedStickers) || empty($uploadedStickers)) {
            return;
        }

        foreach ($uploadedStickers as $variationId => $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $variation = ComboBottleVariation::find((int) $variationId);
            if (!$variation) {
                continue;
            }

            $stickerPath = $this->storePublicImage($file, 'combos/stickers', "variation_stickers.{$variationId}");

            $sticker = ComboPerfumeSticker::firstOrNew([
                'combo_perfume_id' => $perfume->id,
                'combo_bottle_variation_id' => $variation->id,
            ]);

            if ($sticker->sticker_image) {
                Storage::disk('public')->delete($sticker->sticker_image);
            }
            if ($sticker->generated_image) {
                Storage::disk('public')->delete($sticker->generated_image);
            }

            $sticker->sticker_image = $stickerPath;
            $sticker->generated_image = null;

            if ($variation->image) {
                $generatedPath = $this->mockupService->compositeAndStore(
                    $variation->image,
                    $stickerPath,
                    'combos/generated',
                    $variation->getLabelBox()
                );
                if ($generatedPath) {
                    $sticker->generated_image = $generatedPath;
                }
            }

            $sticker->save();

            $bestImage = $sticker->generated_image ?: $sticker->sticker_image;
            if ($bestImage) {
                app(SinglePerfumeProductService::class)->syncImageForPerfumeVariation($perfume, $variation, $bestImage);
            }
        }
    }

    private function regenerateStickersForVariation(ComboBottleVariation $variation): void
    {
        $stickers = ComboPerfumeSticker::with('perfume')
            ->where('combo_bottle_variation_id', $variation->id)
            ->get();
        $box = $variation->getLabelBox();
        $singleService = app(SinglePerfumeProductService::class);

        foreach ($stickers as $sticker) {
            if ($sticker->generated_image) {
                Storage::disk('public')->delete($sticker->generated_image);
                $sticker->generated_image = null;
            }

            if ($variation->image && $sticker->sticker_image) {
                $generatedPath = $this->mockupService->compositeAndStore(
                    $variation->image,
                    $sticker->sticker_image,
                    'combos/generated',
                    $box
                );
                if ($generatedPath) {
                    $sticker->generated_image = $generatedPath;
                }
            }

            $sticker->save();

            $bestImage = $sticker->generated_image ?: $sticker->sticker_image;
            if ($bestImage && $sticker->perfume) {
                $singleService->syncImageForPerfumeVariation($sticker->perfume, $variation, $bestImage);
            }
        }
    }

    public function syncSingleProducts(Request $request, SinglePerfumeProductService $singleService)
    {
        $request->validate([
            'price_5ml' => 'nullable|numeric|min:0',
            'price_6ml' => 'required|numeric|min:0',
            'price_15ml' => 'required|numeric|min:0',
            'price_30ml' => 'required|numeric|min:0',
            'delivery_charge' => 'required|numeric|min:0',
            'stock' => 'nullable|integer|min:0',
        ]);

        $price5ml = (float) $request->input('price_5ml', 149);
        $price6ml = (float) $request->input('price_6ml', 199);
        $price15ml = (float) $request->input('price_15ml', 349);
        $price30ml = (float) $request->input('price_30ml', 499);
        $deliveryCharge = (float) $request->input('delivery_charge', 70);
        $defaultStock = (int) $request->input('stock', 100);

        foreach ([
            'single_price_5ml' => $price5ml,
            'single_price_6ml' => $price6ml,
            'single_price_15ml' => $price15ml,
            'single_price_30ml' => $price30ml,
            'single_delivery_charge' => $deliveryCharge,
            'single_default_stock' => $defaultStock,
        ] as $k => $v) {
            Setting::updateOrCreate(['key' => $k], ['value' => (string) $v]);
        }

        $stats = $singleService->syncFromCustomCombo(
            [
                '5ml' => $price5ml,
                '6ml' => $price6ml,
                '15ml' => $price15ml,
                '30ml' => $price30ml,
            ],
            $deliveryCharge,
            $defaultStock,
            true
        );

        Cache::forget('quick_featured_products');
        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.custom-combos.index')->with(
            'success',
            "Single perfume products synced! Created: {$stats['created']}, Updated: {$stats['updated']}, Images synced: {$stats['with_images']}."
        );
    }

    /**
     * One-click sync a single custom-combo perfume into store products across all available size categories.
     */
    public function syncSinglePerfume(
        Request $request,
        ComboPerfume $comboPerfume,
        SinglePerfumeProductService $singleService
    ) {
        $defaults = $singleService->getDefaultSyncPricing();
        $sizePrices = [
            '5ml' => (float) $request->input('price_5ml', $defaults['size_prices']['5ml']),
            '6ml' => (float) $request->input('price_6ml', $defaults['size_prices']['6ml']),
            '15ml' => (float) $request->input('price_15ml', $defaults['size_prices']['15ml']),
            '30ml' => (float) $request->input('price_30ml', $defaults['size_prices']['30ml']),
        ];
        $deliveryCharge = (float) $request->input('delivery_charge', $defaults['delivery_charge']);
        $defaultStock = (int) $request->input('stock', $defaults['default_stock']);

        $stats = $singleService->syncSinglePerfume(
            $comboPerfume,
            $sizePrices,
            $deliveryCharge,
            $defaultStock,
            true,
            true
        );

        Cache::forget('quick_featured_products');
        Cache::forget('sitemap_xml_v1');

        $sizesList = !empty($stats['sizes']) ? implode(', ', $stats['sizes']) : 'none';
        return redirect()->route('admin.custom-combos.index')->with(
            'success',
            "Synced \"{$comboPerfume->name}\" to products ({$sizesList}) — Created: {$stats['created']}, Updated: {$stats['updated']}, Images: {$stats['with_images']}."
        );
    }

    /**
     * Download all (or one perfume's) custom combo product images in a ZIP with clean "{Perfume-Name}-{ML}.{ext}" filenames.
     */
    public function downloadImages(
        Request $request,
        SinglePerfumeProductService $singleService,
        ?ComboPerfume $comboPerfume = null
    ) {
        if (!class_exists(ZipArchive::class)) {
            return redirect()->route('admin.custom-combos.index')->with(
                'error',
                'PHP ZipArchive extension is not enabled on this server.'
            );
        }

        $variationFilter = strtolower(trim((string) $request->query('variation', '')));
        $variations = ComboBottleVariation::active()->orderBy('sort_order')->orderBy('id')->get();
        if ($variationFilter !== '') {
            $variations = $variations->filter(fn($v) => strtolower(trim($v->name)) === $variationFilter)->values();
        }

        $perfumes = $comboPerfume
            ? collect([$comboPerfume->load('stickers')])
            : ComboPerfume::with('stickers')->orderBy('sort_order')->orderBy('id')->get();

        $allPerfumesForDupCheck = ComboPerfume::pluck('name');
        $nameCounts = [];
        foreach ($allPerfumesForDupCheck as $n) {
            $norm = strtolower(trim((string) $n));
            $nameCounts[$norm] = ($nameCounts[$norm] ?? 0) + 1;
        }

        $disk = Storage::disk('public');
        $filesToZip = [];

        foreach ($perfumes as $perfume) {
            $norm = strtolower(trim($perfume->name));
            $isDuplicate = ($nameCounts[$norm] ?? 0) > 1;
            $baseFileName = $this->sanitizeDownloadSegment($perfume->name);
            if ($isDuplicate && !empty($perfume->gender)) {
                $baseFileName .= '-' . ucfirst(strtolower($perfume->gender));
            }

            foreach ($variations as $variation) {
                $relPath = $singleService->resolveDownloadImageRelativePath(
                    $perfume,
                    $variation,
                    $comboPerfume !== null
                );

                if (!$relPath || !$disk->exists($relPath)) {
                    continue;
                }

                $absPath = $disk->path($relPath);
                if (!is_file($absPath)) {
                    continue;
                }

                $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION) ?: 'jpg');
                $mlSegment = $this->sanitizeDownloadSegment($variation->name);
                $entryName = "{$baseFileName}-{$mlSegment}.{$ext}";

                // Ensure unique filename inside ZIP
                $uniqueName = $entryName;
                $suffix = 2;
                while (isset($filesToZip[$uniqueName])) {
                    $uniqueName = "{$baseFileName}-{$mlSegment}-{$suffix}.{$ext}";
                    $suffix++;
                }

                $filesToZip[$uniqueName] = $absPath;
            }
        }

        // Fallback if no custom/sticker images were found in bulk download: include variation/default fallbacks
        if (empty($filesToZip) && $comboPerfume === null) {
            foreach ($perfumes as $perfume) {
                $norm = strtolower(trim($perfume->name));
                $isDuplicate = ($nameCounts[$norm] ?? 0) > 1;
                $baseFileName = $this->sanitizeDownloadSegment($perfume->name);
                if ($isDuplicate && !empty($perfume->gender)) {
                    $baseFileName .= '-' . ucfirst(strtolower($perfume->gender));
                }

                foreach ($variations as $variation) {
                    $relPath = $singleService->resolveDownloadImageRelativePath($perfume, $variation, true);
                    if (!$relPath || !$disk->exists($relPath)) {
                        continue;
                    }
                    $absPath = $disk->path($relPath);
                    if (!is_file($absPath)) {
                        continue;
                    }
                    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION) ?: 'jpg');
                    $mlSegment = $this->sanitizeDownloadSegment($variation->name);
                    $entryName = "{$baseFileName}-{$mlSegment}.{$ext}";
                    if (!isset($filesToZip[$entryName])) {
                        $filesToZip[$entryName] = $absPath;
                    }
                }
            }
        }

        if (empty($filesToZip)) {
            return redirect()->route('admin.custom-combos.index')->with(
                'error',
                'No perfume or bottle images found to download yet. Upload bottle/sticker images first.'
            );
        }

        $tempDir = storage_path('app/temp-downloads');
        if (!File::isDirectory($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }

        $zipBase = $comboPerfume
            ? ($this->sanitizeDownloadSegment($comboPerfume->name) . '-images')
            : ('nawarika-perfume-images' . ($variationFilter !== '' ? '-' . $this->sanitizeDownloadSegment($variationFilter) : ''));
        $downloadFilename = $zipBase . '-' . now()->format('Ymd-His') . '.zip';
        $zipPath = $tempDir . DIRECTORY_SEPARATOR . Str::random(12) . '-' . $downloadFilename;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return redirect()->route('admin.custom-combos.index')->with(
                'error',
                'Could not create ZIP archive for download.'
            );
        }

        foreach ($filesToZip as $entryName => $absPath) {
            $zip->addFile($absPath, $entryName);
        }
        $zip->close();

        return response()->download($zipPath, $downloadFilename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    private function sanitizeDownloadSegment(string $text): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]+/', '-', trim($text));
        $clean = trim((string) $clean, '-');
        return $clean !== '' ? $clean : 'perfume';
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
            ['key' => 'regular_product_bottle_mockup_enabled'],
            ['value' => $request->has('regular_product_bottle_mockup_enabled') && $request->input('regular_product_bottle_mockup_enabled') == '1' ? '1' : '0']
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
            'variation_stickers.*' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
        ]);

        $rawName = trim($request->input('name'));
        $gender = $request->input('gender', 'unisex');
        $notes = $request->filled('notes') ? trim($request->input('notes')) : null;
        $isActive = $request->has('is_active');
        $nextOrder = (ComboPerfume::max('sort_order') ?? 0) + 1;

        $lines = preg_split('/\r\n|\r|\n/', $rawName);
        $names = array_values(array_filter(array_map('trim', $lines), fn($n) => $n !== ''));

        $uploadedPath = null;
        if ($request->hasFile('image')) {
            $uploadedPath = $this->storePublicImage($request->file('image'), 'combos/perfumes', 'image');
        }

        $createdCount = 0;
        $firstPerfume = null;
        foreach ($names as $index => $perfumeName) {
            $perfume = ComboPerfume::create([
                'name' => mb_substr($perfumeName, 0, 255),
                'gender' => $gender,
                'notes' => $notes,
                'image' => ($index === 0) ? $uploadedPath : null,
                'sort_order' => $nextOrder++,
                'is_active' => $isActive,
            ]);
            if ($index === 0) {
                $firstPerfume = $perfume;
            }
            $createdCount++;
        }

        if ($firstPerfume) {
            $this->syncPerfumeStickers($request, $firstPerfume);
        }

        return redirect()->route('admin.custom-combos.index')->with('success', $createdCount . ' perfume option(s) added.');
    }

    public function updatePerfume(Request $request, ComboPerfume $comboPerfume)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'gender' => 'nullable|in:male,female,unisex',
            'notes' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'variation_stickers.*' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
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
        $this->syncPerfumeStickers($request, $comboPerfume);

        return redirect()->route('admin.custom-combos.index')->with('success', 'Perfume option updated.');
    }

    public function destroyPerfume(ComboPerfume $comboPerfume)
    {
        if ($comboPerfume->image) {
            Storage::disk('public')->delete($comboPerfume->image);
        }

        foreach ($comboPerfume->stickers as $sticker) {
            if ($sticker->sticker_image) {
                Storage::disk('public')->delete($sticker->sticker_image);
            }
            if ($sticker->generated_image) {
                Storage::disk('public')->delete($sticker->generated_image);
            }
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
            'label_x' => 'nullable|numeric|min:0|max:100',
            'label_y' => 'nullable|numeric|min:0|max:100',
            'label_w' => 'nullable|numeric|min:1|max:100',
            'label_h' => 'nullable|numeric|min:1|max:100',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'sort_order' => (ComboBottleVariation::max('sort_order') ?? 0) + 1,
            'is_active' => $request->has('is_active'),
        ];

        $hasManualBox = $request->filled('label_x') && $request->filled('label_y')
            && $request->filled('label_w') && $request->filled('label_h');

        if ($hasManualBox) {
            $data['label_x'] = (float) $request->input('label_x');
            $data['label_y'] = (float) $request->input('label_y');
            $data['label_w'] = (float) $request->input('label_w');
            $data['label_h'] = (float) $request->input('label_h');
        }

        if ($request->hasFile('image')) {
            $data['image'] = $this->storePublicImage($request->file('image'), 'combos/variations', 'image');

            if (!$hasManualBox || $request->boolean('auto_detect')) {
                $detected = $this->mockupService->detectBlackStickerBox(Storage::disk('public')->path($data['image']));
                if ($detected) {
                    $data['label_x'] = $detected['x'];
                    $data['label_y'] = $detected['y'];
                    $data['label_w'] = $detected['w'];
                    $data['label_h'] = $detected['h'];
                }
            }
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
            'label_x' => 'nullable|numeric|min:0|max:100',
            'label_y' => 'nullable|numeric|min:0|max:100',
            'label_w' => 'nullable|numeric|min:1|max:100',
            'label_h' => 'nullable|numeric|min:1|max:100',
        ]);

        $data = [
            'name' => trim($request->input('name')),
            'description' => $request->filled('description') ? trim($request->input('description')) : null,
            'sort_order' => (int) $request->input('sort_order', $variation->sort_order),
            'is_active' => $request->has('is_active'),
        ];

        $needsRegen = false;

        if ($request->boolean('remove_image') && $variation->image) {
            Storage::disk('public')->delete($variation->image);
            $data['image'] = null;
            $data['label_x'] = null;
            $data['label_y'] = null;
            $data['label_w'] = null;
            $data['label_h'] = null;
            $needsRegen = true;
        }

        $newImage = null;
        if ($request->hasFile('image')) {
            $newImage = $this->storePublicImage($request->file('image'), 'combos/variations', 'image');
            if ($variation->image) {
                Storage::disk('public')->delete($variation->image);
            }
            $data['image'] = $newImage;
            $needsRegen = true;
        }

        $activeImagePath = $newImage ?? ($data['image'] ?? $variation->image);

        if ($activeImagePath && ($request->boolean('auto_detect') || ($newImage && !$request->filled('label_x')))) {
            $detected = $this->mockupService->detectBlackStickerBox(Storage::disk('public')->path($activeImagePath));
            if ($detected) {
                $data['label_x'] = $detected['x'];
                $data['label_y'] = $detected['y'];
                $data['label_w'] = $detected['w'];
                $data['label_h'] = $detected['h'];
                $needsRegen = true;
            }
        } elseif ($request->filled('label_x') && $request->filled('label_y')
            && $request->filled('label_w') && $request->filled('label_h')) {
            $nx = (float) $request->input('label_x');
            $ny = (float) $request->input('label_y');
            $nw = (float) $request->input('label_w');
            $nh = (float) $request->input('label_h');

            if (abs($nx - (float) $variation->label_x) > 0.05
                || abs($ny - (float) $variation->label_y) > 0.05
                || abs($nw - (float) $variation->label_w) > 0.05
                || abs($nh - (float) $variation->label_h) > 0.05) {
                $needsRegen = true;
            }

            $data['label_x'] = $nx;
            $data['label_y'] = $ny;
            $data['label_w'] = $nw;
            $data['label_h'] = $nh;
        }

        $variation->update($data);

        if ($needsRegen) {
            $this->regenerateStickersForVariation($variation->fresh());
        }

        return redirect()->route('admin.custom-combos.index')->with('success', 'Bottle variation updated.');
    }

    public function destroyVariation(ComboBottleVariation $variation)
    {
        if ($variation->image) {
            Storage::disk('public')->delete($variation->image);
        }

        foreach ($variation->stickers as $sticker) {
            if ($sticker->sticker_image) {
                Storage::disk('public')->delete($sticker->sticker_image);
            }
            if ($sticker->generated_image) {
                Storage::disk('public')->delete($sticker->generated_image);
            }
        }

        $variation->delete();

        return redirect()->route('admin.custom-combos.index')->with('success', 'Bottle variation deleted.');
    }
}
