<?php

namespace App\Services;

use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Product;
use App\Models\Setting;

class CartService
{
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

        foreach ($cart as $key => $item) {
            if (($item['type'] ?? 'product') === 'combo') {
                if (!empty($item['combo_pack_id'])) {
                    $comboPackIds[] = (int) $item['combo_pack_id'];
                }
            } else {
                $productIds[] = (int) $key;
            }
        }

        $products = !empty($productIds)
            ? Product::whereIn('id', array_unique($productIds))->get()->keyBy('id')
            : collect();

        $comboPacks = !empty($comboPackIds)
            ? ComboPack::whereIn('id', array_unique($comboPackIds))->get()->keyBy('id')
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

            if (($item['type'] ?? 'product') === 'combo') {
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

                $items[] = [
                    'key' => (string) $key,
                    'type' => 'combo',
                    'product' => null,
                    'combo_pack' => $pack,
                    'name' => $name,
                    'order_item_name' => $subtitle !== '' ? "{$name} ({$subtitle})" : $name,
                    'subtitle' => $subtitle,
                    'selected_perfumes' => $selectedPerfumes,
                    'image_url' => $imageUrl,
                    'url' => route('home') . '#custom-combo-builder',
                    'price' => $price,
                    'quantity' => $qty,
                    'max_qty' => 99,
                    'total' => $lineTotal,
                    'delivery_charge' => $deliveryCharge,
                    'capi_id' => 'combo_' . $packId,
                ];
            } else {
                $product = $products->get((int) $key);
                if (!$product) {
                    continue;
                }

                $price = (float) ($product->sale_price ?? $product->price);
                $lineTotal = $price * $qty;
                $subtotal += $lineTotal;
                $count += $qty;

                $items[] = [
                    'key' => (string) $key,
                    'type' => 'product',
                    'product' => $product,
                    'combo_pack' => null,
                    'name' => $product->name,
                    'order_item_name' => $product->name,
                    'subtitle' => null,
                    'selected_perfumes' => [],
                    'image_url' => $product->image ? asset('uploads/' . $product->image) : null,
                    'url' => route('product.show', $product->slug),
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
