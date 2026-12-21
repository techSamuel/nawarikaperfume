<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ComboBottleVariation;
use App\Models\ComboPerfume;
use App\Models\ComboPerfumeSticker;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SinglePerfumeProductService
{
    public function __construct(
        private BottleMockupService $mockupService,
        private ?ProductFilterMetadataService $filterMetadata = null,
        private ?ProductSeoContentService $seoContent = null
    ) {
        $this->filterMetadata ??= app(ProductFilterMetadataService::class);
        $this->seoContent ??= app(ProductSeoContentService::class);
    }

    /**
     * Get default or saved single-perfume pricing & delivery settings.
     *
     * @return array{size_prices: array<string, float>, delivery_charge: float, default_stock: int}
     */
    public function getDefaultSyncPricing(): array
    {
        $saved = Setting::whereIn('key', [
            'single_price_5ml',
            'single_price_6ml',
            'single_price_15ml',
            'single_price_30ml',
            'single_delivery_charge',
            'single_default_stock',
        ])->pluck('value', 'key')->toArray();

        return [
            'size_prices' => [
                '5ml' => (float) ($saved['single_price_5ml'] ?? 149),
                '6ml' => (float) ($saved['single_price_6ml'] ?? 199),
                '15ml' => (float) ($saved['single_price_15ml'] ?? 349),
                '30ml' => (float) ($saved['single_price_30ml'] ?? 499),
            ],
            'delivery_charge' => (float) ($saved['single_delivery_charge'] ?? 70),
            'default_stock' => (int) ($saved['single_default_stock'] ?? 100),
        ];
    }

    /**
     * Create or sync single-bottle Product records for a single ComboPerfume across
     * all available bottle size categories based on its variation availability/stickers.
     *
     * @param array<string, float> $sizePrices
     * @return array{created: int, updated: int, with_images: int, sizes: string[]}
     */
    public function syncSinglePerfume(
        ComboPerfume $perfume,
        array $sizePrices = ['5ml' => 149.0, '6ml' => 199.0, '15ml' => 349.0, '30ml' => 499.0],
        float $deliveryCharge = 70.0,
        int $defaultStock = 100,
        bool $overwriteImages = true,
        bool $onlyAvailableVariations = true
    ): array {
        $perfume->loadMissing('stickers');
        $allVariations = ComboBottleVariation::orderBy('sort_order')->orderBy('id')->get();
        $variationsByKey = $allVariations->keyBy(fn($v) => strtolower(trim($v->name)));
        $defaultFallbackPath = Setting::get('custom_combo_default_perfume_image');

        // Determine target sizes based on availability
        $targetSizeKeys = $this->resolveTargetSizesForPerfume($perfume, $allVariations, $sizePrices, $onlyAvailableVariations);

        $duplicateCount = ComboPerfume::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($perfume->name))])->count();
        $baseTitle = $duplicateCount > 1 && !empty($perfume->gender)
            ? trim($perfume->name) . ' (' . ucfirst($perfume->gender) . ')'
            : trim($perfume->name);

        $nextOrder = (int) (Product::max('sort_order') ?? 0) + 1;
        $created = 0;
        $updated = 0;
        $withImages = 0;
        $syncedSizes = [];

        foreach ($targetSizeKeys as $sizeKey) {
            $price = (float) ($sizePrices[$sizeKey] ?? 199.0);
            $variation = $variationsByKey->get($sizeKey);
            $displaySize = $variation ? $variation->name : $sizeKey;
            $sizeCategory = $this->resolveCategoryForSize($displaySize);
            $productName = $baseTitle . ' ' . $displaySize;
            $targetSlug = Str::slug($productName);

            $hasFilterCols = Schema::hasColumn('products', 'gender');
            $hasPerfumeNameCol = Schema::hasColumn('products', 'perfume_name');

            $existing = Product::where('slug', $targetSlug)->first()
                ?? Product::where('name', $productName)->first()
                ?? ($hasPerfumeNameCol ? Product::where('perfume_name', trim($perfume->name))
                    ->where('bottle_size', $sizeKey)
                    ->when(!empty($perfume->gender), fn($q) => $q->where('gender', $perfume->gender))
                    ->first() : null);

            $newImagePath = $this->resolveAndStoreProductImage(
                $perfume,
                $variation,
                $targetSlug,
                $defaultFallbackPath
            );

            if ($newImagePath) {
                $withImages++;
            }

            $meta = $hasFilterCols
                ? $this->filterMetadata->inferMetadataForComboPerfume($perfume, $displaySize)
                : [];

            // SEO-friendly English title + Bangla title/description (slug stays stable)
            $seo = $this->seoContent->singleContent(
                trim($perfume->name),
                $perfume->gender,
                $displaySize,
                $perfume->notes,
                $meta['fragrance_family'] ?? null,
                $meta['occasion'] ?? null
            );

            if ($existing) {
                $updateData = [
                    'name' => $seo['name'],
                    'name_bn' => $seo['name_bn'],
                    'category_id' => $sizeCategory->id,
                    'price' => $price,
                    'delivery_charge' => $deliveryCharge,
                    'description' => $seo['description'],
                    'description_bn' => $seo['description_bn'],
                    'is_active' => (bool) $perfume->is_active,
                ];
                if ($hasPerfumeNameCol) {
                    $updateData['perfume_name'] = $seo['perfume_name'];
                }
                if ($hasFilterCols) {
                    $updateData['gender'] = $meta['gender'];
                    $updateData['bottle_size'] = $meta['bottle_size'];
                    $updateData['scent_notes'] = $meta['scent_notes'];
                    $updateData['fragrance_family'] = $meta['fragrance_family'];
                    $updateData['occasion'] = $meta['occasion'];
                }

                if ($newImagePath && ($overwriteImages || empty($existing->image))) {
                    if ($existing->image && str_starts_with($existing->image, 'products/single-')) {
                        Storage::disk('public')->delete($existing->image);
                    }
                    $updateData['image'] = $newImagePath;
                } elseif ($newImagePath) {
                    Storage::disk('public')->delete($newImagePath);
                }

                $existing->update($updateData);
                $updated++;
            } else {
                $createData = [
                    'category_id' => $sizeCategory->id,
                    'name' => $seo['name'],
                    'name_bn' => $seo['name_bn'],
                    'slug' => $this->ensureUniqueSlug($targetSlug),
                    'description' => $seo['description'],
                    'description_bn' => $seo['description_bn'],
                    'price' => $price,
                    'delivery_charge' => $deliveryCharge,
                    'image' => $newImagePath,
                    'stock' => $defaultStock,
                    'is_active' => (bool) $perfume->is_active,
                    'is_featured' => false,
                    'sort_order' => $nextOrder++,
                ];
                if ($hasPerfumeNameCol) {
                    $createData['perfume_name'] = $seo['perfume_name'];
                }
                if ($hasFilterCols) {
                    $createData['gender'] = $meta['gender'];
                    $createData['bottle_size'] = $meta['bottle_size'];
                    $createData['scent_notes'] = $meta['scent_notes'];
                    $createData['fragrance_family'] = $meta['fragrance_family'];
                    $createData['occasion'] = $meta['occasion'];
                }
                Product::create($createData);
                $created++;
            }

            $syncedSizes[] = $displaySize;
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'with_images' => $withImages,
            'sizes' => $syncedSizes,
        ];
    }

    /**
     * Resolve which bottle sizes are available for a given perfume.
     * If the perfume has per-variation stickers on active variations, only those sizes are synced.
     * Otherwise, all active variations (or all configured sizePrices keys if none exist) are synced.
     *
     * @param \Illuminate\Support\Collection<int, ComboBottleVariation> $allVariations
     * @param array<string, float> $sizePrices
     * @return string[]
     */
    public function resolveTargetSizesForPerfume(
        ComboPerfume $perfume,
        $allVariations,
        array $sizePrices,
        bool $onlyAvailableVariations = true
    ): array {
        $normalizedPriceKeys = array_map(fn($k) => strtolower(trim((string) $k)), array_keys($sizePrices));
        if (!$onlyAvailableVariations) {
            return $normalizedPriceKeys;
        }

        $activeVariations = $allVariations->filter(fn($v) => (bool) $v->is_active);
        $activeById = $activeVariations->keyBy('id');

        // Check if perfume has variation-specific stickers on active bottle variations
        $stickerSizes = [];
        foreach ($perfume->stickers as $sticker) {
            $var = $activeById->get($sticker->combo_bottle_variation_id);
            if ($var && (!empty($sticker->generated_image) || !empty($sticker->sticker_image))) {
                $vKey = strtolower(trim($var->name));
                if (!in_array($vKey, $stickerSizes, true)) {
                    $stickerSizes[] = $vKey;
                }
            }
        }

        if (!empty($stickerSizes)) {
            return $stickerSizes;
        }

        // Otherwise, sync across all active variations matching configured prices (or all active variations)
        $activeKeys = $activeVariations->map(fn($v) => strtolower(trim($v->name)))->values()->all();
        if (!empty($activeKeys)) {
            $intersect = array_values(array_intersect($normalizedPriceKeys, $activeKeys));
            return !empty($intersect) ? $intersect : $activeKeys;
        }

        return $normalizedPriceKeys;
    }

    /**
     * Create or sync single-bottle Product records (5ml, 6ml, 15ml, 30ml) for every perfume in combo_perfumes,
     * using each perfume/variation's bottle+sticker image as the product's main image.
     *
     * @param array<string, float> $sizePrices
     * @return array{created: int, updated: int, with_images: int}
     */
    public function syncFromCustomCombo(
        array $sizePrices = ['5ml' => 149.0, '6ml' => 199.0, '15ml' => 349.0, '30ml' => 499.0],
        float $deliveryCharge = 70.0,
        int $defaultStock = 100,
        bool $overwriteImages = true
    ): array {
        $perfumes = ComboPerfume::with('stickers')->orderBy('sort_order')->orderBy('id')->get();
        $created = 0;
        $updated = 0;
        $withImages = 0;

        foreach ($perfumes as $perfume) {
            $stats = $this->syncSinglePerfume(
                $perfume,
                $sizePrices,
                $deliveryCharge,
                $defaultStock,
                $overwriteImages,
                false
            );
            $created += $stats['created'];
            $updated += $stats['updated'];
            $withImages += $stats['with_images'];
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'with_images' => $withImages,
        ];
    }

    /**
     * Resolve the best existing image file on the public disk for downloading a (perfume, variation) pair.
     */
    public function resolveDownloadImageRelativePath(
        ComboPerfume $perfume,
        ComboBottleVariation $variation,
        bool $allowGenericFallback = false
    ): ?string {
        $disk = Storage::disk('public');
        $sticker = $perfume->stickers->firstWhere('combo_bottle_variation_id', $variation->id);

        if ($sticker instanceof ComboPerfumeSticker) {
            if (!empty($sticker->generated_image) && $disk->exists($sticker->generated_image)) {
                return $sticker->generated_image;
            }
            if (!empty($sticker->sticker_image) && $disk->exists($sticker->sticker_image)) {
                if (!empty($variation->image) && $disk->exists($variation->image)) {
                    $generated = $this->mockupService->compositeAndStore(
                        $variation->image,
                        $sticker->sticker_image,
                        'combos/generated',
                        $variation->getLabelBox()
                    );
                    if ($generated && $disk->exists($generated)) {
                        $sticker->update(['generated_image' => $generated]);
                        return $generated;
                    }
                }
                return $sticker->sticker_image;
            }
        }

        // Check if an existing single product for this perfume + variation already has a stored image
        $duplicateCount = ComboPerfume::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($perfume->name))])->count();
        $baseTitle = $duplicateCount > 1 && !empty($perfume->gender)
            ? trim($perfume->name) . ' (' . ucfirst($perfume->gender) . ')'
            : trim($perfume->name);
        $productName = $baseTitle . ' ' . trim($variation->name);
        $targetSlug = Str::slug($productName);
        $existingProduct = Product::where('slug', $targetSlug)->first()
            ?? Product::where('name', $productName)->first()
            ?? (Schema::hasColumn('products', 'perfume_name') ? Product::where('perfume_name', trim($perfume->name))
                ->where('bottle_size', strtolower(trim($variation->name)))
                ->when(!empty($perfume->gender), fn($q) => $q->where('gender', $perfume->gender))
                ->first() : null);
        if ($existingProduct && !empty($existingProduct->image) && $disk->exists($existingProduct->image)) {
            return $existingProduct->image;
        }

        if (!empty($perfume->image) && $disk->exists($perfume->image)) {
            return $perfume->image;
        }

        if ($allowGenericFallback) {
            if (!empty($variation->image) && $disk->exists($variation->image)) {
                return $variation->image;
            }
            $defaultFallback = Setting::get('custom_combo_default_perfume_image');
            if (!empty($defaultFallback) && $disk->exists($defaultFallback)) {
                return $defaultFallback;
            }
        }

        return null;
    }

    private function resolveCategoryForSize(string $displaySize): Category
    {
        $trimmed = trim($displaySize);
        $targetSlug = Str::slug($trimmed);
        $compact = strtolower(preg_replace('/\s+/', '', $trimmed));

        $categories = Category::orderBy('id')->get();

        // 1. Exact slug or compact name match (e.g. "15ml", "15 ml", slug "15ml")
        foreach ($categories as $cat) {
            $catSlug = strtolower(trim($cat->slug));
            $catCompact = strtolower(preg_replace('/\s+/', '', $cat->name));
            if ($catSlug === $targetSlug || $catCompact === $compact) {
                if (!$cat->is_active) {
                    $cat->update(['is_active' => true]);
                }
                return $cat;
            }
        }

        // 2. Token match inside category name (e.g. "15ml Perfume", "Single 15 ml")
        if (preg_match('/^(\d+)\s*([a-z]+)$/i', $trimmed, $m)) {
            $pattern = '/(?<!\d)' . preg_quote($m[1], '/') . '\s*' . preg_quote($m[2], '/') . '(?![a-z0-9])/i';
            foreach ($categories as $cat) {
                if (preg_match($pattern, $cat->name)) {
                    if (!$cat->is_active) {
                        $cat->update(['is_active' => true]);
                    }
                    return $cat;
                }
            }
        }

        // 3. Create the size category if not present
        return Category::create([
            'name' => $trimmed,
            'name_bn' => $trimmed,
            'slug' => $targetSlug !== '' ? $targetSlug : strtolower(Str::random(6)),
            'is_active' => true,
        ]);
    }

    private function ensureUniqueSlug(string $baseSlug): string
    {
        $slug = $baseSlug !== '' ? $baseSlug : 'perfume-' . Str::random(6);
        if (!Product::where('slug', $slug)->exists()) {
            return $slug;
        }

        $counter = 2;
        while (Product::where('slug', $slug . '-' . $counter)->exists()) {
            $counter++;
        }

        return $slug . '-' . $counter;
    }

    private function resolveAndStoreProductImage(
        ComboPerfume $perfume,
        ?ComboBottleVariation $variation,
        string $slugPrefix,
        ?string $defaultFallbackPath
    ): ?string {
        $sticker = $variation
            ? $perfume->stickers->firstWhere('combo_bottle_variation_id', $variation->id)
            : null;

        if ($sticker instanceof ComboPerfumeSticker) {
            if (!empty($sticker->generated_image) && Storage::disk('public')->exists($sticker->generated_image)) {
                return $this->copyToProductsDisk($sticker->generated_image, $slugPrefix);
            }

            if (!empty($sticker->sticker_image) && Storage::disk('public')->exists($sticker->sticker_image)) {
                if ($variation && !empty($variation->image) && Storage::disk('public')->exists($variation->image)) {
                    $generated = $this->mockupService->compositeAndStore(
                        $variation->image,
                        $sticker->sticker_image,
                        'products',
                        $variation->getLabelBox()
                    );
                    if ($generated) {
                        return $generated;
                    }
                }

                return $this->copyToProductsDisk($sticker->sticker_image, $slugPrefix);
            }
        }

        if (!empty($perfume->image) && Storage::disk('public')->exists($perfume->image)) {
            return $this->copyToProductsDisk($perfume->image, $slugPrefix);
        }

        if ($variation && !empty($variation->image) && Storage::disk('public')->exists($variation->image)) {
            return $this->copyToProductsDisk($variation->image, $slugPrefix);
        }

        if (!empty($defaultFallbackPath) && Storage::disk('public')->exists($defaultFallbackPath)) {
            return $this->copyToProductsDisk($defaultFallbackPath, $slugPrefix);
        }

        return null;
    }

    private function copyToProductsDisk(string $sourceRelativePath, string $slugPrefix): ?string
    {
        $disk = Storage::disk('public');
        if (!$disk->exists($sourceRelativePath)) {
            return null;
        }

        $targetDir = $disk->path('products');
        if (!File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $ext = strtolower(pathinfo($sourceRelativePath, PATHINFO_EXTENSION) ?: 'jpg');
        $safePrefix = Str::slug($slugPrefix) ?: 'perfume';
        $destRelativePath = 'products/single-' . $safePrefix . '-' . Str::random(8) . '.' . $ext;

        $contents = $disk->get($sourceRelativePath);
        if ($contents === false || !$disk->put($destRelativePath, $contents)) {
            return null;
        }

        return $destRelativePath;
    }

    /**
     * When a sticker or its composited mockup is created/updated, update the corresponding
     * single product image if that single product already exists in the catalog.
     */
    public function syncImageForPerfumeVariation(
        ComboPerfume $perfume,
        ComboBottleVariation $variation,
        string $sourceRelativePath
    ): void {
        if (empty($sourceRelativePath) || !Storage::disk('public')->exists($sourceRelativePath)) {
            return;
        }

        $duplicateCount = ComboPerfume::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($perfume->name))])->count();
        $baseTitle = $duplicateCount > 1 && !empty($perfume->gender)
            ? trim($perfume->name) . ' (' . ucfirst($perfume->gender) . ')'
            : trim($perfume->name);

        $productName = $baseTitle . ' ' . trim($variation->name);
        $targetSlug = Str::slug($productName);

        $product = Product::where('slug', $targetSlug)->first()
            ?? Product::where('name', $productName)->first()
            ?? (Schema::hasColumn('products', 'perfume_name') ? Product::where('perfume_name', trim($perfume->name))
                ->where('bottle_size', strtolower(trim($variation->name)))
                ->when(!empty($perfume->gender), fn($q) => $q->where('gender', $perfume->gender))
                ->first() : null);

        if (!$product) {
            return;
        }

        $newPath = $this->copyToProductsDisk($sourceRelativePath, $targetSlug);
        if (!$newPath) {
            return;
        }

        if ($product->image && Storage::disk('public')->exists($product->image)) {
            Storage::disk('public')->delete($product->image);
        }

        $product->update(['image' => $newPath]);
    }
}
