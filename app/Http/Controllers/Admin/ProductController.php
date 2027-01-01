<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ComboBottleVariation;
use App\Models\Product;
use App\Models\Category;
use App\Models\Setting;
use App\Services\BottleMockupService;
use App\Services\ProductFilterMetadataService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::with('category');

        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }
        if ($request->filled('gender')) {
            $query->where('gender', $request->gender);
        }
        if ($request->filled('bottle_size')) {
            $query->where('bottle_size', $request->bottle_size);
        }
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('slug', 'like', "%{$search}%")
                  ->orWhere('scent_notes', 'like', "%{$search}%")
                  ->orWhere('fragrance_family', 'like', "%{$search}%")
                  ->orWhere('gender', 'like', "%{$search}%")
                  ->orWhere('bottle_size', 'like', "%{$search}%")
                  ->orWhere('fb_product_id', 'like', "%{$search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $products = $query->latest()->paginate(15)->withQueryString();
        $categories = Category::all();

        return view('admin.products.index', compact('products', 'categories'));
    }

    public function create()
    {
        $categories = Category::active()->get();
        $regularMockupEnabled = Setting::get('regular_product_bottle_mockup_enabled', '0') === '1';
        $bottleVariations = $regularMockupEnabled
            ? ComboBottleVariation::active()->whereNotNull('image')->orderBy('sort_order')->get()
            : collect();
        $availablePerfumes = Product::with('category')->orderBy('category_id')->orderBy('name')->get();

        return view('admin.products.create', compact('categories', 'regularMockupEnabled', 'bottleVariations', 'availablePerfumes'));
    }

    /**
     * Validation rules shared between product creation and update.
     */
    private function productValidationRules(bool $isUpdate = false): array
    {
        return [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'gender' => 'nullable|in:male,female,unisex',
            'bottle_size' => 'nullable|string|max:30',
            'bottle_type_option' => 'nullable|in:auto,spray,roll_on,both',
            'default_bottle_type' => 'nullable|in:spray,roll_on',
            'scent_notes' => 'nullable|string|max:1000',
            'fragrance_family' => 'nullable|string|max:180',
            'fragrance_family_list' => 'nullable|array',
            'fragrance_family_list.*' => 'string|max:60',
            'occasion' => 'nullable|string|max:180',
            'occasion_list' => 'nullable|array',
            'occasion_list.*' => 'string|max:60',
            'fb_product_id' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'sale_price' => $isUpdate ? 'nullable|numeric|min:0' : 'nullable|numeric|min:0|lt:price',
            'delivery_charge' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'gallery' => 'nullable|array',
            'gallery.*' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'videos' => 'nullable|array',
            'videos.*' => 'nullable|mimes:mp4,mov,ogg,qt,webm|max:51200',
            'remove_gallery' => 'nullable|array',
            'remove_gallery.*' => 'string',
            'remove_videos' => 'nullable|array',
            'remove_videos.*' => 'string',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'mockup_variation_id' => 'nullable|integer|exists:combo_bottle_variations,id',
            'mockup_base_bottle' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'mockup_sticker_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'combo_item_ids' => 'nullable|array',
            'combo_item_ids.*' => 'integer|exists:products,id',
            'combo_item_qty' => 'nullable|array',
            'combo_item_qty.*' => 'nullable|integer|min:1|max:99',
        ];
    }

    /**
     * Sync included single perfume products attached to a combo/bundle product.
     */
    private function syncComboItems(Request $request, Product $product): void
    {
        $itemIds = array_values(array_unique(array_filter(
            array_map('intval', (array) $request->input('combo_item_ids', [])),
            fn (int $id) => $id > 0 && $id !== $product->id
        )));

        $qtyMap = (array) $request->input('combo_item_qty', []);
        $syncData = [];
        foreach ($itemIds as $index => $itemId) {
            $qty = max(1, min(99, (int) ($qtyMap[$itemId] ?? 1)));
            $syncData[$itemId] = [
                'quantity' => $qty,
                'sort_order' => $index,
            ];
        }

        $product->comboItems()->sync($syncData);
    }

    /**
     * Generate a composited bottle + sticker image if the regular-product mockup feature is turned ON.
     */
    private function generateRegularProductMockup(Request $request): ?string
    {
        if (Setting::get('regular_product_bottle_mockup_enabled', '0') !== '1') {
            return null;
        }

        if (!$request->hasFile('mockup_sticker_image')) {
            return null;
        }

        $mockupService = app(BottleMockupService::class);
        $basePath = null;
        $tempBasePath = null;
        $box = null;

        if ($request->hasFile('mockup_base_bottle')) {
            $tempBasePath = $this->storePublicUpload($request->file('mockup_base_bottle'), 'products/bottles', 'mockup_base_bottle');
            $basePath = $tempBasePath;
            $box = $mockupService->detectBlackStickerBox(Storage::disk('public')->path($basePath));
        } elseif ($request->filled('mockup_variation_id')) {
            $variation = ComboBottleVariation::find($request->input('mockup_variation_id'));
            if ($variation && $variation->image) {
                $basePath = $variation->image;
                $box = $variation->getLabelBox();
            }
        }

        if (!$basePath) {
            return null;
        }

        $stickerPath = $this->storePublicUpload($request->file('mockup_sticker_image'), 'products/stickers', 'mockup_sticker_image');
        $generatedPath = $mockupService->compositeAndStore($basePath, $stickerPath, 'products', $box);

        Storage::disk('public')->delete($stickerPath);
        if ($tempBasePath) {
            Storage::disk('public')->delete($tempBasePath);
        }

        return $generatedPath;
    }

    /**
     * Store an uploaded media file on the public disk after verifying directory and write success.
     */
    private function storePublicUpload(UploadedFile $file, string $directory, string $errorKey): string
    {
        if (!$file->isValid()) {
            throw ValidationException::withMessages([
                $errorKey => $file->getErrorMessage() ?: 'The uploaded file failed to upload.',
            ]);
        }

        $targetDir = Storage::disk('public')->path($directory);
        if (!File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $isImageUpload = str_starts_with((string) $file->getMimeType(), 'image/')
            && !str_contains($directory, 'stickers');

        if ($isImageUpload) {
            $path = app(\App\Services\ImageOptimizationService::class)->storeOptimized($file, $directory, 1000, 82);
        } else {
            $path = $file->store($directory, 'public');
        }
        if ($path === false || empty($path)) {
            throw ValidationException::withMessages([
                $errorKey => 'Failed to save the uploaded file to disk. Please check uploads directory permissions.',
            ]);
        }

        return $path;
    }

    public function store(Request $request)
    {
        $request->validate($this->productValidationRules(false));

        $data = $request->only([
            'name', 'category_id', 'gender', 'bottle_size', 'scent_notes',
            'fb_product_id', 'description', 'price', 'sale_price', 'delivery_charge', 'stock',
        ]);
        if (Schema::hasColumn('products', 'bottle_type_option')) {
            $rawBottleOpt = trim((string) $request->input('bottle_type_option', ''));
            $data['bottle_type_option'] = in_array($rawBottleOpt, ['spray', 'roll_on', 'both'], true) ? $rawBottleOpt : null;
        }
        if (Schema::hasColumn('products', 'default_bottle_type')) {
            $rawDefaultType = trim((string) $request->input('default_bottle_type', ''));
            if (($data['bottle_type_option'] ?? null) === 'both') {
                $data['default_bottle_type'] = $rawDefaultType === 'roll_on' ? 'roll_on' : 'spray';
            } elseif (($data['bottle_type_option'] ?? null) === 'roll_on') {
                $data['default_bottle_type'] = 'roll_on';
            } elseif (($data['bottle_type_option'] ?? null) === 'spray') {
                $data['default_bottle_type'] = 'spray';
            } else {
                $data['default_bottle_type'] = null;
            }
        }
        $data['fragrance_family'] = $request->has('fragrance_family_list')
            ? implode(', ', array_filter(array_map('trim', (array) $request->input('fragrance_family_list', []))))
            : ($request->filled('fragrance_family') ? trim((string) $request->input('fragrance_family')) : null);
        $data['occasion'] = $request->has('occasion_list')
            ? implode(', ', array_filter(array_map('trim', (array) $request->input('occasion_list', []))))
            : ($request->filled('occasion') ? trim((string) $request->input('occasion')) : null);
        $data['slug'] = Str::slug($request->name);
        $data['is_active'] = $request->has('is_active');
        $data['is_featured'] = $request->has('is_featured');

        $count = Product::where('slug', $data['slug'])->count();
        if ($count > 0) {
            $data['slug'] .= '-' . ($count + 1);
        }

        $mockupGeneratedPath = $this->generateRegularProductMockup($request);

        if ($mockupGeneratedPath) {
            $data['image'] = $mockupGeneratedPath;
        } elseif ($request->hasFile('image')) {
            $data['image'] = $this->storePublicUpload($request->file('image'), 'products', 'image');
        }

        if ($request->hasFile('gallery')) {
            $galleryPaths = [];
            foreach ($request->file('gallery') as $file) {
                $galleryPaths[] = $this->storePublicUpload($file, 'products/gallery', 'gallery');
            }
            $data['gallery'] = $galleryPaths;
        }

        if ($request->hasFile('videos')) {
            $videoPaths = [];
            foreach ($request->file('videos') as $file) {
                $videoPaths[] = $this->storePublicUpload($file, 'products/videos', 'videos');
            }
            $data['videos'] = $videoPaths;
        }

        $product = Product::create($data);
        $this->syncComboItems($request, $product);
        $this->fillMissingFragranceMetadata($product);
        Cache::forget('quick_featured_products');
        Cache::forget('home_page_data_v1');
        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.products.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        $categories = Category::active()->get();
        $regularMockupEnabled = Setting::get('regular_product_bottle_mockup_enabled', '0') === '1';
        $bottleVariations = $regularMockupEnabled
            ? ComboBottleVariation::active()->whereNotNull('image')->orderBy('sort_order')->get()
            : collect();
        $product->load('comboItems.category');
        $availablePerfumes = Product::with('category')
            ->where('id', '!=', $product->id)
            ->orderBy('category_id')
            ->orderBy('name')
            ->get();

        return view('admin.products.edit', compact('product', 'categories', 'regularMockupEnabled', 'bottleVariations', 'availablePerfumes'));
    }

    public function update(Request $request, Product $product)
    {
        $request->validate($this->productValidationRules(true));

        $data = $request->only([
            'name', 'category_id', 'gender', 'bottle_size', 'scent_notes',
            'fb_product_id', 'description', 'price', 'sale_price', 'delivery_charge', 'stock',
        ]);
        if (Schema::hasColumn('products', 'bottle_type_option')) {
            $rawBottleOpt = trim((string) $request->input('bottle_type_option', ''));
            $data['bottle_type_option'] = in_array($rawBottleOpt, ['spray', 'roll_on', 'both'], true) ? $rawBottleOpt : null;
        }
        if (Schema::hasColumn('products', 'default_bottle_type')) {
            $rawDefaultType = trim((string) $request->input('default_bottle_type', ''));
            if (($data['bottle_type_option'] ?? null) === 'both') {
                $data['default_bottle_type'] = $rawDefaultType === 'roll_on' ? 'roll_on' : 'spray';
            } elseif (($data['bottle_type_option'] ?? null) === 'roll_on') {
                $data['default_bottle_type'] = 'roll_on';
            } elseif (($data['bottle_type_option'] ?? null) === 'spray') {
                $data['default_bottle_type'] = 'spray';
            } else {
                $data['default_bottle_type'] = null;
            }
        }
        if ($request->has('fragrance_family_list')) {
            $data['fragrance_family'] = implode(', ', array_filter(array_map('trim', (array) $request->input('fragrance_family_list', [])))) ?: null;
        } elseif ($request->has('fragrance_family')) {
            $data['fragrance_family'] = trim((string) $request->input('fragrance_family')) ?: null;
        }
        if ($request->has('occasion_list')) {
            $data['occasion'] = implode(', ', array_filter(array_map('trim', (array) $request->input('occasion_list', [])))) ?: null;
        } elseif ($request->has('occasion')) {
            $data['occasion'] = trim((string) $request->input('occasion')) ?: null;
        }
        $data['is_active'] = $request->has('is_active');
        $data['is_featured'] = $request->has('is_featured');

        if (!$request->filled('sale_price')) {
            $data['sale_price'] = null;
        }

        $mockupGeneratedPath = $this->generateRegularProductMockup($request);

        if ($mockupGeneratedPath) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $mockupGeneratedPath;
        } elseif ($request->hasFile('image')) {
            $newImagePath = $this->storePublicUpload($request->file('image'), 'products', 'image');
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $newImagePath;
        }

        $galleryPaths = $product->gallery ?? [];
        $removeGallery = $request->input('remove_gallery', []);
        if (!empty($removeGallery)) {
            foreach ($removeGallery as $pathToRemove) {
                if (in_array($pathToRemove, $galleryPaths, true)) {
                    Storage::disk('public')->delete($pathToRemove);
                }
            }
            $galleryPaths = array_values(array_diff($galleryPaths, $removeGallery));
            $data['gallery'] = $galleryPaths;
        }

        if ($request->hasFile('gallery')) {
            foreach ($request->file('gallery') as $file) {
                $galleryPaths[] = $this->storePublicUpload($file, 'products/gallery', 'gallery');
            }
            $data['gallery'] = array_values($galleryPaths);
        }

        $videoPaths = $product->videos ?? [];
        $removeVideos = $request->input('remove_videos', []);
        if (!empty($removeVideos)) {
            foreach ($removeVideos as $pathToRemove) {
                if (in_array($pathToRemove, $videoPaths, true)) {
                    Storage::disk('public')->delete($pathToRemove);
                }
            }
            $videoPaths = array_values(array_diff($videoPaths, $removeVideos));
            $data['videos'] = $videoPaths;
        }

        if ($request->hasFile('videos')) {
            foreach ($request->file('videos') as $file) {
                $videoPaths[] = $this->storePublicUpload($file, 'products/videos', 'videos');
            }
            $data['videos'] = array_values($videoPaths);
        }

        $product->update($data);
        $this->syncComboItems($request, $product);
        $this->fillMissingFragranceMetadata($product);
        Cache::forget('quick_featured_products');
        Cache::forget('home_page_data_v1');
        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }
        $product->delete();
        Cache::forget('quick_featured_products');
        Cache::forget('home_page_data_v1');
        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.products.index')->with('success', 'Product deleted successfully.');
    }

    private function fillMissingFragranceMetadata(Product $product): void
    {
        $product->refresh();
        $inferred = app(ProductFilterMetadataService::class)->inferMetadata($product);
        $fill = [];
        foreach (['gender', 'bottle_size', 'scent_notes', 'fragrance_family', 'occasion'] as $field) {
            if (empty($product->{$field}) && !empty($inferred[$field])) {
                $fill[$field] = $inferred[$field];
            }
        }
        if (!empty($fill)) {
            $product->update($fill);
        }
    }

    /**
     * Display the Product Organizer page to organize product & shop-offer serials.
     */
    public function organizer(Request $request)
    {
        $scope = $request->input('scope', 'featured');
        $selectedCategoryId = $request->input('category_id');

        $categories = Category::active()->withCount('products')->orderBy('name')->get();
        $featuredCount = Product::featured()->count();
        $totalProducts = Product::count();

        $hasOffersTable = \Illuminate\Support\Facades\Schema::hasTable('offers');
        $hasShowInShopCol = $hasOffersTable && \Illuminate\Support\Facades\Schema::hasColumn('offers', 'show_in_shop');
        $totalOffersCount = $hasOffersTable ? \App\Models\Offer::count() : 0;
        $shopOffersCount = $hasShowInShopCol ? \App\Models\Offer::forShop()->count() : 0;

        $products = collect();
        $offers = collect();

        if ($scope === 'featured') {
            $products = Product::with('category')
                ->featured()
                ->orderBy('featured_order', 'asc')
                ->orderBy('id', 'asc')
                ->get();
        } elseif ($scope === 'offers') {
            if ($hasOffersTable) {
                $offers = \App\Models\Offer::with(['products', 'shopCategory'])
                    ->orderBy('sort_order', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
            }
        } elseif ($scope === 'category') {
            $query = Product::with('category');
            if ($selectedCategoryId) {
                $query->where('category_id', $selectedCategoryId);
            } elseif ($categories->isNotEmpty()) {
                $selectedCategoryId = $categories->first()->id;
                $query->where('category_id', $selectedCategoryId);
            }
            $products = $query->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            if ($hasShowInShopCol && $selectedCategoryId) {
                $offers = \App\Models\Offer::with(['products', 'shopCategory'])
                    ->forShop()
                    ->where('shop_category_id', (int) $selectedCategoryId)
                    ->orderBy('sort_order', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
            }
        } else {
            // All products + shop-listed offers together in unified serial order
            $scope = 'all';
            $query = Product::with('category');
            if ($selectedCategoryId) {
                $query->where('category_id', $selectedCategoryId);
            }
            $products = $query->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            if ($hasShowInShopCol) {
                $offerQuery = \App\Models\Offer::with(['products', 'shopCategory'])->forShop();
                if ($selectedCategoryId) {
                    $offerQuery->where('shop_category_id', (int) $selectedCategoryId);
                }
                $offers = $offerQuery->orderBy('sort_order', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
            }
        }

        // Build unified organizer rows sorted by effective serial order
        $organizerItems = collect();
        foreach ($products as $p) {
            $organizerItems->push([
                'kind' => 'product',
                'id' => $p->id,
                'name' => $p->name,
                'name_bn' => $p->name_bn,
                'category_name' => $p->category ? $p->category->name : 'Uncategorized',
                'price' => (float) ($p->sale_price ?? $p->price),
                'image_url' => $p->image ? asset('uploads/' . $p->image) : null,
                'serial' => $scope === 'featured' ? (int) ($p->featured_order ?? 0) : (int) ($p->sort_order ?? 0),
                'is_featured' => (bool) $p->is_featured,
                'is_shop_offer' => false,
                'is_custom_offer' => false,
                'badge_text' => null,
                'status_label' => $p->is_active ? 'Active' : 'Inactive',
                'edit_url' => route('admin.products.edit', $p),
                'view_url' => route('product.show', $p->slug),
            ]);
        }

        foreach ($offers as $of) {
            $organizerItems->push([
                'kind' => 'offer',
                'id' => $of->id,
                'name' => $of->title,
                'name_bn' => $of->badge_text,
                'category_name' => $of->shopCategory ? ('Offer · ' . $of->shopCategory->name) : 'Special Offer',
                'price' => (float) $of->offer_price,
                'image_url' => $of->catalog_image_url,
                'serial' => (int) ($of->sort_order ?? 0),
                'is_featured' => false,
                'is_shop_offer' => (bool) ($of->show_in_shop ?? false),
                'is_custom_offer' => $of->hasBlankSlots(),
                'badge_text' => $of->badge_text,
                'status_label' => $of->status_label,
                'edit_url' => route('admin.offers.edit', $of),
                'view_url' => route('offers.show', $of->slug),
            ]);
        }

        $organizerItems = $organizerItems->sort(function ($a, $b) {
            if ($a['serial'] !== $b['serial']) {
                return $a['serial'] <=> $b['serial'];
            }
            if ($a['kind'] !== $b['kind']) {
                return $a['kind'] === 'offer' ? -1 : 1;
            }
            return $a['id'] <=> $b['id'];
        })->values();

        return view('admin.products.organizer', compact(
            'products',
            'organizerItems',
            'categories',
            'scope',
            'selectedCategoryId',
            'featuredCount',
            'totalProducts',
            'totalOffersCount',
            'shopOffersCount'
        ));
    }

    /**
     * Update the serial / sort orders for products and offers via AJAX.
     */
    public function updateOrder(Request $request)
    {
        $scope = $request->input('scope', 'featured');
        $orders = $request->input('orders', []);

        if (empty($orders) || !is_array($orders)) {
            return response()->json(['success' => false, 'message' => 'No order data received.'], 400);
        }

        $hasOffersTable = \Illuminate\Support\Facades\Schema::hasTable('offers');

        \Illuminate\Support\Facades\DB::transaction(function () use ($scope, $orders, $hasOffersTable) {
            foreach ($orders as $key => $item) {
                $id = is_array($item) ? ($item['id'] ?? null) : $key;
                $order = is_array($item) ? ($item['order'] ?? 0) : $item;
                $kind = is_array($item) ? strtolower((string) ($item['kind'] ?? ($scope === 'offers' ? 'offer' : 'product'))) : 'product';
                $fbProductId = is_array($item) ? ($item['fb_product_id'] ?? null) : null;

                if (!$id) {
                    continue;
                }

                if ($kind === 'offer') {
                    if ($hasOffersTable) {
                        \App\Models\Offer::where('id', (int) $id)->update(['sort_order' => (int) $order]);
                    }
                    continue;
                }

                $update = [];
                if ($scope === 'featured') {
                    $update['featured_order'] = (int) $order;
                } else {
                    $update['sort_order'] = (int) $order;
                }

                if ($fbProductId !== null) {
                    $trimmed = trim((string) $fbProductId);
                    $update['fb_product_id'] = ($trimmed !== '') ? $trimmed : null;
                }

                Product::where('id', (int) $id)->update($update);
            }
        });

        \Illuminate\Support\Facades\Cache::forget('sitemap_xml_v1');
        \Illuminate\Support\Facades\Cache::forget('home_page_data_v1');

        return response()->json([
            'success' => true,
            'message' => 'Product & offer serial orders updated successfully!'
        ]);
    }

    /**
     * Toggle a product's featured status from the organizer.
     */
    public function toggleFeatured(Request $request, Product $product)
    {
        $newStatus = !$product->is_featured;
        $data = ['is_featured' => $newStatus];

        if ($newStatus && ($product->featured_order === 0 || is_null($product->featured_order))) {
            $data['featured_order'] = (Product::max('featured_order') ?? 0) + 1;
        }

        $product->update($data);
        Cache::forget('quick_featured_products');

        return response()->json([
            'success' => true,
            'is_featured' => $newStatus,
            'message' => $newStatus ? 'Product marked as Featured.' : 'Product removed from Featured.'
        ]);
    }
}
