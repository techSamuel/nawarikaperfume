<?php

namespace App\Http\Controllers;

use App\Jobs\SendFacebookCapiEvent;
use App\Models\Order;
use App\Models\Setting;
use App\Services\MailConfigService;
use App\Services\PathaoService;
use App\Services\SteadfastService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CourierWebhookController extends Controller
{
    /**
     * Handle Steadfast Packzy live parcel status webhook.
     */
    public function steadfast(Request $request)
    {
        $configuredToken = trim((string) Setting::get('steadfast_webhook_token', ''));
        if ($configuredToken !== '') {
            $authHeader = (string) $request->header('Authorization', '');
            $provided = '';
            if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
                $provided = trim($m[1]);
            } elseif ($request->hasHeader('X-Steadfast-Token')) {
                $provided = trim((string) $request->header('X-Steadfast-Token'));
            }
            if ($provided === '' || !hash_equals($configuredToken, $provided)) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized webhook token.'], 401);
            }
        }

        $payload = $request->all();
        $consignmentId = isset($payload['consignment_id']) ? (string) $payload['consignment_id'] : null;
        $invoice = isset($payload['invoice']) ? (string) $payload['invoice'] : null;
        $trackingCode = isset($payload['tracking_code']) ? (string) $payload['tracking_code'] : null;
        $rawStatus = (string) ($payload['status'] ?? $payload['delivery_status'] ?? '');

        $order = $this->findOrder($consignmentId, $invoice, $trackingCode);
        if (!$order) {
            Log::info('Steadfast webhook order not found', $payload);
            return response()->json(['status' => 'success', 'message' => 'Order not found; acknowledged.'], 200);
        }

        $update = [
            'courier_provider' => 'steadfast',
            'courier_status' => $rawStatus !== '' ? $rawStatus : $order->courier_status,
            'courier_status_updated_at' => now(),
        ];
        if ($consignmentId && empty($order->courier_consignment_id)) {
            $update['courier_consignment_id'] = $consignmentId;
        }
        if ($trackingCode && empty($order->courier_tracking_code)) {
            $update['courier_tracking_code'] = $trackingCode;
        }

        $order->update($update);

        $mapped = SteadfastService::mapToOrderStatus($rawStatus);
        if ($mapped !== null) {
            $this->applyFinalOrderStatus($order, $mapped, 'Steadfast Webhook');
        } elseif (in_array($order->status, ['pending', 'processing', 'confirm'], true) && str_contains(strtolower($rawStatus), 'pending')) {
            // Leave order in shipped state if parcel is actively with courier
            if (str_contains(strtolower($rawStatus), 'approval_pending')) {
                $order->update(['status' => 'shipped']);
            }
        }

        return response()->json(['status' => 'success', 'message' => 'Webhook processed.'], 200);
    }

    /**
     * Handle Pathao Courier live webhook & integration handshake.
     */
    public function pathao(Request $request)
    {
        $configuredSecret = trim((string) Setting::get('pathao_webhook_secret', ''));
        $responseHeaders = [];
        if ($configuredSecret !== '') {
            $responseHeaders['X-Pathao-Merchant-Webhook-Integration-Secret'] = $configuredSecret;
            $signature = (string) $request->header('X-PATHAO-Signature', '');
            if ($signature === '' || !hash_equals($configuredSecret, $signature)) {
                return response()->json(['status' => 'error', 'message' => 'Invalid Pathao signature.'], 401, $responseHeaders);
            }
        }

        $payload = $request->all();
        if (($payload['event'] ?? null) === 'webhook_integration') {
            return response()->json(['status' => 'success', 'message' => 'Webhook verified.'], 202, $responseHeaders);
        }

        $consignmentId = isset($payload['consignment_id']) ? (string) $payload['consignment_id'] : null;
        $invoice = isset($payload['merchant_order_id']) ? (string) $payload['merchant_order_id'] : null;
        $rawStatus = (string) ($payload['order_status_slug'] ?? $payload['order_status'] ?? $payload['event'] ?? '');

        $order = $this->findOrder($consignmentId, $invoice, $consignmentId);
        if (!$order) {
            Log::info('Pathao webhook order not found', $payload);
            return response()->json(['status' => 'success', 'message' => 'Order not found; acknowledged.'], 202, $responseHeaders);
        }

        $order->update([
            'courier_provider' => 'pathao',
            'courier_consignment_id' => $consignmentId ?: $order->courier_consignment_id,
            'courier_tracking_code' => $consignmentId ?: $order->courier_tracking_code,
            'courier_status' => (string) ($payload['order_status'] ?? $rawStatus ?: $order->courier_status),
            'courier_status_updated_at' => now(),
        ]);

        $mapped = PathaoService::mapToOrderStatus($rawStatus);
        if ($mapped !== null) {
            if ($mapped === 'shipped') {
                if (in_array($order->status, ['pending', 'processing', 'confirm'], true)) {
                    $order->update(['status' => 'shipped']);
                }
            } else {
                $this->applyFinalOrderStatus($order, $mapped, 'Pathao Webhook');
            }
        }

        return response()->json(['status' => 'success'], 202, $responseHeaders);
    }

    /**
     * Handle RedX Courier live status webhook.
     */
    public function redx(Request $request)
    {
        $configuredSecret = trim((string) Setting::get('redx_webhook_secret', ''));
        if ($configuredSecret !== '') {
            $provided = (string) ($request->header('X-REDX-Signature') ?? $request->query('token') ?? '');
            if ($provided === '' || !hash_equals($configuredSecret, $provided)) {
                return response()->json(['status' => 'error', 'message' => 'Invalid RedX signature.'], 401);
            }
        }

        $payload = $request->all();
        $trackingId = isset($payload['tracking_id']) ? (string) $payload['tracking_id'] : null;
        $invoice = isset($payload['merchant_invoice_id']) ? (string) $payload['merchant_invoice_id'] : null;
        $rawStatus = strtolower(trim((string) ($payload['status'] ?? '')));

        $order = $this->findOrder($trackingId, $invoice, $trackingId);
        if (!$order) {
            return response()->json(['status' => 'success', 'message' => 'Order not found; acknowledged.'], 200);
        }

        $order->update([
            'courier_provider' => 'redx',
            'courier_tracking_code' => $trackingId ?: $order->courier_tracking_code,
            'courier_status' => $rawStatus !== '' ? $rawStatus : $order->courier_status,
            'courier_status_updated_at' => now(),
        ]);

        if ($rawStatus === 'delivered') {
            $this->applyFinalOrderStatus($order, 'delivered', 'RedX Webhook');
        } elseif (in_array($rawStatus, ['returned', 'cancelled', 'canceled', 'delivery-failed', 'delivery_failed', 'return-in-progress', 'return_in_progress'], true)) {
            $this->applyFinalOrderStatus($order, 'cancelled', 'RedX Webhook');
        } elseif (in_array($rawStatus, ['in-transit', 'in_transit', 'picked-up', 'picked_up'], true)) {
            if (in_array($order->status, ['pending', 'processing', 'confirm'], true)) {
                $order->update(['status' => 'shipped']);
            }
        }

        return response()->json(['status' => 'success'], 200);
    }

    private function findOrder(?string $consignmentId, ?string $invoice, ?string $trackingCode): ?Order
    {
        if (!empty($consignmentId)) {
            $order = Order::where('courier_consignment_id', $consignmentId)->first();
            if ($order) {
                return $order;
            }
        }
        if (!empty($invoice)) {
            $order = Order::where('order_number', $invoice)->first();
            if ($order) {
                return $order;
            }
        }
        if (!empty($trackingCode)) {
            return Order::where('courier_tracking_code', $trackingCode)->first();
        }
        return null;
    }

    private function applyFinalOrderStatus(Order $order, string $newStatus, string $source): void
    {
        $oldStatus = $order->status;
        if ($oldStatus === $newStatus) {
            return;
        }

        $order->load('items.product', 'user');
        $order->update(['status' => $newStatus]);

        $contents = [];
        $contentIds = [];
        foreach ($order->items as $item) {
            $cid = $item->product_id ? (string) $item->product_id : ('custom_combo_' . $item->id);
            $contentIds[] = $cid;
            $contents[] = [
                'id' => $cid,
                'quantity' => (int) $item->quantity,
                'item_price' => (float) $item->price,
            ];
        }

        $offlineUserData = [
            '_offline' => true,
            'phone' => $order->phone,
            'email' => $order->email,
            'name' => $order->name,
            'city' => $order->city,
            'address' => $order->address,
            'external_id' => $order->external_id ?: ($order->user_id ? ('user_' . $order->user_id) : null),
            'ip_address' => $order->ip_address,
            'user_agent' => $order->user_agent,
            'fbp' => $order->fbp,
            'fbc' => $order->fbc,
            'event_source_url' => route('order.confirmation', $order->order_number),
        ];

        if ($newStatus === 'delivered' && !$order->capi_purchase_sent_at) {
            SendFacebookCapiEvent::send(
                'Purchase',
                [
                    'value' => (float) $order->total,
                    'currency' => 'BDT',
                    'content_ids' => $contentIds,
                    'contents' => $contents,
                    'content_type' => 'product',
                    'num_items' => (int) $order->items->sum('quantity'),
                    'order_id' => $order->order_number,
                ],
                $offlineUserData,
                $order->order_number,
                time()
            );
            $order->update(['capi_purchase_sent_at' => now()]);
        }

        if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
            foreach ($order->items as $item) {
                if ($item->product) {
                    $item->product->increment('stock', $item->quantity);
                }
            }

            SendFacebookCapiEvent::dispatchSync(
                'CancelOrder',
                [
                    'value' => (float) $order->total,
                    'currency' => 'BDT',
                    'content_ids' => $contentIds,
                    'contents' => $contents,
                    'content_type' => 'product',
                    'num_items' => (int) $order->items->sum('quantity'),
                    'order_id' => $order->order_number,
                    'status' => 'cancelled',
                    'cancel_source' => $source,
                ],
                $offlineUserData,
                $order->order_number . '_cancel',
                time()
            );
            Log::info("CAPI CancelOrder fired from {$source} for Order #{$order->order_number}");
        }

        try {
            app(MailConfigService::class)->sendOrderStatusChangedNotification(
                $order->fresh(['items.product', 'user']),
                $oldStatus,
                $newStatus,
                [
                    'Status' => [
                        'from' => ucfirst($oldStatus),
                        'to' => ucfirst($newStatus) . " ({$source})",
                    ],
                ]
            );
        } catch (\Throwable $e) {
            Log::warning("Failed to send status email from {$source}: " . $e->getMessage());
        }
    }
}
