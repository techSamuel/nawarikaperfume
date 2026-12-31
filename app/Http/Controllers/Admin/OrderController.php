<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderController extends Controller
{
    private function getEnabledCouriers(): array
    {
        $flags = \App\Models\Setting::whereIn('key', [
            'steadfast_enabled',
            'pathao_enabled',
            'redx_enabled',
        ])->pluck('value', 'key')->toArray();

        return [
            'steadfast' => ($flags['steadfast_enabled'] ?? '0') === '1',
            'pathao' => ($flags['pathao_enabled'] ?? '0') === '1',
            'redx' => ($flags['redx_enabled'] ?? '0') === '1',
        ];
    }

    public function index(Request $request)
    {
        $query = Order::with(['user', 'items']);

        $hasSourceCol = \Illuminate\Support\Facades\Schema::hasColumn('orders', 'order_source');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($hasSourceCol && $request->filled('source')) {
            $query->where('order_source', $request->source);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $orders = $query->latest()->paginate(15)->withQueryString();
        $statusCounts = [
            'all' => Order::count(),
            'pending' => Order::where('status', 'pending')->count(),
            'processing' => Order::where('status', 'processing')->count(),
            'confirm' => Order::where('status', 'confirm')->count(),
            'shipped' => Order::where('status', 'shipped')->count(),
            'delivered' => Order::where('status', 'delivered')->count(),
            'cancelled' => Order::where('status', 'cancelled')->count(),
        ];

        $sourceCounts = $hasSourceCol ? [
            'website' => Order::where(function ($q) {
                $q->where('order_source', 'website')->orWhereNull('order_source');
            })->count(),
            'whatsapp' => Order::where('order_source', 'whatsapp')->count(),
            'messenger' => Order::where('order_source', 'messenger')->count(),
            'phone' => Order::where('order_source', 'phone')->count(),
        ] : ['website' => $statusCounts['all'], 'whatsapp' => 0, 'messenger' => 0, 'phone' => 0];

        $enabledCouriers = $this->getEnabledCouriers();

        return view('admin.orders.index', compact('orders', 'statusCounts', 'sourceCounts', 'enabledCouriers'));
    }

    public function create(Request $request)
    {
        $products = \App\Models\Product::with('category')
            ->orderBy('sort_order', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'category_id', 'name', 'price', 'sale_price', 'delivery_charge', 'stock', 'is_active', 'image']);

        $comboPacks = \Illuminate\Support\Facades\Schema::hasTable('combo_packs')
            ? \App\Models\ComboPack::active()->ordered()->get()
            : collect();

        $settings = \App\Models\Setting::whereIn('key', [
            'global_delivery_charge',
            'fb_pixel_id',
            'capi_token',
            'capi_test_code',
            'steadfast_enabled',
        ])->pluck('value', 'key')->toArray();

        $defaultShipping = (float) ($settings['global_delivery_charge'] ?? 70);
        $capiConfigured = !empty(trim((string) ($settings['fb_pixel_id'] ?? '')))
            && !empty(trim((string) ($settings['capi_token'] ?? '')));
        $capiTestMode = !empty(trim((string) ($settings['capi_test_code'] ?? '')));
        $steadfastEnabled = ($settings['steadfast_enabled'] ?? '0') === '1';
        $defaultSource = in_array($request->query('source'), ['whatsapp', 'messenger', 'phone'], true)
            ? $request->query('source')
            : 'whatsapp';

        return view('admin.orders.create', compact(
            'products',
            'comboPacks',
            'defaultShipping',
            'capiConfigured',
            'capiTestMode',
            'steadfastEnabled',
            'defaultSource'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_source' => 'required|in:whatsapp,messenger,phone,website',
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:30',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string|max:1000',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip' => 'nullable|string|max:20',
            'status' => 'required|in:pending,processing,confirm,shipped,delivered',
            'shipping' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'capi_action_source' => 'nullable|in:chat,website,phone_call,other',
            'send_capi_purchase' => 'nullable|boolean',
            'decrement_stock' => 'nullable|boolean',
            'run_fraud_check' => 'nullable|boolean',
            'order_date' => 'nullable|date',
            'fbp' => 'nullable|string|max:255',
            'fbc' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer|exists:products,id',
            'items.*.product_name' => 'nullable|string|max:255',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.quantity' => 'required|integer|min:1|max:999',
        ]);

        // Resolve and validate items
        $productIds = collect($validated['items'])->pluck('product_id')->filter()->unique()->values()->all();
        $productsById = !empty($productIds)
            ? \App\Models\Product::whereIn('id', $productIds)->get()->keyBy('id')
            : collect();

        $resolvedItems = [];
        $subtotal = 0.0;
        foreach ($validated['items'] as $idx => $row) {
            $pid = !empty($row['product_id']) ? (int) $row['product_id'] : null;
            $product = $pid ? $productsById->get($pid) : null;
            $itemName = trim((string) ($row['product_name'] ?? ''));
            if ($itemName === '' && $product) {
                $itemName = $product->name;
            }
            if ($itemName === '') {
                return back()->withInput()->withErrors([
                    "items.{$idx}.product_name" => 'Please select a product or enter a custom item name.',
                ]);
            }
            $unitPrice = round((float) $row['price'], 2);
            $qty = max(1, (int) $row['quantity']);
            $subtotal += ($unitPrice * $qty);

            $resolvedItems[] = [
                'product' => $product,
                'product_id' => $product?->id,
                'product_name' => $itemName,
                'price' => $unitPrice,
                'quantity' => $qty,
            ];
        }

        $cleanPhone = trim(\App\Jobs\SendFacebookCapiEvent::normalizeBengaliDigits((string) $validated['phone']));
        $normPhoneDigits = \App\Jobs\SendFacebookCapiEvent::normalizePhoneDigits($cleanPhone);
        $phoneSuffix = $normPhoneDigits && strlen($normPhoneDigits) >= 10 ? substr($normPhoneDigits, -10) : null;

        $resolvedCity = trim((string) ($validated['city'] ?? '')) ?: \App\Jobs\SendFacebookCapiEvent::extractCityFromAddress($validated['address']);
        $resolvedState = trim((string) ($validated['state'] ?? '')) ?: \App\Jobs\SendFacebookCapiEvent::deriveDivisionFromCity($resolvedCity);
        $resolvedZip = trim((string) ($validated['zip'] ?? '')) ?: \App\Jobs\SendFacebookCapiEvent::extractZipFromAddress($validated['address']);

        // Auto-enrich Meta attribution from any prior Order or AbandonedCheckout sharing this phone number
        $matchedFbp = trim((string) ($validated['fbp'] ?? '')) ?: null;
        $rawFbc = trim((string) ($validated['fbc'] ?? ''));
        $matchedFbc = null;
        if ($rawFbc !== '') {
            $matchedFbc = str_starts_with($rawFbc, 'fb.')
                ? $rawFbc
                : ('fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . $rawFbc);
        }
        $matchedExternalId = null;
        $matchedIp = null;
        $matchedUa = null;
        $matchedEmail = trim((string) ($validated['email'] ?? '')) ?: null;

        if ($phoneSuffix) {
            $priorOrder = Order::where('phone', 'like', '%' . $phoneSuffix)
                ->latest('id')
                ->first();
            if ($priorOrder) {
                $matchedFbp = $matchedFbp ?: $priorOrder->fbp;
                $matchedFbc = $matchedFbc ?: $priorOrder->fbc;
                $matchedExternalId = $priorOrder->external_id;
                $matchedIp = $priorOrder->ip_address;
                $matchedUa = $priorOrder->user_agent;
                $matchedEmail = $matchedEmail ?: $priorOrder->email;
            }
        }

        $matchedAbandoned = null;
        if ($phoneSuffix && \Illuminate\Support\Facades\Schema::hasTable('abandoned_checkouts')) {
            $matchedAbandoned = \App\Models\AbandonedCheckout::where('phone', 'like', '%' . $phoneSuffix)
                ->whereIn('status', ['open', 'contacted'])
                ->latest('last_activity_at')
                ->first();
            if ($matchedAbandoned && !$matchedIp && !empty($matchedAbandoned->ip_address)) {
                $matchedIp = $matchedAbandoned->ip_address;
            }
        }

        if (!$matchedExternalId && $normPhoneDigits) {
            $matchedExternalId = 'cust_' . $normPhoneDigits;
        }

        $orderSource = $validated['order_source'];
        $defaultActionSource = match ($orderSource) {
            'whatsapp', 'messenger' => 'chat',
            'phone' => 'phone_call',
            default => 'website',
        };
        $capiActionSource = !empty($validated['capi_action_source'])
            ? $validated['capi_action_source']
            : $defaultActionSource;

        $shipping = round((float) $validated['shipping'], 2);
        $total = round($subtotal + $shipping, 2);
        $orderTime = !empty($validated['order_date'])
            ? \Carbon\Carbon::parse($validated['order_date'], config('app.timezone', 'Asia/Dhaka'))
            : now();

        $hasSourceCol = \Illuminate\Support\Facades\Schema::hasColumn('orders', 'order_source');
        $hasActionSourceCol = \Illuminate\Support\Facades\Schema::hasColumn('orders', 'capi_action_source');

        $orderData = [
            'order_number' => Order::generateOrderNumber(),
            'name' => trim($validated['name']),
            'email' => $matchedEmail,
            'phone' => $cleanPhone,
            'address' => trim($validated['address']),
            'city' => $resolvedCity ? ucfirst($resolvedCity) : null,
            'state' => $resolvedState ? ucfirst($resolvedState) : null,
            'zip' => $resolvedZip,
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'total' => $total,
            'status' => $validated['status'],
            'payment_method' => 'cod',
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'ip_address' => $matchedIp,
            'user_agent' => $matchedUa,
            'country' => 'Bangladesh',
            'timezone' => config('app.timezone', 'Asia/Dhaka'),
            'fbp' => $matchedFbp,
            'fbc' => $matchedFbc,
            'external_id' => $matchedExternalId,
        ];
        if ($hasSourceCol) {
            $orderData['order_source'] = $orderSource;
        }
        if ($hasActionSourceCol) {
            $orderData['capi_action_source'] = $capiActionSource;
        }

        $decrementStock = $request->boolean('decrement_stock', true);

        $order = \Illuminate\Support\Facades\DB::transaction(function () use ($orderData, $resolvedItems, $decrementStock, $orderTime) {
            $created = Order::create($orderData);
            if ($orderTime->lt(now()->subMinute())) {
                $created->created_at = $orderTime;
                $created->saveQuietly();
            }

            foreach ($resolvedItems as $item) {
                $created->items()->create([
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'price' => $item['price'],
                    'quantity' => $item['quantity'],
                ]);

                if ($decrementStock && $item['product'] && $item['product']->stock > 0) {
                    $deduct = min((int) $item['product']->stock, (int) $item['quantity']);
                    if ($deduct > 0) {
                        $item['product']->decrement('stock', $deduct);
                    }
                }
            }

            return $created;
        });

        // Mark any matching abandoned checkout as recovered
        if ($matchedAbandoned) {
            try {
                $matchedAbandoned->update([
                    'status' => 'recovered',
                    'recovered_order_id' => $order->id,
                ]);
            } catch (\Throwable $e) {
                // Non-blocking
            }
        }

        // Optional Steadfast / Store fraud risk check
        if ($request->boolean('run_fraud_check')) {
            try {
                app(\App\Services\CourierFraudCheckService::class)->checkOrder($order, 8);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::debug('Manual order fraud check skipped: ' . $e->getMessage());
            }
        }

        // Send Meta CAPI Purchase event if enabled
        $sourceLabel = $order->order_source_label;
        $flashMessages = ["{$sourceLabel} Order #{$order->order_number} created (৳" . number_format($order->total, 2) . ")."];
        $flashType = 'success';

        if ($request->boolean('send_capi_purchase', true)) {
            // Meta CAPI accepts event_time up to 7 days in the past (and never in the future)
            $eventTs = $orderTime->timestamp;
            $nowTs = time();
            if ($eventTs > $nowTs || $eventTs < ($nowTs - 6 * 86400)) {
                $eventTs = $nowTs;
            }

            $capiRes = $this->handleCapiPurchaseWithDetails($order->fresh('items.product.category'), true, $eventTs);
            if ($capiRes['ok']) {
                $sigList = !empty($capiRes['signals']) ? ' (' . count($capiRes['signals']) . ' match signals: ' . implode(', ', $capiRes['signals']) . ')' : '';
                $flashMessages[] = "Meta CAPI Purchase sent via action_source={$capiRes['action_source']}{$sigList}.";
            } else {
                $flashType = 'warning';
                $flashMessages[] = 'Meta CAPI Purchase failed: ' . ($capiRes['error'] ?: 'Check Pixel ID & CAPI Token in Settings → Tracking & API.') . ' You can retry from this order page.';
            }
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with($flashType, implode(' ', $flashMessages));
    }

    public function show(Order $order)
    {
        $enabledCouriers = $this->getEnabledCouriers();

        // Auto-refresh stale live courier status when admin opens an active booked order
        if (
            !empty($order->courier_consignment_id)
            && !empty($order->courier_provider)
            && !in_array($order->status, ['delivered', 'cancelled'], true)
            && !empty($enabledCouriers[$order->courier_provider])
            && ($order->courier_status_updated_at === null || $order->courier_status_updated_at->lte(now()->subMinutes(2)))
        ) {
            try {
                $syncRes = match ($order->courier_provider) {
                    'steadfast' => app(\App\Services\SteadfastService::class)->syncOrderStatus($order, true),
                    'pathao' => app(\App\Services\PathaoService::class)->syncOrderStatus($order),
                    default => ['success' => false],
                };
                if (!empty($syncRes['success'])) {
                    $this->applyMappedCourierStatus($order->fresh(), $syncRes['mapped_status'] ?? null);
                    $order = $order->fresh();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::debug('Auto courier status sync skipped on order view: ' . $e->getMessage());
            }
        }

        $order->load('items.product', 'user');
        $catalogProducts = \App\Models\Product::with('category')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'category_id', 'name', 'price', 'sale_price', 'stock', 'is_active']);
        $comboPacks = Schema::hasTable('combo_packs')
            ? \App\Models\ComboPack::active()->ordered()->get()
            : collect();

        return view('admin.orders.show', compact('order', 'enabledCouriers', 'catalogProducts', 'comboPacks'));
    }

    private function recalculateOrderTotals(Order $order): Order
    {
        $items = $order->items()->get();
        $subtotal = round((float) $items->sum(fn ($it) => (float) $it->price * (int) $it->quantity), 2);
        $hasDiscountCol = Schema::hasColumn('orders', 'discount');
        $rawDiscount = $hasDiscountCol ? max(0.0, (float) ($order->discount ?? 0)) : 0.0;
        $discount = min($subtotal, round($rawDiscount, 2));
        $shipping = max(0.0, round((float) ($order->shipping ?? 0), 2));
        $total = round(max(0.0, $subtotal - $discount) + $shipping, 2);

        $update = [
            'subtotal' => $subtotal,
            'total' => $total,
        ];
        if ($hasDiscountCol && round((float) ($order->discount ?? 0), 2) !== $discount) {
            $update['discount'] = $discount;
        }

        $order->update($update);

        return $order->fresh(['items.product', 'user']);
    }

    public function addItem(Request $request, Order $order)
    {
        $validated = $request->validate([
            'product_id' => 'nullable|integer|exists:products,id',
            'product_name' => 'nullable|string|max:255',
            'price' => 'required|numeric|min:0|max:9999999',
            'quantity' => 'required|integer|min:1|max:999',
            'adjust_stock' => 'nullable|boolean',
        ]);

        $product = !empty($validated['product_id'])
            ? \App\Models\Product::find((int) $validated['product_id'])
            : null;

        $itemName = trim((string) ($validated['product_name'] ?? ''));
        if ($itemName === '' && $product) {
            $itemName = $product->name;
        }
        if ($itemName === '') {
            return back()->withInput()->withErrors([
                'product_name' => 'Please select a product or enter a custom item name.',
            ]);
        }

        $unitPrice = round((float) $validated['price'], 2);
        $qty = (int) $validated['quantity'];
        $adjustStock = $request->has('adjust_stock') ? $request->boolean('adjust_stock') : true;

        $updatedOrder = DB::transaction(function () use ($order, $product, $itemName, $unitPrice, $qty, $adjustStock) {
            $order->items()->create([
                'product_id' => $product?->id,
                'product_name' => $itemName,
                'price' => $unitPrice,
                'quantity' => $qty,
            ]);

            if ($adjustStock && $product && $order->status !== 'cancelled') {
                $dec = min((int) $product->stock, $qty);
                if ($dec > 0) {
                    $product->decrement('stock', $dec);
                }
            }

            return $this->recalculateOrderTotals($order);
        });

        return back()->with(
            'success',
            "Added \"{$itemName}\" (৳" . number_format($unitPrice, 2) . " × {$qty}) to Order #{$order->order_number}. New total: ৳" . number_format((float) $updatedOrder->total, 2) . '.'
        );
    }

    public function updateItem(Request $request, Order $order, OrderItem $item)
    {
        if ((int) $item->order_id !== (int) $order->id) {
            abort(404);
        }

        $validated = $request->validate([
            'product_name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0|max:9999999',
            'quantity' => 'required|integer|min:1|max:999',
            'adjust_stock' => 'nullable|boolean',
        ]);

        $newName = trim((string) $validated['product_name']);
        $newPrice = round((float) $validated['price'], 2);
        $newQty = (int) $validated['quantity'];
        $oldQty = (int) $item->quantity;
        $qtyDelta = $newQty - $oldQty;
        $adjustStock = $request->has('adjust_stock') ? $request->boolean('adjust_stock') : true;

        $updatedOrder = DB::transaction(function () use ($order, $item, $newName, $newPrice, $newQty, $qtyDelta, $adjustStock) {
            if ($adjustStock && $qtyDelta !== 0 && $item->product_id && $order->status !== 'cancelled') {
                $product = \App\Models\Product::find($item->product_id);
                if ($product) {
                    if ($qtyDelta > 0) {
                        $dec = min((int) $product->stock, $qtyDelta);
                        if ($dec > 0) {
                            $product->decrement('stock', $dec);
                        }
                    } else {
                        $product->increment('stock', abs($qtyDelta));
                    }
                }
            }

            $item->update([
                'product_name' => $newName,
                'price' => $newPrice,
                'quantity' => $newQty,
            ]);

            return $this->recalculateOrderTotals($order);
        });

        return back()->with(
            'success',
            "Updated \"{$newName}\" (৳" . number_format($newPrice, 2) . " × {$newQty}). New order total: ৳" . number_format((float) $updatedOrder->total, 2) . '.'
        );
    }

    public function deleteItem(Request $request, Order $order, OrderItem $item)
    {
        if ((int) $item->order_id !== (int) $order->id) {
            abort(404);
        }

        if ($order->items()->count() <= 1) {
            return back()->with('error', 'An order must contain at least one item. Edit this item or add another item before removing it.');
        }

        $itemName = $item->product_name;
        $adjustStock = $request->has('adjust_stock') ? $request->boolean('adjust_stock') : true;

        $updatedOrder = DB::transaction(function () use ($order, $item, $adjustStock) {
            if ($adjustStock && $item->product_id && $order->status !== 'cancelled') {
                $product = \App\Models\Product::find($item->product_id);
                if ($product) {
                    $product->increment('stock', (int) $item->quantity);
                }
            }

            $item->delete();

            return $this->recalculateOrderTotals($order);
        });

        return back()->with(
            'success',
            "Removed \"{$itemName}\" from Order #{$order->order_number}. New order total: ৳" . number_format((float) $updatedOrder->total, 2) . '.'
        );
    }

    private function applyMappedCourierStatus(Order $order, ?string $mapped): void
    {
        if ($mapped === 'delivered' && $order->status !== 'delivered') {
            $order->update(['status' => 'delivered']);
            $this->handleCapiPurchase($order);
        } elseif ($mapped === 'cancelled' && $order->status !== 'cancelled') {
            $order->update(['status' => 'cancelled']);
            $this->handleStockAndCapiCancel($order);
        } elseif ($mapped === 'shipped' && in_array($order->status, ['pending', 'processing', 'confirm'], true)) {
            $order->update(['status' => 'shipped']);
            $this->handleCapiPurchase($order);
        }
    }

    public function update(Request $request, Order $order)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string|max:500',
            'city' => 'nullable|string|max:100',
            'status' => 'required|in:pending,processing,confirm,shipped,delivered,cancelled',
            'shipping' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $oldStatus = $order->status;
        $changes = [];

        if ($oldStatus !== $request->status) {
            $changes['Status'] = [
                'from' => ucfirst($oldStatus),
                'to' => ucfirst($request->status)
            ];
        }

        if ($order->name !== $request->name) {
            $changes['Recipient Name'] = [
                'from' => $order->name,
                'to' => $request->name
            ];
        }

        if ($order->phone !== $request->phone) {
            $changes['Phone Number'] = [
                'from' => $order->phone,
                'to' => $request->phone
            ];
        }

        if (($order->email ?: '') !== ($request->email ?: '')) {
            $changes['Email Address'] = [
                'from' => $order->email ?: 'None',
                'to' => $request->email ?: 'None'
            ];
        }

        if ($order->address !== $request->address) {
            $changes['Delivery Address'] = [
                'from' => $order->address,
                'to' => $request->address
            ];
        }

        if (($order->city ?: '') !== ($request->city ?: '')) {
            $changes['City'] = [
                'from' => $order->city ?: 'N/A',
                'to' => $request->city ?: 'N/A'
            ];
        }

        if ((float) $order->shipping !== (float) $request->shipping) {
            $changes['Shipping Charge'] = [
                'from' => '৳' . number_format($order->shipping, 2),
                'to' => '৳' . number_format($request->shipping, 2)
            ];
        }

        $hasDiscountCol = Schema::hasColumn('orders', 'discount');
        $currentSubtotal = round((float) $order->subtotal, 2);
        $currentDiscount = $hasDiscountCol ? round(max(0.0, (float) ($order->discount ?? 0)), 2) : 0.0;
        if ($hasDiscountCol && $request->has('discount') && $request->input('discount') !== null && $request->input('discount') !== '') {
            $newDiscount = min($currentSubtotal, round(max(0.0, (float) $request->input('discount')), 2));
        } else {
            $newDiscount = min($currentSubtotal, $currentDiscount);
        }

        if ($hasDiscountCol && $currentDiscount !== $newDiscount) {
            $changes['Discount'] = [
                'from' => '৳' . number_format($currentDiscount, 2),
                'to' => '৳' . number_format($newDiscount, 2)
            ];
        }

        if (($order->notes ?: '') !== ($request->notes ?: '')) {
            $changes['Order Notes'] = [
                'from' => $order->notes ?: 'None',
                'to' => $request->notes ?: 'None'
            ];
        }

        $newShipping = round((float) $request->shipping, 2);
        $newTotal = round(max(0.0, $currentSubtotal - $newDiscount) + $newShipping, 2);

        $updatePayload = [
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'address' => $request->address,
            'city' => $request->city,
            'status' => $request->status,
            'shipping' => $newShipping,
            'total' => $newTotal,
            'notes' => $request->notes,
        ];
        if ($hasDiscountCol) {
            $updatePayload['discount'] = $newDiscount;
        }

        $order->update($updatePayload);

        if ($request->status === 'cancelled' && $oldStatus !== 'cancelled') {
            $this->handleStockAndCapiCancel($order);
        }

        if (in_array($request->status, ['confirm', 'shipped', 'delivered'], true) && $oldStatus !== $request->status) {
            $this->handleCapiPurchase($order);
        }

        if (!empty($changes)) {
            app(\App\Services\MailConfigService::class)->sendOrderStatusChangedNotification(
                $order->fresh(['items.product', 'user']),
                $oldStatus,
                $request->status,
                $changes
            );
        }

        return back()->with('success', 'Order details updated successfully' . (!empty($changes) ? ' and notification email sent to customer.' : '.'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|in:pending,processing,confirm,shipped,delivered,cancelled',
        ]);

        $oldStatus = $order->status;
        $order->update(['status' => $request->status]);

        if ($request->status === 'cancelled' && $oldStatus !== 'cancelled') {
            $this->handleStockAndCapiCancel($order);
        }

        if (in_array($request->status, ['confirm', 'shipped', 'delivered'], true) && $oldStatus !== $request->status) {
            $this->handleCapiPurchase($order);
        }

        // Send email update to customer if status changed
        if ($oldStatus !== $request->status) {
            $changes = [
                'Status' => [
                    'from' => ucfirst($oldStatus),
                    'to' => ucfirst($request->status)
                ]
            ];
            app(\App\Services\MailConfigService::class)->sendOrderStatusChangedNotification(
                $order->fresh(['items.product', 'user']),
                $oldStatus,
                $request->status,
                $changes
            );
        }

        return back()->with('success', 'Order status updated to ' . ucfirst($request->status) . '.');
    }

    private function handleStockAndCapiCancel(Order $order): void
    {
        $order->loadMissing('items.product');
        foreach ($order->items as $item) {
            if ($item->product) {
                $item->product->increment('stock', $item->quantity);
            }
        }

        // Dispatch Meta CAPI CancelOrder event
        $cancelPayload = \App\Jobs\SendFacebookCapiEvent::buildOrderPayload($order, [
            'status' => 'cancelled',
        ], true, false);

        \App\Jobs\SendFacebookCapiEvent::send(
            'CancelOrder',
            $cancelPayload['custom_data'],
            $cancelPayload['user_data'],
            $order->order_number . '_cancel',
            time()
        );
    }

    private function handleCapiPurchase(Order $order, bool $force = false, ?int $eventTime = null): bool
    {
        return $this->handleCapiPurchaseWithDetails($order, $force, $eventTime)['ok'];
    }

    /**
     * @return array{ok: bool, error: ?string, action_source: string, signals: array}
     */
    private function handleCapiPurchaseWithDetails(Order $order, bool $force = false, ?int $eventTime = null): array
    {
        if (!$force && $order->capi_purchase_sent_at) {
            return [
                'ok' => true,
                'error' => null,
                'action_source' => $order->resolveCapiActionSource(),
                'signals' => [],
            ];
        }

        $orderCapi = \App\Jobs\SendFacebookCapiEvent::buildOrderPayload($order, [], true, true);

        $result = \App\Jobs\SendFacebookCapiEvent::sendReliableWithDetails(
            'Purchase',
            $orderCapi['custom_data'],
            $orderCapi['user_data'],
            $order->order_number,
            $eventTime ?? time()
        );

        if ($result['ok']) {
            $order->update(['capi_purchase_sent_at' => now()]);
        }

        return $result;
    }

    public function sendCapiPurchase(Order $order)
    {
        $res = $this->handleCapiPurchaseWithDetails($order, true);
        if ($res['ok']) {
            $sigInfo = !empty($res['signals']) ? ' (' . count($res['signals']) . ' signals: ' . implode(', ', $res['signals']) . ')' : '';
            return back()->with('success', "Meta CAPI Purchase event sent successfully for Order #{$order->order_number} via action_source={$res['action_source']}{$sigInfo}!");
        }
        return back()->with('error', 'Failed to send Meta CAPI Purchase event' . (!empty($res['error']) ? ': ' . $res['error'] : '. Please verify your Pixel ID and CAPI Access Token in Settings → Tracking & API.'));
    }

    public function destroy(Order $order)
    {
        $orderNumber = $order->order_number;
        $order->items()->delete();
        $order->delete();

        return redirect()->route('admin.orders.index')->with('success', 'Order #' . $orderNumber . ' has been deleted successfully.');
    }

    public function bulkStatus(Request $request)
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
            'status' => 'required|in:pending,processing,confirm,shipped,delivered,cancelled',
        ]);

        $orders = Order::with(['items.product', 'user'])->whereIn('id', $request->order_ids)->get();
        $updatedCount = 0;

        foreach ($orders as $order) {
            $oldStatus = $order->status;
            if ($oldStatus === $request->status) {
                continue;
            }

            $order->update(['status' => $request->status]);

            if ($request->status === 'cancelled' && $oldStatus !== 'cancelled') {
                $this->handleStockAndCapiCancel($order);
            }

            if (in_array($request->status, ['confirm', 'shipped', 'delivered'], true) && $oldStatus !== $request->status) {
                $this->handleCapiPurchase($order);
            }

            // Send email update to customer if status changed
            $changes = [
                'Status' => [
                    'from' => ucfirst($oldStatus),
                    'to' => ucfirst($request->status)
                ]
            ];
            try {
                app(\App\Services\MailConfigService::class)->sendOrderStatusChangedNotification(
                    $order->fresh(['items.product', 'user']),
                    $oldStatus,
                    $request->status,
                    $changes
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Failed to send order status changed notification for order #{$order->order_number}: " . $e->getMessage());
            }

            $updatedCount++;
        }

        return back()->with('success', "Order status updated to " . ucfirst($request->status) . " for {$updatedCount} order(s).");
    }

    public function bulkDelete(Request $request)
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
        ]);

        $orders = Order::with('items')->whereIn('id', $request->order_ids)->get();
        $deletedCount = $orders->count();

        foreach ($orders as $order) {
            $order->items()->delete();
            $order->delete();
        }

        return back()->with('success', "Successfully deleted {$deletedCount} order(s).");
    }

    public function sendCourier(Request $request, Order $order)
    {
        $request->validate([
            'provider' => 'required|in:steadfast,pathao',
            'force' => 'nullable|boolean',
        ]);

        if (!empty($order->courier_consignment_id) && !$request->boolean('force')) {
            return back()->with('error', "Order #{$order->order_number} is already booked with " . ucfirst((string) $order->courier_provider) . " (CID: {$order->courier_consignment_id}).");
        }

        $provider = $request->input('provider');
        $enabledCouriers = $this->getEnabledCouriers();
        if (empty($enabledCouriers[$provider])) {
            return back()->with('error', ucfirst($provider) . ' courier is disabled in Settings → Courier & Fraud.');
        }

        $service = $provider === 'pathao'
            ? app(\App\Services\PathaoService::class)
            : app(\App\Services\SteadfastService::class);

        $result = $service->createOrder($order);

        if ($result['success']) {
            $this->handleCapiPurchase($order->fresh());
            return back()->with('success', $result['message']);
        }

        return back()->with('error', 'Courier booking failed: ' . $result['message']);
    }

    public function bulkCourier(Request $request)
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
            'provider' => 'required|in:steadfast,pathao',
        ]);

        $provider = $request->input('provider');
        $enabledCouriers = $this->getEnabledCouriers();
        if (empty($enabledCouriers[$provider])) {
            return back()->with('error', ucfirst($provider) . ' courier is disabled in Settings → Courier & Fraud.');
        }

        $orders = Order::with('items')->whereIn('id', $request->order_ids)->get();
        $service = $provider === 'pathao'
            ? app(\App\Services\PathaoService::class)
            : app(\App\Services\SteadfastService::class);

        $summary = $service->createBulkOrders($orders);
        if (($summary['booked'] ?? 0) > 0) {
            foreach ($orders as $bookedOrder) {
                $freshOrder = $bookedOrder->fresh();
                if ($freshOrder && !empty($freshOrder->courier_consignment_id) && !$freshOrder->capi_purchase_sent_at) {
                    $this->handleCapiPurchase($freshOrder);
                }
            }
        }
        $label = ucfirst($provider);

        $msg = "{$label} bulk entry: {$summary['booked']} booked";
        if ($summary['skipped'] > 0) {
            $msg .= ", {$summary['skipped']} already booked (skipped)";
        }
        if ($summary['failed'] > 0) {
            $msg .= ", {$summary['failed']} failed";
        }
        $msg .= '.';

        if (!empty($summary['errors'])) {
            $msg .= ' Errors: ' . implode(' | ', array_slice($summary['errors'], 0, 5));
        }

        $flashType = $summary['booked'] > 0 ? 'success' : 'error';
        return back()->with($flashType, $msg);
    }

    public function syncAllCourierStatuses()
    {
        $enabledCouriers = $this->getEnabledCouriers();
        $totalSynced = 0;
        $totalUpdated = 0;
        $totalFailed = 0;
        $errors = [];

        if (!empty($enabledCouriers['steadfast'])) {
            $sf = app(\App\Services\SteadfastService::class)->syncActiveOrders(40, 0);
            $totalSynced += (int) ($sf['synced'] ?? 0);
            $totalUpdated += (int) ($sf['updated'] ?? 0);
            $totalFailed += (int) ($sf['failed'] ?? 0);
            $errors = array_merge($errors, $sf['errors'] ?? []);

            foreach (($sf['results'] ?? []) as $row) {
                if (!empty($row['order'])) {
                    $this->applyMappedCourierStatus($row['order'], $row['mapped_status'] ?? null);
                }
            }
        }

        if (!empty($enabledCouriers['pathao'])) {
            $pathaoService = app(\App\Services\PathaoService::class);
            $pathaoOrders = Order::where('courier_provider', 'pathao')
                ->whereNotNull('courier_consignment_id')
                ->whereNotIn('status', ['delivered', 'cancelled'])
                ->latest('id')
                ->take(20)
                ->get();

            foreach ($pathaoOrders as $po) {
                $oldStatus = (string) ($po->courier_status ?? '');
                $res = $pathaoService->syncOrderStatus($po);
                if (!empty($res['success'])) {
                    $totalSynced++;
                    if (strtolower($oldStatus) !== strtolower((string) ($res['courier_status'] ?? ''))) {
                        $totalUpdated++;
                    }
                    $this->applyMappedCourierStatus($po->fresh(), $res['mapped_status'] ?? null);
                } else {
                    $totalFailed++;
                    $errors[] = "#{$po->order_number}: " . ($res['message'] ?? 'Pathao sync failed');
                }
            }
        }

        if ($totalSynced === 0 && $totalFailed === 0) {
            return back()->with('success', 'No active booked courier parcels needed syncing.');
        }

        $msg = "Courier sync complete: {$totalSynced} parcel(s) checked, {$totalUpdated} status(es) updated";
        if ($totalFailed > 0) {
            $msg .= ", {$totalFailed} failed";
        }
        $msg .= '.';
        if (!empty($errors)) {
            $msg .= ' ' . implode(' | ', array_slice($errors, 0, 3));
        }

        return back()->with($totalSynced > 0 ? 'success' : 'error', $msg);
    }

    public function syncCourierStatus(Order $order)
    {
        if (empty($order->courier_provider)) {
            return back()->with('error', 'Order has not been sent to any courier yet.');
        }

        $result = match ($order->courier_provider) {
            'steadfast' => app(\App\Services\SteadfastService::class)->syncOrderStatus($order, true),
            'pathao' => app(\App\Services\PathaoService::class)->syncOrderStatus($order),
            default => ['success' => false, 'message' => 'Live sync is not supported for ' . ucfirst($order->courier_provider) . '.'],
        };

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        $this->applyMappedCourierStatus($order->fresh(), $result['mapped_status'] ?? null);

        return back()->with('success', $result['message']);
    }

    public function checkFraud(Order $order, \App\Services\CourierFraudCheckService $fraudService)
    {
        $result = $fraudService->checkOrder($order, 10);

        if (!empty($result['db_error'])) {
            return back()->with('error', 'Fraud check ran, but could not save to database (please visit /run-migrations): ' . $result['db_error']);
        }

        $couriers = $result['couriers'] ?? [];
        $activeSources = [];
        foreach (['steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'redx' => 'RedX'] as $ck => $cl) {
            if (!empty($couriers[$ck]['available'])) {
                $activeSources[] = $cl;
            }
        }

        if (empty($activeSources) && !empty($result['steadfast_error'])) {
            return back()->with('error', 'Steadfast API error: ' . $result['steadfast_error'] . " (Fallback Risk: {$result['risk_label']})");
        }

        $summary = $result['summary'] ?? [];
        $rate = isset($summary['success_rate']) && $summary['success_rate'] !== null
            ? number_format((float) $summary['success_rate'], 1) . '%'
            : 'N/A';

        $details = ["Delivery Ratio: {$rate}"];
        if (!empty($activeSources)) {
            $details[] = 'Sources: ' . implode(', ', $activeSources);
        }
        if (!empty($summary['volume_range'])) {
            $details[] = "Volume: {$summary['volume_range']}";
        }
        if ((int) ($summary['fraud_reports'] ?? 0) > 0) {
            $details[] = "Fraud Reports: " . (int) $summary['fraud_reports'];
        }

        return back()->with('success', "Fraud risk check complete: {$result['risk_label']} (" . implode(', ', $details) . ").");
    }
}
