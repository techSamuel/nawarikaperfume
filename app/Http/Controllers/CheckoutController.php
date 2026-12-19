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
            'num_items' => (int) count($cartItems),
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
                'num_items' => (int) count($cartItems),
            ], [], $eventId);
        }

        return view('partials.checkout_sidebar', compact('cartItems', 'subtotal', 'shipping', 'total', 'eventId'));
    }

    public function store(Request $request)
    {
        // Normalize phone number by stripping spaces, dashes, brackets, etc.
        $rawPhone = preg_replace('/[^0-9]/', '', (string)$request->phone);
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

            $order = Order::create([
                'user_id' => auth()->id(),
                'order_number' => Order::generateOrderNumber(),
                'name' => $request->name,
                'email' => $userEmail,
                'phone' => $cleanedPhone,
                'address' => $request->address,
                'city' => null,
                'state' => null,
                'zip' => null,
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'total' => $total,
                'status' => 'pending',
                'payment_method' => 'cod',
                'notes' => $request->notes,
                'ip_address' => $request->ip(),
                'user_agent' => substr($userAgent, 0, 500),
                'device_type' => $this->detectDevice($userAgent),
                'browser' => $this->detectBrowser($userAgent),
                'platform' => $this->detectPlatform($userAgent),
                'timezone' => $timezone,
                'country' => $this->detectCountry($request),
                'fbp' => $fbp,
                'fbc' => $fbc,
            ]);

            foreach ($orderItems as $item) {
                $order->items()->create($item);
            }

            DB::commit();
            session()->forget('cart');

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
}
