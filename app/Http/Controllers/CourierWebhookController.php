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
     * Record last Steadfast webhook receipt for Admin → Settings → Courier & Fraud diagnostics.
     */
    private function recordSteadfastDiagnostic(int $httpStatus, string $summary, array $extra = []): void
    {
        try {
            $diag = array_merge([
                'received_at' => now('Asia/Dhaka')->format('M d, Y h:i:s A') . ' BD',
                'http_status' => $httpStatus,
                'summary' => mb_substr($summary, 0, 240),
            ], $extra);

            \Illuminate\Support\Facades\Cache::put('steadfast_webhook_diagnostics', $diag, now()->addDays(30));

            Setting::updateOrCreate(
                ['key' => 'steadfast_webhook_diagnostics'],
                ['value' => json_encode($diag, JSON_UNESCAPED_UNICODE)]
            );
        } catch (\Throwable $e) {
            // Never let diagnostic logging block webhook processing
        }
    }

    /**
     * Handle Steadfast Packzy live parcel status & tracking_update webhooks.
     */
    public function steadfast(Request $request)
    {
        $configuredToken = trim((string) Setting::get('steadfast_webhook_token', ''));
        if ($configuredToken !== '') {
            $authHeader = trim((string) $request->header('Authorization', ''));
            $provided = '';
            if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
                $provided = trim($m[1]);
            } elseif ($request->hasHeader('X-Steadfast-Token')) {
                $provided = trim((string) $request->header('X-Steadfast-Token'));
            } elseif ($authHeader !== '') {
                // Support Steadfast dashboards configured with raw token in Authorization header
                $provided = $authHeader;
            } elseif ($request->filled('token')) {
                $provided = trim((string) $request->query('token'));
            }

            if ($provided === '' || !hash_equals($configuredToken, $provided)) {
                $this->recordSteadfastDiagnostic(401, 'Rejected: Webhook Bearer Token mismatch or missing Authorization header.');
                Log::warning('Steadfast webhook rejected (401 token mismatch)', [
                    'has_auth_header' => $authHeader !== '',
                    'ip' => $request->ip(),
                ]);
                return response()->json(['status' => 'error', 'message' => 'Unauthorized webhook token.'], 401);
            }
        }

        $payload = $request->all();
        $nested = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $notificationType = strtolower(trim((string) ($payload['notification_type'] ?? $nested['notification_type'] ?? '')));
        $consignmentId = $payload['consignment_id'] ?? $nested['consignment_id'] ?? null;
        $consignmentId = $consignmentId !== null && $consignmentId !== '' ? (string) $consignmentId : null;
        $invoice = $payload['invoice'] ?? $nested['invoice'] ?? null;
        $invoice = $invoice !== null && $invoice !== '' ? (string) $invoice : null;
        $trackingCode = $payload['tracking_code'] ?? $nested['tracking_code'] ?? null;
        $trackingCode = $trackingCode !== null && $trackingCode !== '' ? (string) $trackingCode : null;

        $rawStatusCandidate = $payload['status'] ?? $payload['delivery_status'] ?? $nested['status'] ?? $nested['delivery_status'] ?? '';
        $rawStatus = (is_string($rawStatusCandidate) && !is_numeric($rawStatusCandidate))
            ? trim($rawStatusCandidate)
            : '';

        $trackingMessage = trim((string) (
            $payload['tracking_message']
            ?? $nested['tracking_message']
            ?? ($notificationType === 'tracking_update' ? ($payload['message'] ?? $nested['message'] ?? '') : '')
        ));

        // Acknowledge empty/verification webhook pings cleanly
        if ($consignmentId === null && $invoice === null && $trackingCode === null) {
            $this->recordSteadfastDiagnostic(200, 'Verification/test ping acknowledged (no consignment ID in payload).', [
                'notification_type' => $notificationType ?: 'ping',
            ]);
            return response()->json(['status' => 'success', 'message' => 'Webhook endpoint reachable.'], 200);
        }

        $order = $this->findOrder($consignmentId, $invoice, $trackingCode);
        if (!$order) {
            $ref = $invoice ?: ($consignmentId ?: $trackingCode);
            $this->recordSteadfastDiagnostic(200, "Received webhook for unknown parcel ({$ref}) — no matching order in store.", [
                'notification_type' => $notificationType ?: 'delivery_status',
                'raw_status' => $rawStatus ?: null,
            ]);
            Log::info('Steadfast webhook order not found', $payload);
            return response()->json(['status' => 'success', 'message' => 'Order not found; acknowledged.'], 200);
        }

        // Determine effective courier_status (handles both delivery_status AND tracking_update events!)
        $effectiveCourierStatus = $rawStatus !== '' ? $rawStatus : (string) ($order->courier_status ?? '');
        if ($rawStatus === '' && $trackingMessage !== '') {
            $currentLower = strtolower(trim($effectiveCourierStatus));
            if ($currentLower === '' || $currentLower === 'in_review') {
                $effectiveCourierStatus = 'in_transit';
            }
        }

        $courierResponse = is_array($order->courier_response) ? $order->courier_response : [];
        $history = is_array($courierResponse['tracking_updates'] ?? null) ? $courierResponse['tracking_updates'] : [];
        $entryMessage = $trackingMessage !== ''
            ? $trackingMessage
            : ($rawStatus !== '' ? SteadfastService::formatStatusLabel($rawStatus) : null);

        if ($entryMessage !== null) {
            array_unshift($history, [
                'message' => $entryMessage,
                'status' => $effectiveCourierStatus ?: null,
                'type' => $notificationType ?: 'delivery_status',
                'time' => $payload['updated_at'] ?? now('Asia/Dhaka')->format('Y-m-d H:i:s'),
            ]);
            $courierResponse['tracking_updates'] = array_slice($history, 0, 25);
            $courierResponse['latest_tracking_message'] = $entryMessage;
        }
        $courierResponse['last_webhook_payload'] = $payload;

        $update = [
            'courier_provider' => 'steadfast',
            'courier_status' => $effectiveCourierStatus !== '' ? $effectiveCourierStatus : $order->courier_status,
            'courier_status_updated_at' => now(),
            'courier_response' => $courierResponse,
        ];
        if ($consignmentId && empty($order->courier_consignment_id)) {
            $update['courier_consignment_id'] = $consignmentId;
        }
        if ($trackingCode && empty($order->courier_tracking_code)) {
            $update['courier_tracking_code'] = $trackingCode;
        }

        $order->update($update);

        $mapped = $rawStatus !== '' ? SteadfastService::mapToOrderStatus($rawStatus) : null;
        if ($mapped !== null) {
            $this->applyFinalOrderStatus($order, $mapped, 'Steadfast Webhook');
        } elseif (
            in_array($order->status, ['pending', 'processing', 'confirm'], true)
            && (SteadfastService::isActiveTransitStatus($effectiveCourierStatus) || $notificationType === 'tracking_update')
        ) {
            $order->update(['status' => 'shipped']);
        }

        $summaryStatus = $effectiveCourierStatus !== '' ? $effectiveCourierStatus : 'updated';
        $this->recordSteadfastDiagnostic(
            200,
            "Order #{$order->order_number} → {$summaryStatus}" . ($trackingMessage !== '' ? " ({$trackingMessage})" : ''),
            [
                'notification_type' => $notificationType ?: 'delivery_status',
                'order_number' => $order->order_number,
                'raw_status' => $effectiveCourierStatus,
            ]
        );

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

        $order->load('items.product.category', 'user');
        $order->update(['status' => $newStatus]);

        $orderCapi = SendFacebookCapiEvent::buildOrderPayload($order, [], true, true);

        if ($newStatus === 'delivered' && !$order->capi_purchase_sent_at) {
            $sentOk = SendFacebookCapiEvent::sendReliable(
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

        if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
            foreach ($order->items as $item) {
                if ($item->product) {
                    $item->product->increment('stock', $item->quantity);
                }
            }

            $cancelPayload = SendFacebookCapiEvent::buildOrderPayload($order, [
                'status' => 'cancelled',
                'cancel_source' => $source,
            ], true, false);

            SendFacebookCapiEvent::sendReliable(
                'CancelOrder',
                $cancelPayload['custom_data'],
                $cancelPayload['user_data'],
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
