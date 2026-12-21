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

        $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
        $total = $subtotal + $shipping;
        $user = auth()->user();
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

        return view('checkout', compact('cartItems', 'subtotal', 'shipping', 'total', 'user', 'eventId', 'freeDeliveryThreshold'));
    }

    public function sidebar(Request $request)
    {
        $cart = session()->get('cart', []);

        $resolved = CartService::resolveCartItems($cart);
        $cartItems = $resolved['items'];
        $subtotal = $resolved['subtotal'];

        $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
        $total = $subtotal + $shipping;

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
            $candidates = Product::active()
                ->inStock()
                ->when(!empty($inCartProductIds), fn($q) => $q->whereNotIn('id', $inCartProductIds))
                ->orderByRaw('COALESCE(sale_price, price) ASC')
                ->orderByDesc('is_featured')
                ->take(20)
                ->get();

            $seenBases = $inCartBaseNames;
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

        return view('partials.checkout_sidebar', compact(
            'cartItems',
            'subtotal',
            'shipping',
            'total',
            'eventId',
            'freeDeliveryThreshold',
            'upsellProducts'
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

            foreach ($resolved['items'] as $item) {
                if ($item['type'] === 'product') {
                    $product = $item['product'];
                    if (!$product || $product->stock < $item['quantity']) {
                        DB::rollBack();
                        $name = $product ? $product->name : 'Selected item';
                        return back()->with('error', "Product '{$name}' is out of stock or insufficient quantity.");
                    }
                    $product->decrement('stock', $item['quantity']);
                }

                $subtotal += $item['total'];
                $orderItems[] = [
                    'product_id' => $item['product'] ? $item['product']->id : null,
                    'product_name' => $item['order_item_name'],
                    'price' => $item['price'],
                    'quantity' => $item['quantity'],
                ];
            }

            $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
            $total = $subtotal + $shipping;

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
            $detectedCity = \App\Jobs\SendFacebookCapiEvent::extractCityFromAddress($request->address);
            $externalId = auth()->check()
                ? 'user_' . auth()->id()
                : ($request->attributes->get('meta_ext_id') ?? $request->cookie('_ext_id'));
            $clientIp = \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip();

            $order = Order::create([
                'user_id' => auth()->id(),
                'order_number' => Order::generateOrderNumber(),
                'name' => $request->name,
                'email' => $userEmail,
                'phone' => $cleanedPhone,
                'address' => $request->address,
                'city' => $detectedCity,
                'state' => null,
                'zip' => null,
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
            ]);

            foreach ($orderItems as $item) {
                $order->items()->create($item);
            }

            DB::commit();
            session()->forget('cart');

            // Automatically run courier fraud/risk check before emailing admin (graceful fallback on error)
            if (\App\Models\Setting::get('fraud_check_auto_on_order', '1') === '1') {
                try {
                    $fraudResult = app(\App\Services\CourierFraudCheckService::class)->checkOrder($order, 6);
                    if (empty($fraudResult['db_error'])) {
                        $order = $order->fresh(['items', 'user']);
                    } else {
                        $order->loadMissing(['items', 'user']);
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
                    'address' => $order->address,
                ])
            );
            session(['meta_customer_data' => $matchPayload]);
            cookie()->queue(cookie('_meta_ud', json_encode($matchPayload), 60 * 24 * 180, '/', null, $request->isSecure(), true, false, 'Lax'));

            // Send server-side OrderSubmitted event matching browser Pixel eventID for high EMQ & deduplication
            $submittedContents = collect($orderItems)->map(fn($item, $idx) => [
                'id' => $item['product_id'] ? (string) $item['product_id'] : ('custom_combo_' . ($idx + 1)),
                'quantity' => (int) $item['quantity'],
                'item_price' => (float) $item['price'],
            ])->values()->toArray();

            $capiCustomData = [
                'value' => (float) $order->total,
                'currency' => 'BDT',
                'content_ids' => array_column($submittedContents, 'id'),
                'contents' => $submittedContents,
                'content_type' => 'product',
                'num_items' => collect($orderItems)->sum('quantity'),
                'order_id' => $order->order_number,
            ];
            $capiUserData = [
                'phone' => $order->phone,
                'email' => $order->email,
                'name' => $order->name,
                'city' => $order->city,
                'address' => $order->address,
                'external_id' => $externalId,
                'ip_address' => $order->ip_address,
                'user_agent' => $order->user_agent,
                'fbp' => $order->fbp,
                'fbc' => $order->fbc,
                'event_source_url' => route('order.confirmation', $order->order_number),
            ];

            \App\Jobs\SendFacebookCapiEvent::send(
                'OrderSubmitted',
                $capiCustomData,
                $capiUserData,
                $order->order_number,
                time()
            );

            // Smart fraud-aware Purchase trigger so Meta Ads exits Learning Limited without rewarding fake high-risk orders
            $purchaseMode = Setting::get('meta_purchase_trigger_mode', 'confirm_only');
            $isHighRisk = strtolower((string) $order->fraud_risk_level) === 'high';
            $shouldFirePurchaseNow = ($purchaseMode === 'all_checkout')
                || ($purchaseMode === 'smart_checkout' && !$isHighRisk);

            if ($shouldFirePurchaseNow && !$order->capi_purchase_sent_at) {
                \App\Jobs\SendFacebookCapiEvent::send(
                    'Purchase',
                    $capiCustomData,
                    $capiUserData,
                    $order->order_number,
                    time()
                );
                $order->update(['capi_purchase_sent_at' => now()]);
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

        return view('order-confirmation', compact('order'));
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

        return response()->json([
            'success' => true,
            'match' => $merged,
        ])->withCookie($cookie);
    }
}
