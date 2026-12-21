<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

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

        if ($request->filled('status')) {
            $query->where('status', $request->status);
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

        $enabledCouriers = $this->getEnabledCouriers();

        return view('admin.orders.index', compact('orders', 'statusCounts', 'enabledCouriers'));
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
        return view('admin.orders.show', compact('order', 'enabledCouriers'));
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

        if (($order->notes ?: '') !== ($request->notes ?: '')) {
            $changes['Order Notes'] = [
                'from' => $order->notes ?: 'None',
                'to' => $request->notes ?: 'None'
            ];
        }

        $newShipping = (float) $request->shipping;
        $newTotal = (float) $order->subtotal + $newShipping;

        $order->update([
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'address' => $request->address,
            'city' => $request->city,
            'status' => $request->status,
            'shipping' => $newShipping,
            'total' => $newTotal,
            'notes' => $request->notes,
        ]);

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

    private function handleCapiPurchase(Order $order, bool $force = false): bool
    {
        if (!$force && $order->capi_purchase_sent_at) {
            return true;
        }

        $orderCapi = \App\Jobs\SendFacebookCapiEvent::buildOrderPayload($order, [], true, true);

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

        return $sentOk;
    }

    public function sendCapiPurchase(Order $order)
    {
        $ok = $this->handleCapiPurchase($order, true);
        if ($ok) {
            return back()->with('success', "Meta CAPI Purchase event sent successfully for Order #{$order->order_number}!");
        }
        return back()->with('error', 'Failed to send Meta CAPI Purchase event. Please verify your Pixel ID and CAPI Access Token in Settings → Tracking & API.');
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
