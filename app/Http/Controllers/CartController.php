<?php

namespace App\Http\Controllers;

use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Offer;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index()
    {
        $cart = session()->get('cart', []);
        $resolved = CartService::resolveCartItems($cart);
        $cartItems = $resolved['items'];
        $subtotal = $resolved['subtotal'];

        $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
        $couponData = CartService::resolveAppliedCoupon($subtotal);
        $couponCode = $couponData['code'];
        $discount = $couponData['discount'];
        $total = max(0, $subtotal - $discount) + $shipping;
        $rawThreshold = \App\Models\Setting::get('free_delivery_threshold');
        $freeDeliveryThreshold = ($rawThreshold !== null && $rawThreshold !== '' && (float) $rawThreshold > 0)
            ? (float) $rawThreshold
            : null;

        return view('cart', compact('cartItems', 'subtotal', 'shipping', 'discount', 'couponCode', 'total', 'freeDeliveryThreshold'));
    }

    public function add(Request $request, $id)
    {
        $product = Product::with('category')->findOrFail($id);

        if (!$product->isInStock()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Product is out of stock.'], 400);
            }
            return back()->with('error', 'Product is out of stock.');
        }

        $bottleType = CartService::normalizeProductBottleType($request->input('bottle_type'), $product);
        $cartKey = CartService::productCartKey($product->id, $bottleType);

        $cart = session()->get('cart', []);
        $qty = max(1, (int) $request->input('quantity', 1));

        // Account for other variants of the same product already in cart when capping against stock
        $otherVariantQty = 0;
        foreach ($cart as $existingKey => $existingEntry) {
            if (($existingEntry['type'] ?? 'product') === 'product'
                && (string) $existingKey !== $cartKey
                && (int) ($existingEntry['product_id'] ?? $existingKey) === (int) $product->id
            ) {
                $otherVariantQty += max(0, (int) ($existingEntry['quantity'] ?? 0));
            }
        }
        $maxAllowedForKey = max(1, (int) $product->stock - $otherVariantQty);

        if (isset($cart[$cartKey])) {
            $cart[$cartKey]['product_id'] = $product->id;
            $cart[$cartKey]['bottle_type'] = $bottleType;
            $cart[$cartKey]['quantity'] = min($maxAllowedForKey, (int) $cart[$cartKey]['quantity'] + $qty);
        } else {
            $cart[$cartKey] = [
                'product_id' => $product->id,
                'quantity' => min($maxAllowedForKey, $qty),
                'bottle_type' => $bottleType,
            ];
        }

        session()->put('cart', $cart);

        \App\Models\VisitorLog::promoteFunnelStage(
            'add_to_cart',
            $request->hasSession() ? $request->session()->getId() : null,
            \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip()
        );

        $eventId = 'atc_' . $product->id . '_' . bin2hex(random_bytes(6));

        $fbc = $request->input('fbc') ?? $request->cookie('_fbc') ?? session('fbc');
        if (!$fbc && ($request->input('fbclid') ?? $request->query('fbclid') ?? session('fbclid'))) {
            $fbclid = $request->input('fbclid') ?? $request->query('fbclid') ?? session('fbclid');
            $fbc = 'fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . trim($fbclid);
            session(['fbc' => $fbc]);
        }
        $fbp = $request->input('fbp') ?? $request->cookie('_fbp') ?? session('fbp');

        $product->loadMissing('category');
        $userData = array_filter([
            'fbc' => $fbc,
            'fbp' => $fbp,
            'ip_address' => \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip(),
            'user_agent' => $request->userAgent(),
            'event_source_url' => $request->headers->get('referer') ?? url()->previous() ?? $request->url(),
        ]);

        \App\Jobs\SendFacebookCapiEvent::send('AddToCart', array_filter([
            'content_name' => $product->name,
            'content_category' => $product->category?->name,
            'content_ids' => [(string) $product->id],
            'contents' => [
                [
                    'id' => (string) $product->id,
                    'quantity' => (int) $qty,
                    'item_price' => (float) ($product->sale_price ?? $product->price),
                ],
            ],
            'content_type' => 'product',
            'value' => (float) (($product->sale_price ?? $product->price) * $qty),
            'currency' => 'BDT',
            'num_items' => (int) $qty
        ], fn($v) => $v !== null), $userData, $eventId);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Product added to cart!',
                'event_id' => $eventId,
                'product' => [
                    'id' => (string) $product->id,
                    'name' => $product->name,
                    'category' => $product->category?->name,
                    'bottle_type' => $bottleType,
                    'price' => (float) ($product->sale_price ?? $product->price),
                    'quantity' => (int) $qty,
                    'total' => (float) (($product->sale_price ?? $product->price) * $qty),
                ]
            ]);
        }

        return back()->with('success', 'Product added to cart!');
    }

    public function addCombo(Request $request)
    {
        $request->validate([
            'combo_pack_id' => 'required|exists:combo_packs,id',
            'perfumes' => 'required|array|min:1',
            'quantity' => 'nullable|integer|min:1|max:20',
            'bottle_type' => 'nullable|string|max:20',
        ]);

        $pack = ComboPack::active()->findOrFail($request->input('combo_pack_id'));
        $rawPerfumes = $request->input('perfumes', []);

        // Normalize perfumes map: [perfume_id => qty]
        $selectedQuantities = [];
        $totalSelected = 0;

        foreach ($rawPerfumes as $perfumeId => $pQty) {
            $pQty = (int) $pQty;
            if ($pQty > 0) {
                $selectedQuantities[(int) $perfumeId] = $pQty;
                $totalSelected += $pQty;
            }
        }

        if ($totalSelected !== (int) $pack->item_count) {
            $msg = "Please select exactly {$pack->item_count} perfume(s) for {$pack->name}. Currently selected: {$totalSelected}.";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $perfumes = ComboPerfume::active()
            ->whereIn('id', array_keys($selectedQuantities))
            ->get()
            ->keyBy('id');

        if ($perfumes->count() !== count($selectedQuantities)) {
            $msg = 'One or more selected perfumes are unavailable.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $selectedPerfumes = [];
        foreach ($selectedQuantities as $pId => $pQty) {
            $perfume = $perfumes->get($pId);
            $selectedPerfumes[] = [
                'id' => $perfume->id,
                'name' => $perfume->name,
                'qty' => $pQty,
            ];
        }

        $supportsRollOn = $pack->supportsRollOn();
        $bottleType = CartService::normalizeBottleType($request->input('bottle_type'), $supportsRollOn);
        $cartKey = CartService::comboCartKey($pack->id, $selectedQuantities, $bottleType);

        $cart = session()->get('cart', []);
        $qty = max(1, (int) $request->input('quantity', 1));

        $comboShareUrl = CartService::buildCustomComboShareUrl($pack->id, $selectedPerfumes, $bottleType);

        if (isset($cart[$cartKey])) {
            $cart[$cartKey]['quantity'] += $qty;
            $cart[$cartKey]['bottle_type'] = $bottleType;
            $cart[$cartKey]['share_url'] = $comboShareUrl;
        } else {
            $cart[$cartKey] = [
                'type' => 'combo',
                'combo_pack_id' => $pack->id,
                'name' => $pack->name,
                'bottle_size' => $pack->bottle_size,
                'bottle_type' => $bottleType,
                'price' => (float) $pack->price,
                'delivery_charge' => $pack->delivery_charge !== null ? (float) $pack->delivery_charge : null,
                'image' => $pack->image,
                'selected_perfumes' => $selectedPerfumes,
                'share_url' => $comboShareUrl,
                'quantity' => $qty,
            ];
        }

        session()->put('cart', $cart);

        \App\Models\VisitorLog::promoteFunnelStage(
            'add_to_cart',
            $request->hasSession() ? $request->session()->getId() : null,
            \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip()
        );

        $eventId = 'atc_combo_' . $pack->id . '_' . bin2hex(random_bytes(6));

        $fbc = $request->input('fbc') ?? $request->cookie('_fbc') ?? session('fbc');
        $fbp = $request->input('fbp') ?? $request->cookie('_fbp') ?? session('fbp');
        $userData = array_filter([
            'fbc' => $fbc,
            'fbp' => $fbp,
            'ip_address' => \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request),
            'user_agent' => $request->userAgent(),
            'event_source_url' => $request->headers->get('referer') ?? url()->previous() ?? $request->url(),
        ]);

        \App\Jobs\SendFacebookCapiEvent::send('AddToCart', [
            'content_name' => $pack->name,
            'content_category' => 'Custom Perfume Combo',
            'content_ids' => ['combo_' . $pack->id],
            'contents' => [
                [
                    'id' => 'combo_' . $pack->id,
                    'quantity' => $qty,
                    'item_price' => (float) $pack->price,
                ],
            ],
            'content_type' => 'product',
            'value' => (float) ($pack->price * $qty),
            'currency' => 'BDT',
            'num_items' => $qty,
        ], $userData, $eventId);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$pack->name} added to cart!",
                'event_id' => $eventId,
                'product' => [
                    'id' => 'combo_' . $pack->id,
                    'name' => $pack->name,
                    'category' => 'Custom Perfume Combo',
                    'bottle_type' => $bottleType,
                    'price' => (float) $pack->price,
                    'quantity' => $qty,
                    'total' => (float) ($pack->price * $qty),
                ],
            ]);
        }

        return back()->with('success', "{$pack->name} added to cart!");
    }

    public function addOffer(Request $request)
    {
        $request->validate([
            'offer_id' => 'required|integer|exists:offers,id',
            'quantity' => 'nullable|integer|min:1|max:20',
            'slot_products' => 'nullable|array',
            'slot_products.*' => 'nullable|integer|exists:products,id',
            'slot_bottle_types' => 'nullable|array',
            'slot_bottle_types.*' => 'nullable|string|max:20',
            'fixed_bottle_types' => 'nullable|array',
            'fixed_bottle_types.*' => 'nullable|string|max:20',
        ]);

        $offer = Offer::with('products.category')->findOrFail((int) $request->input('offer_id'));
        if (!$offer->is_live) {
            $msg = 'This special offer is no longer active or has expired.';
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $qty = max(1, min(20, (int) $request->input('quantity', 1)));
        $rawSlotProducts = (array) $request->input('slot_products', []);
        $rawSlotBottles = (array) $request->input('slot_bottle_types', []);
        $rawFixedBottles = (array) $request->input('fixed_bottle_types', []);

        $includedItems = [];
        $neededStockByProduct = [];
        $productsById = [];
        $fixedBottleOverridesForUrl = [];
        $slotSelectionsForUrl = [];

        // 1. Validate fixed products included in this offer
        foreach ($offer->products as $fixedProd) {
            $pQty = max(1, (int) ($fixedProd->pivot->quantity ?? 1));
            if (!$fixedProd->is_active || !$fixedProd->isInStock()) {
                $msg = "Sorry, \"{$fixedProd->name}\" inside this offer is currently out of stock.";
                return ($request->ajax() || $request->wantsJson())
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : back()->with('error', $msg);
            }

            $bottleType = CartService::normalizeProductBottleType(
                $rawFixedBottles[$fixedProd->id] ?? null,
                $fixedProd
            );

            if ($fixedProd->resolvedBottleTypeOption() === 'both' && $bottleType && $bottleType !== $fixedProd->resolvedDefaultBottleType()) {
                $fixedBottleOverridesForUrl[$fixedProd->id] = $bottleType;
            }

            $includedItems[] = [
                'product_id' => $fixedProd->id,
                'name' => $fixedProd->name,
                'qty' => $pQty,
                'slot_label' => null,
                'bottle_type' => $bottleType,
            ];
            $neededStockByProduct[$fixedProd->id] = ($neededStockByProduct[$fixedProd->id] ?? 0) + ($pQty * $qty);
            $productsById[$fixedProd->id] = $fixedProd;
        }

        // 2. Validate customer-chosen products for every custom blank slot
        $slots = $offer->normalized_blank_slots;
        if (!empty($slots)) {
            $pickedIds = array_values(array_unique(array_filter(array_map('intval', $rawSlotProducts))));
            $slotProductModels = !empty($pickedIds)
                ? Product::with('category')->whereIn('id', $pickedIds)->get()->keyBy('id')
                : collect();

            foreach ($slots as $slot) {
                $idx = $slot['index'];
                $chosenId = isset($rawSlotProducts[$idx]) ? (int) $rawSlotProducts[$idx] : 0;
                $chosenProduct = $chosenId > 0 ? $slotProductModels->get($chosenId) : null;

                if (!$chosenProduct) {
                    $msg = "Please choose a product for \"{$slot['label']}\".";
                    return ($request->ajax() || $request->wantsJson())
                        ? response()->json(['success' => false, 'message' => $msg], 422)
                        : back()->with('error', $msg);
                }

                if (!$offer->productMatchesSlot($chosenProduct, $slot)) {
                    $msg = "\"{$chosenProduct->name}\" is not eligible for \"{$slot['label']}\".";
                    return ($request->ajax() || $request->wantsJson())
                        ? response()->json(['success' => false, 'message' => $msg], 422)
                        : back()->with('error', $msg);
                }

                $bottleType = CartService::normalizeProductBottleType(
                    $rawSlotBottles[$idx] ?? null,
                    $chosenProduct
                );

                $slotSelectionsForUrl[$idx] = [
                    'product_id' => $chosenProduct->id,
                    'bottle_type' => $bottleType,
                ];

                $includedItems[] = [
                    'product_id' => $chosenProduct->id,
                    'name' => $chosenProduct->name,
                    'qty' => 1,
                    'slot_label' => $slot['label'],
                    'bottle_type' => $bottleType,
                ];
                $neededStockByProduct[$chosenProduct->id] = ($neededStockByProduct[$chosenProduct->id] ?? 0) + $qty;
                $productsById[$chosenProduct->id] = $chosenProduct;
            }
        }

        // 3. Verify combined stock across fixed + blank slot items
        foreach ($neededStockByProduct as $pid => $totalNeeded) {
            $prod = $productsById[$pid] ?? null;
            if (!$prod || (int) $prod->stock < $totalNeeded) {
                $pName = $prod ? $prod->name : 'Selected product';
                $msg = "Insufficient stock for \"{$pName}\".";
                return ($request->ajax() || $request->wantsJson())
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : back()->with('error', $msg);
            }
        }

        $offerShareUrl = $offer->buildShareUrl($slotSelectionsForUrl, $fixedBottleOverridesForUrl);

        $signature = array_map(fn ($r) => [
            'id' => $r['product_id'],
            'q' => $r['qty'],
            's' => $r['slot_label'],
            'b' => $r['bottle_type'],
        ], $includedItems);
        $cartKey = 'offer_' . $offer->id . '_' . substr(md5(json_encode($signature)), 0, 10);

        $cart = session()->get('cart', []);
        if (isset($cart[$cartKey])) {
            $cart[$cartKey]['quantity'] = min(99, (int) $cart[$cartKey]['quantity'] + $qty);
            $cart[$cartKey]['share_url'] = $offerShareUrl;
        } else {
            $cart[$cartKey] = [
                'type' => 'offer',
                'offer_id' => $offer->id,
                'name' => $offer->title,
                'price' => (float) $offer->offer_price,
                'delivery_charge' => $offer->delivery_charge !== null ? (float) $offer->delivery_charge : null,
                'image' => $offer->image,
                'included_items' => $includedItems,
                'share_url' => $offerShareUrl,
                'quantity' => $qty,
            ];
        }

        session()->put('cart', $cart);

        \App\Models\VisitorLog::promoteFunnelStage(
            'add_to_cart',
            $request->hasSession() ? $request->session()->getId() : null,
            \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip()
        );

        $eventId = 'atc_offer_' . $offer->id . '_' . bin2hex(random_bytes(6));
        $fbc = $request->input('fbc') ?? $request->cookie('_fbc') ?? session('fbc');
        $fbp = $request->input('fbp') ?? $request->cookie('_fbp') ?? session('fbp');
        $userData = array_filter([
            'fbc' => $fbc,
            'fbp' => $fbp,
            'ip_address' => \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip(),
            'user_agent' => $request->userAgent(),
            'event_source_url' => $request->headers->get('referer') ?? url()->previous() ?? route('offers.index'),
        ]);

        \App\Jobs\SendFacebookCapiEvent::send('AddToCart', [
            'content_name' => $offer->title,
            'content_category' => 'Special Offer',
            'content_ids' => ['offer_' . $offer->id],
            'contents' => [
                [
                    'id' => 'offer_' . $offer->id,
                    'quantity' => $qty,
                    'item_price' => (float) $offer->offer_price,
                ],
            ],
            'content_type' => 'product',
            'value' => (float) ($offer->offer_price * $qty),
            'currency' => 'BDT',
            'num_items' => $qty,
        ], $userData, $eventId);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$offer->title} added to cart!",
                'event_id' => $eventId,
                'product' => [
                    'id' => 'offer_' . $offer->id,
                    'name' => $offer->title,
                    'category' => 'Special Offer',
                    'price' => (float) $offer->offer_price,
                    'quantity' => $qty,
                    'total' => (float) ($offer->offer_price * $qty),
                ],
            ]);
        }

        return back()->with('success', "{$offer->title} added to cart!");
    }

    public function update(Request $request, $id)
    {
        $cart = session()->get('cart', []);
        $activeKey = (string) $id;

        if (isset($cart[$activeKey])) {
            $entry = $cart[$activeKey];
            $entryType = $entry['type'] ?? 'product';

            if ($entryType === 'offer') {
                $qty = $request->filled('quantity')
                    ? max(1, min(99, (int) $request->input('quantity', 1)))
                    : max(1, (int) ($entry['quantity'] ?? 1));
                $cart[$activeKey]['quantity'] = $qty;
                session()->put('cart', $cart);
            } elseif ($entryType === 'combo') {
                $qty = $request->filled('quantity')
                    ? max(1, min(99, (int) $request->input('quantity', 1)))
                    : max(1, (int) ($entry['quantity'] ?? 1));
                $entry['quantity'] = $qty;

                if ($request->filled('bottle_type')) {
                    $pack = !empty($entry['combo_pack_id']) ? ComboPack::find((int) $entry['combo_pack_id']) : null;
                    $supportsRollOn = $pack
                        ? $pack->supportsRollOn()
                        : in_array(strtolower(preg_replace('/\s+/', '', (string) ($entry['bottle_size'] ?? ''))), ['6ml', '15ml'], true);
                    if ($supportsRollOn) {
                        $newType = CartService::normalizeBottleType($request->input('bottle_type'), true);
                        $entry['bottle_type'] = $newType;

                        $selectedQtyMap = [];
                        foreach (($entry['selected_perfumes'] ?? []) as $sp) {
                            if (!empty($sp['id'])) {
                                $selectedQtyMap[(int) $sp['id']] = max(1, (int) ($sp['qty'] ?? 1));
                            }
                        }
                        $newKey = !empty($entry['combo_pack_id']) && !empty($selectedQtyMap)
                            ? CartService::comboCartKey((int) $entry['combo_pack_id'], $selectedQtyMap, $newType)
                            : $activeKey;

                        if ($newKey !== $activeKey) {
                            if (isset($cart[$newKey])) {
                                $cart[$newKey]['quantity'] = min(99, (int) $cart[$newKey]['quantity'] + $qty);
                            } else {
                                $cart[$newKey] = $entry;
                            }
                            unset($cart[$activeKey]);
                            $activeKey = $newKey;
                        } else {
                            $cart[$activeKey] = $entry;
                        }
                    }
                } else {
                    $cart[$activeKey] = $entry;
                }

                session()->put('cart', $cart);
            } else {
                $productId = (int) ($entry['product_id'] ?? $activeKey);
                $product = Product::with('category')->find($productId);
                if ($product) {
                    $qty = $request->filled('quantity')
                        ? max(1, (int) $request->input('quantity', 1))
                        : max(1, (int) ($entry['quantity'] ?? 1));

                    $currentType = CartService::normalizeProductBottleType(
                        $entry['bottle_type'] ?? (str_ends_with($activeKey, '_roll_on') ? CartService::BOTTLE_ROLL_ON : null),
                        $product
                    );
                    $newType = $request->filled('bottle_type')
                        ? CartService::normalizeProductBottleType($request->input('bottle_type'), $product)
                        : $currentType;
                    $newKey = CartService::productCartKey($product->id, $newType);

                    $entry['product_id'] = $product->id;
                    $entry['bottle_type'] = $newType;

                    if ($newKey !== $activeKey) {
                        $mergedQty = isset($cart[$newKey])
                            ? ((int) $cart[$newKey]['quantity'] + $qty)
                            : $qty;
                        $entry['quantity'] = min((int) $product->stock, max(1, $mergedQty));
                        $cart[$newKey] = $entry;
                        unset($cart[$activeKey]);
                        $activeKey = $newKey;
                    } else {
                        $otherQty = 0;
                        foreach ($cart as $k => $other) {
                            if ((string) $k !== $activeKey
                                && ($other['type'] ?? 'product') === 'product'
                                && (int) ($other['product_id'] ?? $k) === (int) $product->id
                            ) {
                                $otherQty += max(0, (int) ($other['quantity'] ?? 0));
                            }
                        }
                        $entry['quantity'] = min(max(1, (int) $product->stock - $otherQty), $qty);
                        $cart[$activeKey] = $entry;
                    }

                    session()->put('cart', $cart);
                }
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'cart_key' => $activeKey]);
        }

        return back()->with('success', 'Cart updated!');
    }

    public function remove(Request $request, $id)
    {
        $cart = session()->get('cart', []);
        unset($cart[$id]);
        session()->put('cart', $cart);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Item removed from cart.');
    }

    public function clear()
    {
        session()->forget('cart');
        return back()->with('success', 'Cart cleared.');
    }

    public function count()
    {
        $cart = session()->get('cart', []);
        $count = array_sum(array_column($cart, 'quantity'));
        return response()->json(['count' => $count]);
    }

    public function applyCoupon(Request $request)
    {
        $request->validate(['code' => 'required|string|max:50']);
        $code = strtoupper(trim((string) $request->input('code')));

        $cart = session()->get('cart', []);
        $resolved = CartService::resolveCartItems($cart);
        $subtotal = (float) $resolved['subtotal'];

        if ($subtotal <= 0) {
            $msg = 'Add an item to your cart before applying a promo code.';
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $coupon = \App\Models\Coupon::where('code', $code)->first();
        if (!$coupon) {
            $msg = "Invalid promo code \"{$code}\".";
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $check = $coupon->validateForSubtotal($subtotal);
        if (!$check['valid']) {
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $check['error']], 422)
                : back()->with('error', $check['error']);
        }

        session()->put('applied_coupon_code', $coupon->code);
        $shipping = CartService::calculateShipping($cart, $subtotal);
        $discount = (float) $check['discount'];
        $total = max(0, $subtotal - $discount) + $shipping;
        $msg = "Promo code {$coupon->code} applied! You saved ৳" . number_format($discount, 0) . '.';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'code' => $coupon->code,
                'discount' => $discount,
                'total' => $total,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function removeCoupon(Request $request)
    {
        session()->forget('applied_coupon_code');
        $msg = 'Promo code removed.';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }
}
