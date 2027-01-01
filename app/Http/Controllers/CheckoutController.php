<?php

namespace App\Http\Controllers;

use App\Models\AbandonedCheckout;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\VisitorLog;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckoutController extends Controller
{
    use \App\Traits\VisitorDetectionTrait;

    public function index(Request $request)
    {
        $cart = session()->get('cart', []);
        if (empty($cart)) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        VisitorLog::promoteFunnelStage(
            'initiate_checkout',
            $request->hasSession() ? $request->session()->getId() : null,
            \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip()
        );

        $resolved = CartService::resolveCartItems($cart);
        $cartItems = $resolved['items'];
        $subtotal = $resolved['subtotal'];

        $couponData = CartService::resolveAppliedCoupon($subtotal);
        $couponCode = $couponData['code'];
        $discount = (float) $couponData['discount'];

        $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
        $total = max(0, $subtotal - $discount) + $shipping;
        $user = auth()->user();
        $bdDistricts = CartService::bdDistricts();
        $rawThreshold = Setting::get('free_delivery_threshold');
        $freeDeliveryThreshold = ($rawThreshold !== null && $rawThreshold !== '' && (float) $rawThreshold > 0)
            ? (float) $rawThreshold
            : null;

        // Unique event ID for 1-to-1 Pixel & CAPI deduplication
        $eventId = 'ic_' . uniqid() . '_' . bin2hex(random_bytes(4));

        $contents = [];
        $contentIds = [];
        foreach ($cartItems as $ci) {
            $contents[] = [
                'id' => $ci['capi_id'],
                'quantity' => (int) $ci['quantity'],
                'item_price' => (float) $ci['price'],
            ];
            $contentIds[] = $ci['capi_id'];
        }

        \App\Jobs\SendFacebookCapiEvent::send('InitiateCheckout', [
            'value' => (float) $total,
            'currency' => 'BDT',
            'content_ids' => array_values($contentIds),
            'contents' => $contents,
            'content_type' => 'product',
            'num_items' => (int) array_sum(array_column($cartItems, 'quantity')),
        ], [], $eventId);

        return view('checkout', compact('cartItems', 'subtotal', 'shipping', 'discount', 'couponCode', 'total', 'user', 'eventId', 'freeDeliveryThreshold', 'bdDistricts'));
    }

    public function sidebar(Request $request)
    {
        $cart = session()->get('cart', []);

        $resolved = CartService::resolveCartItems($cart);
        $cartItems = $resolved['items'];
        $subtotal = $resolved['subtotal'];

        $couponData = CartService::resolveAppliedCoupon($subtotal);
        $couponCode = $couponData['code'];
        $discount = (float) $couponData['discount'];

        $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
        $total = max(0, $subtotal - $discount) + $shipping;
        $bdDistricts = CartService::bdDistricts();

        $eventId = null;
        $isRefresh = $request->boolean('refresh');

        // Only fire InitiateCheckout on genuine checkout opening, not on quantity +/- adjustments
        if (count($cartItems) > 0 && !$isRefresh) {
            VisitorLog::promoteFunnelStage(
                'initiate_checkout',
                $request->hasSession() ? $request->session()->getId() : null,
                \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip()
            );

            $eventId = 'ic_' . uniqid() . '_' . bin2hex(random_bytes(4));

            $contents = [];
            $contentIds = [];
            foreach ($cartItems as $ci) {
                $contents[] = [
                    'id' => $ci['capi_id'],
                    'quantity' => (int) $ci['quantity'],
                    'item_price' => (float) $ci['price'],
                ];
                $contentIds[] = $ci['capi_id'];
            }

            \App\Jobs\SendFacebookCapiEvent::send('InitiateCheckout', [
                'value' => (float) $total,
                'currency' => 'BDT',
                'content_ids' => array_values($contentIds),
                'contents' => $contents,
                'content_type' => 'product',
                'num_items' => (int) array_sum(array_column($cartItems, 'quantity')),
            ], [], $eventId);
        }

        $freeDeliveryThreshold = Setting::get('free_delivery_threshold');
        $freeDeliveryThreshold = ($freeDeliveryThreshold !== null && $freeDeliveryThreshold !== '')
            ? (float) $freeDeliveryThreshold
            : null;

        // Pick up to 2 affordable complementary upsell items (different scents, no duplicate names)
        $inCartProductIds = collect($cartItems)
            ->map(fn($ci) => $ci['product']?->id)
            ->filter()
            ->values()
            ->all();

        $inCartBaseNames = collect($cartItems)
            ->map(function ($ci) {
                $stored = trim((string) ($ci['product']?->perfume_name ?? ''));
                if ($stored !== '') {
                    return mb_strtolower($stored);
                }
                $n = trim((string) ($ci['name'] ?? ''));
                return mb_strtolower(trim(preg_replace('/\s*[-–—(]?\s*\d+\s*ml\s*\)?$/iu', '', $n)));
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $upsellProducts = collect();
        if (count($cartItems) > 0) {
            // Tier 1 + Tier 2 Hybrid Behavioral Cart-Aware Upsells (failsafe fallback below)
            $upsellProducts = app(\App\Services\BehavioralRecommendationService::class)
                ->recommendCheckoutUpsells($cartItems, request(), 2);

            if ($upsellProducts->count() < 2) {
                $alreadyPickedIds = array_merge($inCartProductIds, $upsellProducts->pluck('id')->all());
                $candidates = Product::active()
                    ->inStock()
                    ->when(!empty($alreadyPickedIds), fn($q) => $q->whereNotIn('id', $alreadyPickedIds))
                    ->orderByRaw('COALESCE(sale_price, price) ASC')
                    ->orderByDesc('is_featured')
                    ->take(20)
                    ->get();

                $seenBases = array_merge(
                    $inCartBaseNames,
                    $upsellProducts->map(fn($p) => mb_strtolower(trim((string) ($p->perfume_name ?: $p->name))))->all()
                );
                foreach ($candidates as $cand) {
                    $candBase = trim((string) ($cand->perfume_name ?? '')) !== ''
                        ? mb_strtolower(trim((string) $cand->perfume_name))
                        : mb_strtolower(trim(preg_replace('/\s*[-–—(]?\s*\d+\s*ml\s*\)?$/iu', '', trim((string) $cand->name))));
                    if ($candBase !== '' && in_array($candBase, $seenBases, true)) {
                        continue;
                    }
                    if ($candBase !== '') {
                        $seenBases[] = $candBase;
                    }
                    $upsellProducts->push($cand);
                    if ($upsellProducts->count() >= 2) {
                        break;
                    }
                }
            }
        }

        return view('partials.checkout_sidebar', compact(
            'cartItems',
            'subtotal',
            'shipping',
            'discount',
            'couponCode',
            'total',
            'eventId',
            'freeDeliveryThreshold',
            'upsellProducts',
            'bdDistricts'
        ));
    }

    public function store(Request $request)
    {
        // Convert Bengali digits and normalize BD phone formats (00880/880/10-digit)
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $rawPhone = preg_replace('/[^0-9]/', '', str_replace($bn, $en, (string) $request->phone));
        if (str_starts_with($rawPhone, '008801') && strlen($rawPhone) === 15) {
            $rawPhone = substr($rawPhone, 4);
        } elseif (str_starts_with($rawPhone, '8801') && strlen($rawPhone) === 13) {
            $rawPhone = substr($rawPhone, 2);
        } elseif (str_starts_with($rawPhone, '1') && strlen($rawPhone) === 10) {
            $rawPhone = '0' . $rawPhone;
        }
        $request->merge(['phone' => $rawPhone]);

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|min:10|max:15',
            'city' => 'nullable|string|max:100',
            'address' => 'required|string|max:500',
        ]);

        $cleanedPhone = $rawPhone;

        $cart = session()->get('cart', []);
        if (empty($cart)) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        try {
            DB::beginTransaction();

            $resolved = CartService::resolveCartItems($cart);
            if (empty($resolved['items'])) {
                DB::rollBack();
                return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
            }

            $subtotal = 0;
            $orderItems = [];
            $hasBottleTypeCol = Schema::hasColumn('order_items', 'bottle_type');
            $hasShareUrlCol = Schema::hasColumn('order_items', 'share_url');

            // Aggregate requested stock per product_id across regular products & offer component products
            $requestedByProduct = [];
            $productModelsForStock = [];
            foreach ($resolved['items'] as $item) {
                if ($item['type'] === 'product' && $item['product']) {
                    $pid = (int) $item['product']->id;
                    $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0) + (int) $item['quantity'];
                    $productModelsForStock[$pid] = $item['product'];
                } elseif ($item['type'] === 'offer' && !empty($item['offer_included_items'])) {
                    foreach ($item['offer_included_items'] as $inc) {
                        $pid = (int) ($inc['product_id'] ?? 0);
                        $incQty = max(1, (int) ($inc['qty'] ?? 1)) * (int) $item['quantity'];
                        if ($pid > 0) {
                            $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0) + $incQty;
                        }
                    }
                }
            }
            $missingStockPids = array_diff(array_keys($requestedByProduct), array_keys($productModelsForStock));
            if (!empty($missingStockPids)) {
                foreach (Product::whereIn('id', $missingStockPids)->get() as $mp) {
                    $productModelsForStock[$mp->id] = $mp;
                }
            }

            foreach ($requestedByProduct as $pid => $totalNeeded) {
                $stockProd = $productModelsForStock[$pid] ?? null;
                if (!$stockProd || (int) $stockProd->stock < $totalNeeded) {
                    DB::rollBack();
                    $name = $stockProd ? $stockProd->name : 'Selected item';
                    return back()->with('error', "Product '{$name}' is out of stock or insufficient quantity.");
                }
                $stockProd->decrement('stock', $totalNeeded);
            }

            foreach ($resolved['items'] as $item) {
                $subtotal += $item['total'];
                $row = [
                    'product_id' => $item['product'] ? $item['product']->id : null,
                    'product_name' => $item['order_item_name'],
                    'price' => $item['price'],
                    'quantity' => $item['quantity'],
                ];
                if ($hasBottleTypeCol) {
                    $row['bottle_type'] = $item['bottle_type'] ?? null;
                }
                if ($hasShareUrlCol) {
                    $row['share_url'] = $item['share_url'] ?? ($item['url'] ?? null);
                }
                $orderItems[] = $row;
            }

            $couponData = CartService::resolveAppliedCoupon($subtotal);
            $appliedCoupon = $couponData['coupon'];
            $couponCode = $couponData['code'];
            $discount = (float) $couponData['discount'];

            $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
            $total = max(0, $subtotal - $discount) + $shipping;

            $userAgent = $request->header('User-Agent', '');
            $timezone = $request->header('X-Timezone') ?? $request->cookie('visitor_tz') ?? 'Asia/Dhaka';

            // Capture Meta Pixel Browser ID (_fbp) and Click ID (_fbc)
            $fbp = $request->input('fbp') ?? $request->cookie('_fbp') ?? session('fbp');
            $fbc = $request->input('fbc') ?? $request->cookie('_fbc') ?? session('fbc');
            if (!$fbc && ($request->input('fbclid') ?? $request->query('fbclid') ?? session('fbclid'))) {
                $fbclid = $request->input('fbclid') ?? $request->query('fbclid') ?? session('fbclid');
                $fbc = 'fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . trim($fbclid);
                session(['fbc' => $fbc]);
            }

            $userEmail = auth()->user()?->email ?? $request->email ?? null;
            $submittedCity = trim((string) $request->input('city', ''));
            $detectedCity = $submittedCity !== ''
                ? $submittedCity
                : \App\Jobs\SendFacebookCapiEvent::extractCityFromAddress($request->address);
            $detectedState = \App\Jobs\SendFacebookCapiEvent::deriveDivisionFromCity($detectedCity);
            $detectedZip = \App\Jobs\SendFacebookCapiEvent::extractZipFromAddress($request->address);
            $externalId = auth()->check()
                ? 'user_' . auth()->id()
                : ($request->attributes->get('meta_ext_id') ?? $request->cookie('_ext_id'));
            $clientIp = \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip();

            $orderCreateData = [
                'user_id' => auth()->id(),
                'order_number' => Order::generateOrderNumber(),
                'name' => $request->name,
                'email' => $userEmail,
                'phone' => $cleanedPhone,
                'address' => $request->address,
                'city' => $detectedCity,
                'state' => $detectedState,
                'zip' => $detectedZip,
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'total' => $total,
                'status' => 'pending',
                'payment_method' => 'cod',
                'notes' => $request->notes,
                'ip_address' => $clientIp,
                'user_agent' => substr($userAgent, 0, 500),
                'device_type' => $this->detectDevice($userAgent),
                'browser' => $this->detectBrowser($userAgent),
                'platform' => $this->detectPlatform($userAgent),
                'timezone' => $timezone,
                'country' => $this->detectCountry($request),
                'fbp' => $fbp,
                'fbc' => $fbc,
                'external_id' => $externalId,
            ];
            if (Schema::hasColumn('orders', 'coupon_code')) {
                $orderCreateData['coupon_code'] = $couponCode;
                $orderCreateData['discount'] = $discount;
            }

            $order = Order::create($orderCreateData);

            if ($appliedCoupon) {
                $appliedCoupon->increment('used_count');
            }

            foreach ($orderItems as $item) {
                $order->items()->create($item);
            }

            DB::commit();
            session()->forget(['cart', 'meta_add_payment_info_sig', 'applied_coupon_code']);
            session()->put('recent_order_upsell_' . $order->order_number, true);

            // Automatically run courier fraud/risk check before emailing admin (graceful fallback on error)
            if (\App\Models\Setting::get('fraud_check_auto_on_order', '1') === '1') {
                try {
                    $fraudResult = app(\App\Services\CourierFraudCheckService::class)->checkOrder($order, 6);
                    if (empty($fraudResult['db_error'])) {
                        $order = $order->fresh(['items.product.category', 'user']);
                    } else {
                        $order->loadMissing(['items.product.category', 'user']);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Auto fraud check failed at checkout: ' . $e->getMessage());
                }
            }

            // Persist hashed customer match keys in session AND 180-day encrypted _meta_ud cookie
            $matchPayload = array_merge(
                \App\Jobs\SendFacebookCapiEvent::getCookieCustomerData(),
                (array) session('meta_customer_data', []),
                \App\Jobs\SendFacebookCapiEvent::buildHashedCustomerData([
                    'email' => $order->email,
                    'phone' => $order->phone,
                    'name' => $order->name,
                    'city' => $detectedCity,
                    'state' => $detectedState,
                    'zip' => $detectedZip,
                    'address' => $order->address,
                ])
            );
            session(['meta_customer_data' => $matchPayload]);
            cookie()->queue(cookie('_meta_ud', json_encode($matchPayload), 60 * 24 * 180, '/', null, $request->isSecure(), true, false, 'Lax'));

            // Build unified high-EMQ Meta CAPI payload (matches Facebook Catalog IDs & full customer hashes)
            $orderCapi = \App\Jobs\SendFacebookCapiEvent::buildOrderPayload($order, [], false, true);

            // Send server-side OrderSubmitted event matching browser Pixel eventID for deduplication
            \App\Jobs\SendFacebookCapiEvent::send(
                'OrderSubmitted',
                $orderCapi['custom_data'],
                $orderCapi['user_data'],
                $order->order_number,
                time()
            );

            // Smart fraud-aware Purchase trigger so Meta Ads exits Learning Limited without rewarding fake high-risk orders
            $purchaseMode = Setting::get('meta_purchase_trigger_mode', 'confirm_only');
            $isHighRisk = strtolower((string) $order->fraud_risk_level) === 'high';
            $shouldFirePurchaseNow = ($purchaseMode === 'all_checkout')
                || ($purchaseMode === 'smart_checkout' && !$isHighRisk);

            if ($shouldFirePurchaseNow && !$order->capi_purchase_sent_at) {
                $sentOk = \App\Jobs\SendFacebookCapiEvent::sendReliable(
                    'Purchase',
                    $orderCapi['custom_data'],
                    $orderCapi['user_data'],
                    $order->order_number,
                    time()
                );
                if ($sentOk) {
                    $order->update(['capi_purchase_sent_at' => now()]);
                }
            }

            // Promote visitor log funnel stage & mark any abandoned checkout lead as recovered
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;
            VisitorLog::promoteFunnelStage('purchased', $sessionId, $clientIp);
            if (Schema::hasTable('abandoned_checkouts')) {
                AbandonedCheckout::whereIn('status', ['pending', 'contacted'])
                    ->where(function ($q) use ($sessionId, $cleanedPhone) {
                        if ($sessionId) {
                            $q->where('session_id', $sessionId);
                        }
                        if ($cleanedPhone !== '') {
                            $q->orWhere('phone', $cleanedPhone);
                        }
                    })
                    ->update([
                        'status' => 'recovered',
                        'recovered_order_id' => $order->id,
                    ]);
            }

            // Dispatch Email Notifications (Admin alert + Customer confirmation)
            $mailService = app(\App\Services\MailConfigService::class);
            $mailService->sendAdminNewOrderNotification($order);
            $mailService->sendCustomerNewOrderNotification($order);

            return redirect()->route('order.confirmation', $order->order_number)
                ->with('success', 'Order placed successfully!');

        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Order checkout exception: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->with('error', 'Something went wrong: ' . $e->getMessage());
        }
    }

    public function confirmation($orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->with('items')->firstOrFail();

        if (auth()->check() && $order->user_id !== auth()->id() && !auth()->user()->isAdmin()) {
            abort(403);
        }

        $postUpsellProducts = collect();
        if (
            session('recent_order_upsell_' . $order->order_number)
            && $order->status === 'pending'
            && empty($order->courier_consignment_id)
        ) {
            $orderedProductIds = $order->items->pluck('product_id')->filter()->values()->all();
            $postUpsellProducts = Product::active()
                ->inStock()
                ->when(!empty($orderedProductIds), fn($q) => $q->whereNotIn('id', $orderedProductIds))
                ->orderByRaw('COALESCE(sale_price, price) ASC')
                ->orderByDesc('is_featured')
                ->take(2)
                ->get();
        }

        return view('order-confirmation', compact('order', 'postUpsellProducts'));
    }

    /**
     * One-click post-checkout upsell: add a pocket scent to a just-placed pending order with ৳0 extra shipping.
     */
    public function addPostOrderUpsell(Request $request, string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->with('items')->firstOrFail();

        if (!session('recent_order_upsell_' . $order->order_number)) {
            abort(403, 'This one-time offer is only available immediately after placing your order.');
        }

        if ($order->status !== 'pending' || !empty($order->courier_consignment_id)) {
            return redirect()->route('order.confirmation', $order->order_number)
                ->with('error', 'This order is already being processed and can no longer be modified.');
        }

        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'bottle_type' => 'nullable|string|max:20',
        ]);

        try {
            $addedName = '';
            $addedProduct = null;
            $addedItem = null;
            $addedPrice = 0.0;
            DB::transaction(function () use ($order, $validated, &$addedName, &$addedProduct, &$addedItem, &$addedPrice) {
                $product = Product::with('category')->where('id', $validated['product_id'])->lockForUpdate()->firstOrFail();
                if (!$product->is_active || $product->stock < 1) {
                    throw new \RuntimeException('Sorry, this item is currently out of stock.');
                }

                $product->decrement('stock', 1);
                $price = (float) $product->display_price;
                $addedName = $product->name;
                $addedProduct = $product;
                $addedPrice = $price;

                $upsellBottleType = CartService::normalizeProductBottleType($validated['bottle_type'] ?? null, $product);
                $upsellItemData = [
                    'product_id' => $product->id,
                    'product_name' => CartService::formatOrderItemName($product->name, $upsellBottleType) . ' (Post-Order Add-on)',
                    'price' => $price,
                    'quantity' => 1,
                ];
                if (Schema::hasColumn('order_items', 'bottle_type')) {
                    $upsellItemData['bottle_type'] = $upsellBottleType;
                }

                $addedItem = $order->items()->create($upsellItemData);

                $order->update([
                    'subtotal' => round((float) $order->subtotal + $price, 2),
                    'total' => round((float) $order->total + $price, 2),
                ]);
            });

            // If initial Purchase already fired to Meta, send incremental Purchase for the upsell add-on
            if ($addedProduct && $addedItem && $order->capi_purchase_sent_at) {
                $upsellEventId = $order->order_number . '_upsell_' . $addedItem->id;
                $orderMeta = \App\Jobs\SendFacebookCapiEvent::buildOrderPayload($order->fresh('items.product.category'), [], false, true);
                $upsellCustomData = array_filter([
                    'value' => $addedPrice,
                    'currency' => 'BDT',
                    'content_ids' => [(string) $addedProduct->id],
                    'contents' => [[
                        'id' => (string) $addedProduct->id,
                        'quantity' => 1,
                        'item_price' => $addedPrice,
                    ]],
                    'content_type' => 'product',
                    'content_name' => $addedProduct->name,
                    'content_category' => $addedProduct->category?->name,
                    'num_items' => 1,
                    'order_id' => $order->order_number,
                    'delivery_category' => 'home_delivery',
                ], fn($v) => $v !== null && $v !== '');

                \App\Jobs\SendFacebookCapiEvent::sendReliable(
                    'Purchase',
                    $upsellCustomData,
                    $orderMeta['user_data'],
                    $upsellEventId,
                    time()
                );

                session()->flash('post_upsell_purchase', [
                    'event_id' => $upsellEventId,
                    'product_id' => (string) $addedProduct->id,
                    'product_name' => $addedProduct->name,
                    'category' => $addedProduct->category?->name,
                    'value' => $addedPrice,
                    'order_id' => $order->order_number,
                ]);
            }

            return redirect()->route('order.confirmation', $order->order_number)
                ->with('success', "Added {$addedName} to Order #{$order->order_number} with ৳0 extra delivery!");
        } catch (\Throwable $e) {
            return redirect()->route('order.confirmation', $order->order_number)
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Progressively hash and persist customer match keys typed during checkout
     * to maximize Meta Pixel & CAPI Event Match Quality even before order submission.
     */
    public function captureMetaMatch(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
        ]);

        // Also capture/update Abandoned Checkout lead when phone (10+ digits) or name+address is entered with an active cart
        try {
            $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
            $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
            $cleanPhone = preg_replace('/[^0-9]/', '', str_replace($bn, $en, (string) ($validated['phone'] ?? '')));
            if (str_starts_with($cleanPhone, '008801') && strlen($cleanPhone) === 15) {
                $cleanPhone = substr($cleanPhone, 4);
            } elseif (str_starts_with($cleanPhone, '8801') && strlen($cleanPhone) === 13) {
                $cleanPhone = substr($cleanPhone, 2);
            } elseif (str_starts_with($cleanPhone, '1') && strlen($cleanPhone) === 10) {
                $cleanPhone = '0' . $cleanPhone;
            }

            $cart = session()->get('cart', []);
            if (Schema::hasTable('abandoned_checkouts') && strlen($cleanPhone) >= 10 && !empty($cart)) {
                $resolved = CartService::resolveCartItems($cart);
                $subtotal = (float) ($resolved['subtotal'] ?? 0);
                $shipping = $subtotal > 0 ? (float) CartService::calculateShipping($cart, $subtotal) : 0;
                $sessionId = $request->hasSession() ? $request->session()->getId() : null;
                $clientIp = \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip();

                $compactItems = array_map(fn($ci) => [
                    'name' => $ci['order_item_name'] ?? $ci['name'],
                    'quantity' => (int) ($ci['quantity'] ?? 1),
                    'price' => (float) ($ci['price'] ?? 0),
                ], $resolved['items']);

                $existingLead = AbandonedCheckout::whereIn('status', ['pending', 'contacted'])
                    ->where(function ($q) use ($sessionId, $cleanPhone) {
                        if ($sessionId) {
                            $q->where('session_id', $sessionId);
                        }
                        $q->orWhere('phone', $cleanPhone);
                    })
                    ->latest('id')
                    ->first();

                $leadData = [
                    'session_id' => $sessionId,
                    'ip_address' => $clientIp,
                    'name' => !empty($validated['name']) ? trim($validated['name']) : ($existingLead->name ?? null),
                    'phone' => $cleanPhone,
                    'address' => !empty($validated['address']) ? trim($validated['address']) : ($existingLead->address ?? null),
                    'cart_items' => $compactItems,
                    'cart_total' => $subtotal + $shipping,
                    'item_count' => (int) ($resolved['count'] ?? count($compactItems)),
                    'traffic_source' => session('visitor_traffic_source', 'Direct'),
                    'last_product_url' => substr((string) ($request->headers->get('referer') ?? ''), 0, 255) ?: null,
                    'last_activity_at' => now(),
                ];

                if ($existingLead) {
                    $existingLead->update($leadData);
                } else {
                    AbandonedCheckout::create(array_merge($leadData, ['status' => 'pending']));
                }

                VisitorLog::promoteFunnelStage('abandoned_lead', $sessionId, $clientIp);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Abandoned checkout lead capture warning: ' . $e->getMessage());
        }

        $newHashes = \App\Jobs\SendFacebookCapiEvent::buildHashedCustomerData($validated);
        $merged = array_merge(
            \App\Jobs\SendFacebookCapiEvent::getCookieCustomerData(),
            (array) session('meta_customer_data', []),
            $newHashes
        );

        session(['meta_customer_data' => $merged]);
        $cookie = cookie('_meta_ud', json_encode($merged), 60 * 24 * 180, '/', null, $request->isSecure(), true, false, 'Lax');

        // Fire deduplicated AddPaymentInfo (COD details completed: valid phone + delivery address + active cart)
        // Gives Meta's Purchase optimization algorithm a high-intent bottom-funnel signal with hashed PII
        $addPaymentInfoPayload = null;
        try {
            $cart = session()->get('cart', []);
            $addrLen = mb_strlen(trim((string) ($validated['address'] ?? '')));
            if (!empty($cart) && strlen($cleanPhone) >= 10 && $addrLen >= 5) {
                $resolvedForApi = CartService::resolveCartItems($cart);
                if (!empty($resolvedForApi['items'])) {
                    $apiSubtotal = (float) ($resolvedForApi['subtotal'] ?? 0);
                    $apiShipping = $apiSubtotal > 0 ? (float) CartService::calculateShipping($cart, $apiSubtotal) : 0;
                    $apiTotal = $apiSubtotal + $apiShipping;
                    $apiSignature = md5($cleanPhone . '|' . $apiTotal . '|' . count($resolvedForApi['items']));

                    if (session('meta_add_payment_info_sig') !== $apiSignature) {
                        session(['meta_add_payment_info_sig' => $apiSignature]);
                        $apiEventId = 'api_' . bin2hex(random_bytes(8));

                        $apiContents = [];
                        $apiContentIds = [];
                        foreach ($resolvedForApi['items'] as $ci) {
                            $apiContents[] = [
                                'id' => (string) $ci['capi_id'],
                                'quantity' => (int) $ci['quantity'],
                                'item_price' => (float) $ci['price'],
                            ];
                            $apiContentIds[] = (string) $ci['capi_id'];
                        }
                        $apiNumItems = (int) array_sum(array_column($resolvedForApi['items'], 'quantity'));

                        \App\Jobs\SendFacebookCapiEvent::send(
                            'AddPaymentInfo',
                            [
                                'value' => (float) $apiTotal,
                                'currency' => 'BDT',
                                'content_ids' => array_values($apiContentIds),
                                'contents' => $apiContents,
                                'content_type' => 'product',
                                'num_items' => $apiNumItems,
                            ],
                            [
                                'name' => $validated['name'] ?? null,
                                'phone' => $cleanPhone,
                                'email' => $validated['email'] ?? null,
                                'address' => $validated['address'] ?? null,
                                'event_source_url' => $request->headers->get('referer') ?? route('checkout.index'),
                            ],
                            $apiEventId
                        );

                        $addPaymentInfoPayload = [
                            'event_id' => $apiEventId,
                            'value' => (float) $apiTotal,
                            'currency' => 'BDT',
                            'content_ids' => array_values($apiContentIds),
                            'contents' => $apiContents,
                            'content_type' => 'product',
                            'num_items' => $apiNumItems,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AddPaymentInfo CAPI trigger warning: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'match' => $merged,
            'add_payment_info' => $addPaymentInfoPayload,
        ])->withCookie($cookie);
    }

    /**
     * Track deduplicated Contact CAPI event when a visitor clicks "Buy via WhatsApp / Messenger".
     */
    public function trackChatOrder(Request $request)
    {
        $validated = $request->validate([
            'channel' => 'required|in:whatsapp,messenger',
            'event_id' => 'required|string|max:80',
            'product_id' => 'nullable|string|max:40',
            'product_name' => 'nullable|string|max:250',
            'value' => 'nullable|numeric|min:0',
            'quantity' => 'nullable|integer|min:1|max:99',
        ]);

        $qty = (int) ($validated['quantity'] ?? 1);
        $total = (float) ($validated['value'] ?? 0);
        $pid = (string) ($validated['product_id'] ?? 'product');

        \App\Jobs\SendFacebookCapiEvent::send(
            'Contact',
            array_filter([
                'content_name' => $validated['product_name'] ?? 'Direct Chat Order',
                'content_ids' => [$pid],
                'contents' => [
                    [
                        'id' => $pid,
                        'quantity' => $qty,
                        'item_price' => $qty > 0 ? round($total / $qty, 2) : $total,
                    ],
                ],
                'content_type' => 'product',
                'value' => $total,
                'currency' => 'BDT',
                'contact_channel' => $validated['channel'],
            ], fn($v) => $v !== null && $v !== ''),
            [
                'event_source_url' => $request->headers->get('referer') ?? url()->previous() ?? config('app.url'),
            ],
            $validated['event_id']
        );

        return response()->json(['success' => true]);
    }
}
