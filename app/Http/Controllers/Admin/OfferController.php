<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ImageOptimizationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class OfferController extends Controller
{
    public function index()
    {
        $offers = Schema::hasTable('offers')
            ? Offer::with(['products.category', 'shopCategory'])->ordered()->get()
            : collect();
        $globalDelivery = (float) Setting::get('global_delivery_charge', 70);

        return view('admin.offers.index', compact('offers', 'globalDelivery'));
    }

    public function create()
    {
        $offer = new Offer(['is_active' => true, 'sort_order' => 0]);
        $products = Product::with('category')->orderBy('sort_order')->orderBy('name')->get();
        $categories = Category::active()->orderBy('name')->get();
        $globalDelivery = (float) Setting::get('global_delivery_charge', 70);

        return view('admin.offers.form', compact('offer', 'products', 'categories', 'globalDelivery'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateOfferRequest($request);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = app(ImageOptimizationService::class)->storeOptimized($request->file('image'), 'offers', 1200, 82);
        }

        $productImagePath = null;
        if ($request->hasFile('product_image')) {
            $productImagePath = app(ImageOptimizationService::class)->storeSquareOptimized($request->file('product_image'), 'offers', 1080, 86);
        }

        $tz = config('app.timezone', 'Asia/Dhaka');
        $startsAt = !empty($validated['starts_at']) ? Carbon::parse($validated['starts_at'], $tz) : null;
        $expiresAt = !empty($validated['expires_at']) ? Carbon::parse($validated['expires_at'], $tz) : null;

        $fixedSync = $this->buildFixedProductsSync($validated['fixed_products'] ?? []);
        $blankSlots = $this->normalizeBlankSlotsInput($validated['blank_slots'] ?? []);

        if (empty($fixedSync) && empty($blankSlots)) {
            return back()->withInput()->withErrors([
                'fixed_products' => 'Please add at least one product or at least one custom blank product slot to this offer.',
            ]);
        }

        DB::transaction(function () use ($request, $validated, $imagePath, $productImagePath, $startsAt, $expiresAt, $fixedSync, $blankSlots) {
            $offer = Offer::create([
                'title' => trim((string) $validated['title']),
                'badge_text' => trim((string) ($validated['badge_text'] ?? '')) ?: null,
                'description' => trim((string) ($validated['description'] ?? '')) ?: null,
                'image' => $imagePath,
                'product_image' => $productImagePath,
                'offer_price' => round((float) $validated['offer_price'], 2),
                'original_price' => isset($validated['original_price']) && $validated['original_price'] !== '' && $validated['original_price'] !== null
                    ? round((float) $validated['original_price'], 2)
                    : null,
                'delivery_charge' => isset($validated['delivery_charge']) && $validated['delivery_charge'] !== '' && $validated['delivery_charge'] !== null
                    ? round((float) $validated['delivery_charge'], 2)
                    : null,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'blank_slots' => $blankSlots,
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'is_active' => $request->boolean('is_active'),
                'show_in_shop' => $request->boolean('show_in_shop'),
                'shop_category_id' => !empty($validated['shop_category_id']) ? (int) $validated['shop_category_id'] : null,
            ]);

            $offer->products()->sync($fixedSync);
        });

        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.offers.index')->with('success', 'Special offer created successfully!');
    }

    public function edit(Offer $offer)
    {
        $offer->load('products.category');
        $products = Product::with('category')->orderBy('sort_order')->orderBy('name')->get();
        $categories = Category::active()->orderBy('name')->get();
        $globalDelivery = (float) Setting::get('global_delivery_charge', 70);

        return view('admin.offers.form', compact('offer', 'products', 'categories', 'globalDelivery'));
    }

    public function update(Request $request, Offer $offer)
    {
        $validated = $this->validateOfferRequest($request);

        $fixedSync = $this->buildFixedProductsSync($validated['fixed_products'] ?? []);
        $blankSlots = $this->normalizeBlankSlotsInput($validated['blank_slots'] ?? []);

        if (empty($fixedSync) && empty($blankSlots)) {
            return back()->withInput()->withErrors([
                'fixed_products' => 'Please add at least one product or at least one custom blank product slot to this offer.',
            ]);
        }

        $imagePath = $offer->image;
        if ($request->boolean('remove_image') && $imagePath) {
            Storage::disk('public')->delete($imagePath);
            $imagePath = null;
        }
        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = app(ImageOptimizationService::class)->storeOptimized($request->file('image'), 'offers', 1200, 82);
        }

        $productImagePath = $offer->product_image;
        if ($request->boolean('remove_product_image') && $productImagePath) {
            Storage::disk('public')->delete($productImagePath);
            $productImagePath = null;
        }
        if ($request->hasFile('product_image')) {
            if ($productImagePath) {
                Storage::disk('public')->delete($productImagePath);
            }
            $productImagePath = app(ImageOptimizationService::class)->storeSquareOptimized($request->file('product_image'), 'offers', 1080, 86);
        }

        $tz = config('app.timezone', 'Asia/Dhaka');
        $startsAt = !empty($validated['starts_at']) ? Carbon::parse($validated['starts_at'], $tz) : null;
        $expiresAt = !empty($validated['expires_at']) ? Carbon::parse($validated['expires_at'], $tz) : null;

        DB::transaction(function () use ($request, $offer, $validated, $imagePath, $productImagePath, $startsAt, $expiresAt, $fixedSync, $blankSlots) {
            $offer->update([
                'title' => trim((string) $validated['title']),
                'badge_text' => trim((string) ($validated['badge_text'] ?? '')) ?: null,
                'description' => trim((string) ($validated['description'] ?? '')) ?: null,
                'image' => $imagePath,
                'product_image' => $productImagePath,
                'offer_price' => round((float) $validated['offer_price'], 2),
                'original_price' => isset($validated['original_price']) && $validated['original_price'] !== '' && $validated['original_price'] !== null
                    ? round((float) $validated['original_price'], 2)
                    : null,
                'delivery_charge' => isset($validated['delivery_charge']) && $validated['delivery_charge'] !== '' && $validated['delivery_charge'] !== null
                    ? round((float) $validated['delivery_charge'], 2)
                    : null,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'blank_slots' => $blankSlots,
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'is_active' => $request->boolean('is_active'),
                'show_in_shop' => $request->boolean('show_in_shop'),
                'shop_category_id' => !empty($validated['shop_category_id']) ? (int) $validated['shop_category_id'] : null,
            ]);

            $offer->products()->sync($fixedSync);
        });

        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.offers.index')->with('success', 'Special offer updated successfully!');
    }

    public function toggle(Offer $offer)
    {
        $offer->update(['is_active' => !$offer->is_active]);
        Cache::forget('sitemap_xml_v1');

        return back()->with('success', "Offer \"{$offer->title}\" is now " . ($offer->is_active ? 'Active' : 'Inactive') . '.');
    }

    public function toggleShop(Offer $offer)
    {
        $offer->update(['show_in_shop' => !$offer->show_in_shop]);
        Cache::forget('sitemap_xml_v1');

        return back()->with('success', $offer->show_in_shop
            ? "Offer \"{$offer->title}\" is now listed directly on the Shop page!"
            : "Offer \"{$offer->title}\" removed from the Shop page (still visible on Offers page).");
    }

    public function destroy(Offer $offer)
    {
        $title = $offer->title;
        if ($offer->image) {
            Storage::disk('public')->delete($offer->image);
        }
        if ($offer->product_image) {
            Storage::disk('public')->delete($offer->product_image);
        }
        $offer->products()->detach();
        $offer->delete();
        Cache::forget('sitemap_xml_v1');

        return redirect()->route('admin.offers.index')->with('success', "Offer \"{$title}\" deleted.");
    }

    private function validateOfferRequest(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'badge_text' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:3000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'remove_image' => 'nullable|boolean',
            'product_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'remove_product_image' => 'nullable|boolean',
            'offer_price' => 'required|numeric|min:0|max:9999999',
            'original_price' => 'nullable|numeric|min:0|max:9999999',
            'delivery_charge' => 'nullable|numeric|min:0|max:99999',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'sort_order' => 'nullable|integer|min:-999|max:9999',
            'is_active' => 'nullable|boolean',
            'show_in_shop' => 'nullable|boolean',
            'shop_category_id' => 'nullable|integer|exists:categories,id',
            'fixed_products' => 'nullable|array',
            'fixed_products.*.product_id' => 'required|integer|exists:products,id',
            'fixed_products.*.quantity' => 'required|integer|min:1|max:99',
            'blank_slots' => 'nullable|array|max:12',
            'blank_slots.*.label' => 'nullable|string|max:120',
            'blank_slots.*.allowed_category_id' => 'nullable|integer|exists:categories,id',
            'blank_slots.*.allowed_bottle_size' => 'nullable|string|max:20',
            'blank_slots.*.max_price' => 'nullable|numeric|min:0|max:9999999',
        ]);
    }

    private function buildFixedProductsSync(array $rows): array
    {
        $sync = [];
        $order = 0;
        foreach ($rows as $row) {
            $pid = (int) ($row['product_id'] ?? 0);
            $qty = max(1, min(99, (int) ($row['quantity'] ?? 1)));
            if ($pid <= 0) {
                continue;
            }
            if (isset($sync[$pid])) {
                $sync[$pid]['quantity'] = min(99, $sync[$pid]['quantity'] + $qty);
            } else {
                $sync[$pid] = [
                    'quantity' => $qty,
                    'sort_order' => $order++,
                ];
            }
        }

        return $sync;
    }

    private function normalizeBlankSlotsInput(array $rows): array
    {
        $slots = [];
        $idx = 1;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                $label = 'Choose Product #' . $idx;
            }
            $catId = !empty($row['allowed_category_id']) ? (int) $row['allowed_category_id'] : null;
            $size = strtolower(trim((string) ($row['allowed_bottle_size'] ?? '')));
            $size = in_array($size, ['5ml', '6ml', '15ml', '30ml', 'combo'], true) ? $size : null;
            $maxPrice = (isset($row['max_price']) && $row['max_price'] !== '' && $row['max_price'] !== null)
                ? round(max(0.0, (float) $row['max_price']), 2)
                : null;

            $slots[] = [
                'label' => $label,
                'allowed_category_id' => $catId,
                'allowed_bottle_size' => $size,
                'max_price' => $maxPrice,
            ];
            $idx++;
        }

        return $slots;
    }
}
