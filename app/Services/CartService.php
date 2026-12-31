<?php

namespace App\Services;

use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Setting;

class CartService
{
    public const BOTTLE_SPRAY = 'spray';
    public const BOTTLE_ROLL_ON = 'roll_on';

    /**
     * Normalize requested bottle type for an item.
     * Only 6ml and 15ml items support roll_on; defaults to spray for eligible items and null otherwise.
     */
    public static function normalizeBottleType(?string $raw, bool $supportsRollOn, string $default = self::BOTTLE_SPRAY): ?string
    {
        if (!$supportsRollOn) {
            return null;
        }

        $clean = strtolower(trim((string) $raw));
        if (in_array($clean, ['roll_on', 'roll-on', 'rollon', 'roll on'], true)) {
            return self::BOTTLE_ROLL_ON;
        }
        if ($clean === self::BOTTLE_SPRAY) {
            return self::BOTTLE_SPRAY;
        }

        return $default === self::BOTTLE_ROLL_ON ? self::BOTTLE_ROLL_ON : self::BOTTLE_SPRAY;
    }

    /**
     * Normalize requested bottle type for a Product respecting per-product Spray / Roll-on / Both + Default settings.
     */
    public static function normalizeProductBottleType(?string $raw, Product $product): ?string
    {
        $option = $product->resolvedBottleTypeOption();
        if ($option === 'roll_on') {
            return self::BOTTLE_ROLL_ON;
        }
        if ($option === 'both') {
            return self::normalizeBottleType($raw, true, $product->resolvedDefaultBottleType());
        }

        return null;
    }

    public static function bottleTypeLabel(?string $bottleType): ?string
    {
        return match ($bottleType) {
            self::BOTTLE_ROLL_ON => 'Roll-on',
            self::BOTTLE_SPRAY => 'Spray',
            default => null,
        };
    }

    public static function productCartKey(int $productId, ?string $bottleType): string
    {
        return $bottleType === self::BOTTLE_ROLL_ON
            ? ($productId . '_roll_on')
            : (string) $productId;
    }

    public static function comboCartKey(int $packId, array $selectedQuantities, ?string $bottleType): string
    {
        ksort($selectedQuantities);
        $suffix = $bottleType === self::BOTTLE_ROLL_ON ? '_roll_on' : '';

        return 'combo_' . $packId . '_' . substr(md5(json_encode($selectedQuantities)), 0, 10) . $suffix;
    }

    /**
     * Build a canonical shareable /custom-combo URL encoding pack, bottle type, and selected perfume quantities.
     */
    public static function buildCustomComboShareUrl(int $packId, array $selectedPerfumes, ?string $bottleType = null): string
    {
        $base = route('custom-combo.index');
        $query = [];
        if ($packId > 0) {
            $query['pack'] = $packId;
        }
        if ($bottleType === self::BOTTLE_ROLL_ON) {
            $query['b'] = 'r';
        }
        $tokens = [];
        foreach ($selectedPerfumes as $key => $entry) {
            if (is_array($entry)) {
                $pid = (int) ($entry['id'] ?? $key);
                $qty = max(1, (int) ($entry['qty'] ?? 1));
            } else {
                $pid = (int) $key;
                $qty = max(1, (int) $entry);
            }
            if ($pid > 0) {
                $tokens[] = $pid . ':' . $qty;
            }
        }
        if (!empty($tokens)) {
            $query['p'] = implode(',', $tokens);
        }

        return empty($query) ? $base : ($base . '?' . http_build_query($query));
    }

    public static function formatOrderItemName(string $baseName, ?string $bottleType, ?string $subtitle = null): string
    {
        $displayName = $baseName;
        if ($bottleType === self::BOTTLE_ROLL_ON && stripos($displayName, '[roll-on]') === false) {
            $displayName .= ' [Roll-on]';
        }

        if ($subtitle !== null && $subtitle !== '') {
            return "{$displayName} ({$subtitle})";
        }

        return $displayName;
    }

