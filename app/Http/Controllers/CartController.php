<?php

namespace App\Http\Controllers;

use App\Models\ComboPack;
use App\Models\ComboPerfume;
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
        $product = Product::findOrFail($id);

        if (!$product->isInStock()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Product is out of stock.'], 400);
            }
            return back()->with('error', 'Product is out of stock.');
        }

        $cart = session()->get('cart', []);
        $qty = $request->input('quantity', 1);

        if (isset($cart[$id])) {
            $cart[$id]['quantity'] += $qty;
        } else {
            $cart[$id] = ['quantity' => $qty];
        }

        if ($cart[$id]['quantity'] > $product->stock) {
            $cart[$id]['quantity'] = $product->stock;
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

        ksort($selectedQuantities);
        $cartKey = 'combo_' . $pack->id . '_' . substr(md5(json_encode($selectedQuantities)), 0, 10);

        $cart = session()->get('cart', []);
        $qty = max(1, (int) $request->input('quantity', 1));

        if (isset($cart[$cartKey])) {
            $cart[$cartKey]['quantity'] += $qty;
        } else {
            $cart[$cartKey] = [
                'type' => 'combo',
                'combo_pack_id' => $pack->id,
                'name' => $pack->name,
                'price' => (float) $pack->price,
                'delivery_charge' => $pack->delivery_charge !== null ? (float) $pack->delivery_charge : null,
                'image' => $pack->image,
                'selected_perfumes' => $selectedPerfumes,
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
                    'price' => (float) $pack->price,
                    'quantity' => $qty,
                    'total' => (float) ($pack->price * $qty),
                ],
            ]);
        }

        return back()->with('success', "{$pack->name} added to cart!");
    }

    public function update(Request $request, $id)
    {
        $cart = session()->get('cart', []);

        if (isset($cart[$id])) {
            $qty = max(1, (int) $request->input('quantity', 1));
            if (($cart[$id]['type'] ?? 'product') === 'combo') {
                $cart[$id]['quantity'] = min($qty, 99);
                session()->put('cart', $cart);
            } else {
                $product = Product::find($id);
                if ($product) {
                    $cart[$id]['quantity'] = min($qty, $product->stock);
                    session()->put('cart', $cart);
                }
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true]);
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
