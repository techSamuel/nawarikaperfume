<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    use \App\Traits\VisitorDetectionTrait;

    public function index()
    {
        $cart = session()->get('cart', []);
        if (empty($cart)) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $resolved = CartService::resolveCartItems($cart);
        $cartItems = $resolved['items'];
        $subtotal = $resolved['subtotal'];

        $shipping = $subtotal > 0 ? CartService::calculateShipping($cart, $subtotal) : 0;
        $total = $subtotal + $shipping;
        $user = auth()->user();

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

        return view('checkout', compact('cartItems', 'subtotal', 'shipping', 'total', 'user', 'eventId'));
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

        return view('partials.checkout_sidebar', compact('cartItems', 'subtotal', 'shipping', 'total', 'eventId'));
    }

    public function store(Request $request)
    {
        // Normalize phone number by stripping spaces, dashes, brackets, etc.
        $rawPhone = preg_replace('/[^0-9]/', '', (string) $request->phone);
        if (str_starts_with($rawPhone, '8801') && strlen($rawPhone) > 11) {
            $rawPhone = substr($rawPhone, 2);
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

            \App\Jobs\SendFacebookCapiEvent::send(
                'OrderSubmitted',
                [
                    'value' => (float) $order->total,
                    'currency' => 'BDT',
                    'content_ids' => array_column($submittedContents, 'id'),
                    'contents' => $submittedContents,
                    'content_type' => 'product',
                    'num_items' => collect($orderItems)->sum('quantity'),
                    'order_id' => $order->order_number,
                ],
                [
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
                ],
                $order->order_number,
                time()
            );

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
