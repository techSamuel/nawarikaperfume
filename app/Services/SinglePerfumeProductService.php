<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ComboBottleVariation;
use App\Models\ComboPerfume;
use App\Models\ComboPerfumeSticker;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SinglePerfumeProductService
{
    public function __construct(private BottleMockupService $mockupService)
    {
    }

    /**
     * Create or sync single-bottle Product records (6ml, 15ml, 30ml) for every perfume in combo_perfumes,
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
        $variations = ComboBottleVariation::all()->keyBy(fn($v) => strtolower(trim($v->name)));
        $perfumes = ComboPerfume::with('stickers')->orderBy('sort_order')->orderBy('id')->get();
        $defaultFallbackPath = Setting::get('custom_combo_default_perfume_image');

        $sizeCategories = [];
        foreach ($sizePrices as $sizeKey => $price) {
            $variation = $variations->get(strtolower(trim($sizeKey)));
            $displaySize = $variation ? $variation->name : $sizeKey;
            $sizeCategories[$sizeKey] = $this->resolveCategoryForSize($displaySize);
        }

        $nameCounts = [];
        foreach ($perfumes as $perfume) {
            $norm = strtolower(trim($perfume->name));
            $nameCounts[$norm] = ($nameCounts[$norm] ?? 0) + 1;
        }

        $nextOrder = (int) (Product::max('sort_order') ?? 0) + 1;
        $created = 0;
        $updated = 0;
        $withImages = 0;

        foreach ($perfumes as $perfume) {
            $normName = strtolower(trim($perfume->name));
            $hasDuplicateName = ($nameCounts[$normName] ?? 0) > 1;
            $baseTitle = $hasDuplicateName && !empty($perfume->gender)
                ? trim($perfume->name) . ' (' . ucfirst($perfume->gender) . ')'
                : trim($perfume->name);

            foreach ($sizePrices as $sizeKey => $price) {
                $variation = $variations->get(strtolower(trim($sizeKey)));
                $displaySize = $variation ? $variation->name : $sizeKey;
                $sizeCategory = $sizeCategories[$sizeKey];
                $productName = $baseTitle . ' ' . $displaySize;
                $targetSlug = Str::slug($productName);

                $existing = Product::where('slug', $targetSlug)->first()
                    ?? Product::where('name', $productName)->first();

                $newImagePath = $this->resolveAndStoreProductImage(
                    $perfume,
                    $variation,
                    $targetSlug,
                    $defaultFallbackPath
                );

                if ($newImagePath) {
                    $withImages++;
                }

                $description = $this->buildDetailedDescription($perfume, $displaySize, (float) $price, $deliveryCharge);
                $descriptionBn = $this->buildDetailedDescriptionBn($perfume, $displaySize, (float) $price, $deliveryCharge);

                if ($existing) {
                    $updateData = [
                        'category_id' => $sizeCategory->id,
                        'price' => (float) $price,
                        'delivery_charge' => $deliveryCharge,
                        'description' => $description,
                        'description_bn' => $descriptionBn,
                    ];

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
                    Product::create([
                        'category_id' => $sizeCategory->id,
                        'name' => $productName,
                        'slug' => $this->ensureUniqueSlug($targetSlug),
                        'description' => $description,
                        'description_bn' => $descriptionBn,
                        'price' => (float) $price,
                        'delivery_charge' => $deliveryCharge,
                        'image' => $newImagePath,
                        'stock' => $defaultStock,
                        'is_active' => (bool) $perfume->is_active,
                        'is_featured' => false,
                        'sort_order' => $nextOrder++,
                    ]);
                    $created++;
                }
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'with_images' => $withImages,
        ];
    }

    private function buildDetailedDescription(
        ComboPerfume $perfume,
        string $displaySize,
        float $price,
        float $deliveryCharge
    ): string {
        $name = trim($perfume->name);
        $genderKey = strtolower(trim($perfume->gender ?: 'unisex'));
        $genderLabel = match ($genderKey) {
            'male' => 'Men (Male)',
            'female' => 'Women (Female)',
            default => 'Unisex (Men & Women)',
        };

        $sizeKey = strtolower(preg_replace('/\s+/', '', $displaySize));
        $bottleInfo = match ($sizeKey) {
            '5ml' => 'ultra-compact 5ml mini pocket spray bottle — perfect for trying new scents, everyday pocket carry, or travel',
            '6ml' => 'compact 6ml pocket spray bottle — ideal for testing your favourite scent, daily pocket carry, or travel',
            '15ml' => 'handy 15ml everyday spray bottle — balanced size for office, university, and regular outings',
            '30ml' => 'generous 30ml signature spray bottle — designed for long-term daily wear and gifting',
            default => "{$displaySize} premium spray bottle — easy to carry and spray evenly",
        };

        $approxSprays = match ($sizeKey) {
            '5ml' => 'Approx. 65–80 sprays',
            '6ml' => 'Approx. 80–100 sprays',
            '15ml' => 'Approx. 200–250 sprays',
            '30ml' => 'Approx. 400–500 sprays',
            default => 'Fine mist atomizer',
        };

        $occasion = match ($genderKey) {
            'male' => 'Office, casual outings, evening hangouts, dates, and special occasions.',
            'female' => 'Daily wear, university, brunch, parties, weddings, and evening events.',
            default => 'Anytime signature wear — office, travel, gatherings, and gifting for everyone.',
        };

        $notesText = !empty($perfume->notes)
            ? trim($perfume->notes)
            : 'Balanced top, heart, and base accords crafted for lasting freshness.';

        $priceText = number_format($price, 0);
        $deliveryText = $deliveryCharge == 0.0
            ? 'Free Delivery'
            : '৳' . number_format($deliveryCharge, 0) . ' Nationwide Delivery';

        return implode("\n", [
            "Experience {$name} ({$displaySize}) by Nawarika — a refined, long-lasting inspired fragrance bottled in a {$bottleInfo}.",
            "",
            "🌿 Fragrance Notes:",
            "• {$notesText}",
            "",
            "✨ Key Highlights:",
            "• Rich, long-lasting aroma crafted for Bangladesh weather",
            "• Smooth fine-mist spray atomizer ({$approxSprays})",
            "• Leak-resistant, travel-friendly glass bottle with Nawarika label",
            "• Suitable for {$genderLabel}",
            "• Affordable way to enjoy luxury-inspired scents without paying full designer prices",
            "",
            "🎯 Best Occasions:",
            "• {$occasion}",
            "",
            "📦 Product Specifications:",
            "• Brand: Nawarika",
            "• Fragrance: {$name}",
            "• Bottle Size: {$displaySize} Spray Bottle",
            "• Category: {$genderLabel}",
            "• Concentration: Long-Lasting Eau de Parfum (Inspired)",
            "• Price: ৳{$priceText}",
            "• Delivery: {$deliveryText} (Cash on Delivery Available)",
            "",
            "💡 How to Use:",
            "Spray gently on pulse points — wrists, neck, and behind the ears (or lightly on clothes from 6–8 inches away) for best projection and longevity.",
            "",
            "🎁 Want Multiple Scents?",
            "Check out our Customise Perfume Combo page to mix and match your favourite 5ml, 6ml, 15ml, or 30ml perfumes at a special combo price!",
        ]);
    }

    private function buildDetailedDescriptionBn(
        ComboPerfume $perfume,
        string $displaySize,
        float $price,
        float $deliveryCharge
    ): string {
        $name = trim($perfume->name);
        $genderKey = strtolower(trim($perfume->gender ?: 'unisex'));
        $genderBn = match ($genderKey) {
            'male' => 'পুরুষদের জন্য (Male)',
            'female' => 'নারীদের জন্য (Female)',
            default => 'ইউনিসেক্স (ছেলে ও মেয়ে সবার জন্য)',
        };

        $sizeKey = strtolower(preg_replace('/\s+/', '', $displaySize));
        $bottleInfoBn = match ($sizeKey) {
            '5ml' => 'আল্ট্রা-কমপ্যাক্ট 5ml মিনি পকেট স্প্রে বোতল — নতুন ঘ্রাণ ট্রাই করা, পকেটে রাখা ও ট্রাভেলের জন্য দারুণ',
            '6ml' => 'কমপ্যাক্ট 6ml পকেট স্প্রে বোতল — পকেটে রাখা, ট্রাভেল ও পছন্দের ঘ্রাণ ট্রাই করার জন্য আদর্শ',
            '15ml' => 'সহজে বহনযোগ্য 15ml স্প্রে বোতল — অফিস, ইউনিভার্সিটি ও প্রতিদিনের ব্যবহারের জন্য দারুণ',
            '30ml' => 'প্রিমিয়াম 30ml সিগনেচার স্প্রে বোতল — দীর্ঘদিনের ব্যবহার ও উপহারের জন্য সেরা',
            default => "{$displaySize} প্রিমিয়াম স্প্রে বোতল",
        };

        $notesText = !empty($perfume->notes) ? trim($perfume->notes) : 'সতেজ ও দীর্ঘস্থায়ী সুগন্ধি নোটস।';
        $priceText = number_format($price, 0);
        $deliveryText = $deliveryCharge == 0.0
            ? 'ফ্রি ডেলিভারি'
            : '৳' . number_format($deliveryCharge, 0) . ' সারা বাংলাদেশে ডেলিভারি';

        return implode("\n", [
            "Nawarika-এর {$name} ({$displaySize}) — {$bottleInfoBn}।",
            "",
            "🌿 ফ্র্যাগ্রান্স নোটস:",
            "• {$notesText}",
            "",
            "✨ মূল বৈশিষ্ট্য:",
            "• বাংলাদেশের আবহাওয়ায় উপযোগী দীর্ঘস্থায়ী ঘ্রাণ",
            "• ফাইন-মিস্ট স্প্রে অ্যাটোমাইজার ও লিক-প্রুফ গ্লাস বোতল",
            "• {$genderBn}",
            "• সাশ্রয়ী দামে লাক্সারি ইন্সপায়ার্ড পারফিউমের অভিজ্ঞতা",
            "",
            "📦 পণ্যের তথ্য:",
            "• ব্র্যান্ড: Nawarika",
            "• পারফিউম: {$name}",
            "• সাইজ: {$displaySize} স্প্রে বোতল",
            "• মূল্য: ৳{$priceText}",
            "• ডেলিভারি: {$deliveryText} (ক্যাশ অন ডেলিভারি সুবিধা)",
            "",
            "💡 ব্যবহারবিধি:",
            "কবজি, গলা ও কানের পেছনে অথবা ৬–৮ ইঞ্চি দূর থেকে কাপড়ে হালকা স্প্রে করুন।",
        ]);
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
            ?? Product::where('name', $productName)->first();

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