    /**
     * Resolve session cart entries (standard products and custom combos) into unified display/order items.
     */
    public static function resolveCartItems(array $cart): array
    {
        if (empty($cart)) {
            return [
                'items' => [],
                'subtotal' => 0.0,
                'count' => 0,
            ];
        }

        $productIds = [];
        $comboPackIds = [];
        $offerIds = [];

        foreach ($cart as $key => $item) {
            $type = $item['type'] ?? 'product';
            if ($type === 'combo') {
                if (!empty($item['combo_pack_id'])) {
                    $comboPackIds[] = (int) $item['combo_pack_id'];
                }
            } elseif ($type === 'offer') {
                if (!empty($item['offer_id'])) {
                    $offerIds[] = (int) $item['offer_id'];
                }
            } else {
                $pid = (int) ($item['product_id'] ?? $key);
                if ($pid > 0) {
                    $productIds[] = $pid;
                }
            }
        }

        $products = !empty($productIds)
            ? Product::with('category')->whereIn('id', array_unique($productIds))->get()->keyBy('id')
            : collect();

        $comboPacks = !empty($comboPackIds)
            ? ComboPack::whereIn('id', array_unique($comboPackIds))->get()->keyBy('id')
            : collect();

        $offers = (!empty($offerIds) && \Illuminate\Support\Facades\Schema::hasTable('offers'))
            ? Offer::with('products')->whereIn('id', array_unique($offerIds))->get()->keyBy('id')
            : collect();

        $variationImages = !empty($comboPackIds)
            ? ComboBottleVariation::active()->get()->keyBy(fn($v) => strtolower(trim($v->name)))
            : collect();

        $defaultComboImg = Setting::get('custom_combo_default_perfume_image');

        $items = [];
        $subtotal = 0.0;
        $count = 0;

        foreach ($cart as $key => $item) {
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $entryType = $item['type'] ?? 'product';

            if ($entryType === 'offer') {
                $offerId = (int) ($item['offer_id'] ?? 0);
                $offer = $offers->get($offerId);

                $price = $offer ? (float) $offer->offer_price : (float) ($item['price'] ?? 0);
                $name = $offer ? $offer->title : (string) ($item['name'] ?? 'Special Offer');
                $deliveryCharge = $offer
                    ? ($offer->delivery_charge !== null ? (float) $offer->delivery_charge : null)
                    : (isset($item['delivery_charge']) && $item['delivery_charge'] !== null ? (float) $item['delivery_charge'] : null);

                $imageUrl = $offer?->primary_image_url
                    ?? (!empty($item['image']) ? asset('uploads/' . $item['image']) : null);

                $includedItems = is_array($item['included_items'] ?? null) ? $item['included_items'] : [];
                $parts = [];
                foreach ($includedItems as $inc) {
                    $incName = trim((string) ($inc['name'] ?? ''));
                    if ($incName === '') {
                        continue;
                    }
                    $incQty = max(1, (int) ($inc['qty'] ?? 1));
                    $incBottle = ($inc['bottle_type'] ?? null) === self::BOTTLE_ROLL_ON ? ' [Roll-on]' : '';
                    $incSlot = trim((string) ($inc['slot_label'] ?? ''));
                    $label = ($incSlot !== '' ? "{$incSlot}: " : '') . $incName . $incBottle . ($incQty > 1 ? " ×{$incQty}" : '');
                    $parts[] = $label;
                }
                $subtitle = implode(', ', $parts);

                $lineTotal = $price * $qty;
                $subtotal += $lineTotal;
                $count += $qty;

                $offerShareUrl = !empty($item['share_url'])
                    ? (string) $item['share_url']
                    : ($offer ? route('offers.show', $offer->slug) : route('offers.index'));

                $items[] = [
                    'key' => (string) $key,
                    'type' => 'offer',
                    'product' => null,
                    'combo_pack' => null,
                    'offer' => $offer,
                    'offer_included_items' => $includedItems,
                    'name' => $name,
                    'order_item_name' => $subtitle !== '' ? "{$name} ({$subtitle})" : $name,
                    'subtitle' => $subtitle,
                    'supports_roll_on' => false,
                    'bottle_type' => null,
                    'bottle_type_label' => null,
                    'selected_perfumes' => [],
                    'image_url' => $imageUrl,
                    'url' => $offerShareUrl,
                    'share_url' => $offerShareUrl,
                    'price' => $price,
                    'quantity' => $qty,
                    'max_qty' => 99,
                    'total' => $lineTotal,
                    'delivery_charge' => $deliveryCharge,
                    'capi_id' => 'offer_' . $offerId,
                ];
            } elseif ($entryType === 'combo') {
                $packId = (int) ($item['combo_pack_id'] ?? 0);
                $pack = $comboPacks->get($packId);

                $price = $pack ? (float) $pack->price : (float) ($item['price'] ?? 0);
                $name = $pack ? $pack->name : ($item['name'] ?? 'Custom Perfume Combo');
                $deliveryCharge = $pack
                    ? ($pack->delivery_charge !== null ? (float) $pack->delivery_charge : null)
                    : (isset($item['delivery_charge']) && $item['delivery_charge'] !== null ? (float) $item['delivery_charge'] : null);

                $matchedVariation = $pack ? $variationImages->get(strtolower(trim((string) $pack->bottle_size))) : null;

                $imageUrl = null;
                if ($pack && !empty($pack->image)) {
                    $imageUrl = asset('uploads/' . $pack->image);
                } elseif (!empty($item['image'])) {
                    $imageUrl = asset('uploads/' . $item['image']);
                } elseif ($matchedVariation && !empty($matchedVariation->image)) {
                    $imageUrl = asset('uploads/' . $matchedVariation->image);
                } elseif (!empty($defaultComboImg)) {
                    $imageUrl = asset('uploads/' . $defaultComboImg);
                } else {
                    $imageUrl = ComboPerfume::fallbackPlaceholderDataUri();
                }

                $selectedPerfumes = $item['selected_perfumes'] ?? [];
                $perfumeLabels = [];
                foreach ($selectedPerfumes as $sp) {
                    $pName = $sp['name'] ?? '';
                    $pQty = (int) ($sp['qty'] ?? 1);
                    if ($pName !== '') {
                        $perfumeLabels[] = $pQty > 1 ? "{$pName} (x{$pQty})" : $pName;
                    }
                }
                $subtitle = implode(', ', $perfumeLabels);

                $lineTotal = $price * $qty;
                $subtotal += $lineTotal;
                $count += $qty;

                $supportsRollOn = $pack
                    ? $pack->supportsRollOn()
                    : in_array(strtolower(preg_replace('/\s+/', '', (string) ($item['bottle_size'] ?? ''))), ['6ml', '15ml'], true);
                $bottleType = self::normalizeBottleType($item['bottle_type'] ?? null, $supportsRollOn);

                $comboShareUrl = self::buildCustomComboShareUrl($packId, $selectedPerfumes, $bottleType);

                $items[] = [
                    'key' => (string) $key,
                    'type' => 'combo',
                    'product' => null,
                    'combo_pack' => $pack,
                    'name' => $name,
                    'order_item_name' => self::formatOrderItemName($name, $bottleType, $subtitle),
                    'subtitle' => $subtitle,
                    'supports_roll_on' => $supportsRollOn,
                    'bottle_type' => $bottleType,
                    'bottle_type_label' => self::bottleTypeLabel($bottleType),
                    'selected_perfumes' => $selectedPerfumes,
                    'image_url' => $imageUrl,
                    'url' => $comboShareUrl,
                    'share_url' => $comboShareUrl,
                    'price' => $price,
                    'quantity' => $qty,
                    'max_qty' => 99,
                    'total' => $lineTotal,
                    'delivery_charge' => $deliveryCharge,
                    'capi_id' => 'combo_' . $packId,
                ];
            } else {
                $pid = (int) ($item['product_id'] ?? $key);
                $product = $products->get($pid);
                if (!$product) {
                    continue;
                }

                $price = (float) ($product->sale_price ?? $product->price);
                $lineTotal = $price * $qty;
                $subtotal += $lineTotal;
                $count += $qty;

                $supportsRollOn = $product->supportsRollOn();
                $rawBottle = $item['bottle_type'] ?? (str_ends_with((string) $key, '_roll_on') ? self::BOTTLE_ROLL_ON : null);
                $bottleType = self::normalizeProductBottleType($rawBottle, $product);

                $items[] = [
                    'key' => (string) $key,
                    'type' => 'product',
                    'product' => $product,
                    'combo_pack' => null,
                    'name' => $product->name,
                    'order_item_name' => self::formatOrderItemName($product->name, $bottleType),
                    'subtitle' => null,
                    'supports_roll_on' => $supportsRollOn,
                    'bottle_type' => $bottleType,
                    'bottle_type_label' => self::bottleTypeLabel($bottleType),
                    'selected_perfumes' => [],
                    'image_url' => $product->image ? asset('uploads/' . $product->image) : null,
                    'url' => route('product.show', $product->slug),
                    'share_url' => route('product.show', $product->slug),
                    'price' => $price,
                    'quantity' => $qty,
                    'max_qty' => max(1, (int) $product->stock),
                    'total' => $lineTotal,
                    'delivery_charge' => $product->delivery_charge !== null ? (float) $product->delivery_charge : null,
                    'capi_id' => (string) $product->id,
                ];
            }
        }

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'count' => $count,
        ];
    }

    public static function calculateShipping($cart, $subtotal)
    {
        // 1. Check Free Delivery Threshold
        $freeThreshold = Setting::get('free_delivery_threshold');
        if ($freeThreshold !== null && $freeThreshold !== '' && $subtotal >= (float) $freeThreshold) {
            return 0; // Free delivery
        }

        if (empty($cart)) {
            return 0;
        }

        // 2. Calculate Individual Delivery Charges across Products & Combo Packs (Highest charge logic)
        $resolved = self::resolveCartItems($cart);
        $maxDeliveryCharge = 0;
        $hasIndividualCharge = false;

        foreach ($resolved['items'] as $item) {
            if ($item['delivery_charge'] !== null) {
                $hasIndividualCharge = true;
                if ($item['delivery_charge'] > $maxDeliveryCharge) {
                    $maxDeliveryCharge = $item['delivery_charge'];
                }
            }
        }

        if ($hasIndividualCharge) {
            return (float) $maxDeliveryCharge;
        }

        // 3. Fallback to Global Delivery Charge
        $globalCharge = Setting::get('global_delivery_charge', 50);
        return (float) $globalCharge;
    }

    /**
     * Resolve currently applied session promo code against the given cart subtotal.
     *
     * @return array{coupon: ?\App\Models\Coupon, code: ?string, discount: float}
     */
    public static function resolveAppliedCoupon(float $subtotal): array
    {
        $code = strtoupper(trim((string) session('applied_coupon_code', '')));
        if ($code === '' || $subtotal <= 0 || !\Illuminate\Support\Facades\Schema::hasTable('coupons')) {
            return ['coupon' => null, 'code' => null, 'discount' => 0.0];
        }

        $coupon = \App\Models\Coupon::where('code', $code)->first();
        if (!$coupon) {
            session()->forget('applied_coupon_code');
            return ['coupon' => null, 'code' => null, 'discount' => 0.0];
        }

        $check = $coupon->validateForSubtotal($subtotal);
        if (!$check['valid']) {
            return ['coupon' => null, 'code' => null, 'discount' => 0.0];
        }

        return [
            'coupon' => $coupon,
            'code' => $coupon->code,
            'discount' => (float) $check['discount'],
        ];
    }

    /**
     * All 64 districts of Bangladesh (top e-commerce hubs listed first for quick selection).
     *
     * @return string[]
     */
    public static function bdDistricts(): array
    {
        return [
            'Dhaka', 'Chattogram', 'Sylhet', 'Gazipur', 'Narayanganj', 'Cumilla', 'Rajshahi', 'Khulna',
            'Barishal', 'Rangpur', 'Mymensingh', 'Bogura', 'Jashore', 'Noakhali', 'Feni', 'Tangail',
            'Cox\'s Bazar', 'Brahmanbaria', 'Narsingdi', 'Dinajpur', 'Kushtia', 'Pabna', 'Sirajganj',
            'Faridpur', 'Manikganj', 'Munshiganj', 'Chandpur', 'Lakshmipur', 'Habiganj', 'Moulvibazar',
            'Sunamganj', 'Kishoreganj', 'Jamalpur', 'Netrokona', 'Sherpur', 'Gopalganj', 'Madaripur',
            'Rajbari', 'Shariatpur', 'Bagerhat', 'Chuadanga', 'Jhenaidah', 'Magura', 'Meherpur',
            'Narail', 'Satkhira', 'Barguna', 'Bhola', 'Jhalokati', 'Patuakhali', 'Pirojpur',
            'Bandarban', 'Khagrachhari', 'Rangamati', 'Joypurhat', 'Naogaon', 'Natore', 'Chapainawabganj',
            'Gaibandha', 'Kurigram', 'Lalmonirhat', 'Nilphamari', 'Panchagarh', 'Thakurgaon',
        ];
    }
}
