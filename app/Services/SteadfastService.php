<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SteadfastService
{
    public const DEFAULT_BASE_URL = 'https://portal.packzy.com/api/v1';

    public function getConfig(?array $override = null): array
    {
        $settings = Setting::whereIn('key', [
            'steadfast_enabled',
            'steadfast_base_url',
            'steadfast_api_key',
            'steadfast_secret_key',
            'steadfast_webhook_token',
        ])->pluck('value', 'key')->toArray();

        if ($override) {
            foreach ($override as $k => $v) {
                if ($v !== null && $v !== '') {
                    $settings[$k] = $v;
                }
            }
        }

        $baseUrl = rtrim(trim((string) ($settings['steadfast_base_url'] ?? '')), '/');
        if ($baseUrl === '') {
            $baseUrl = self::DEFAULT_BASE_URL;
        }

        return [
            'enabled' => ($settings['steadfast_enabled'] ?? '0') === '1',
            'base_url' => $baseUrl,
            'api_key' => trim((string) ($settings['steadfast_api_key'] ?? '')),
            'secret_key' => trim((string) ($settings['steadfast_secret_key'] ?? '')),
            'webhook_token' => trim((string) ($settings['steadfast_webhook_token'] ?? '')),
        ];
    }

    public function isConfigured(?array $override = null): bool
    {
        $cfg = $this->getConfig($override);
        return $cfg['api_key'] !== '' && $cfg['secret_key'] !== '';
    }

    /**
     * Strip characters Steadfast replaces with spaces ({ } ; < > $) and truncate to field limits.
     */
    public function sanitizeText(?string $text, int $maxLength): string
    {
        $clean = str_replace(['{', '}', ';', '<', '>', '$'], ' ', (string) $text);
        $clean = trim(preg_replace('/\s+/', ' ', $clean));
        return mb_substr($clean, 0, $maxLength);
    }

    public function normalizePhone(string $phone): string
    {
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $converted = str_replace($bn, $en, $phone);
        $digits = preg_replace('/[^0-9]/', '', $converted);

        if (str_starts_with($digits, '008801') && strlen($digits) === 15) {
            return substr($digits, 4);
        }
        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '1') && strlen($digits) === 10) {
            return '0' . $digits;
        }
        return $digits;
    }

    protected function parsePercentValue(mixed $value): ?float
    {
        if ($value === null || $value === '' || is_bool($value) || is_array($value) || is_object($value)) {
            return null;
        }
        $clean = is_string($value) ? trim(str_replace('%', '', $value)) : $value;
        if ($clean === '' || !is_numeric($clean)) {
            return null;
        }
        return round((float) $clean, 2);
    }

    protected function authHeaders(array $cfg): array
    {
        return [
            'Api-Key' => $cfg['api_key'],
            'Secret-Key' => $cfg['secret_key'],
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    /**
     * Service health check (no credentials required).
     */
    public function ping(?array $override = null): array
    {
        $cfg = $this->getConfig($override);
        try {
            $res = Http::timeout(6)->connectTimeout(4)->get($cfg['base_url'] . '/ping');
            return [
                'success' => $res->successful(),
                'status' => $res->status(),
                'body' => $res->json() ?? $res->body(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 0,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check current merchant balance (also verifies API Key + Secret Key).
     */
    public function getBalance(?array $override = null): array
    {
        $cfg = $this->getConfig($override);
        if ($cfg['api_key'] === '' || $cfg['secret_key'] === '') {
            return [
                'success' => false,
                'balance' => null,
                'message' => 'Steadfast API Key and Secret Key are required.',
                'raw' => null,
            ];
        }

        try {
            $res = Http::withHeaders($this->authHeaders($cfg))
                ->timeout(8)
                ->connectTimeout(4)
                ->get($cfg['base_url'] . '/get_balance');

            $data = $res->json();

            // Never retry on 401/429 to avoid Steadfast 60-min IP lockout.
            if ($res->status() === 401) {
                return [
                    'success' => false,
                    'balance' => null,
                    'message' => 'Invalid Steadfast API Key or Secret Key (401 Unauthorized). Fix keys before retrying.',
                    'raw' => $data,
                ];
            }

            if ($res->status() === 429) {
                return [
                    'success' => false,
                    'balance' => null,
                    'message' => 'Steadfast rate limit / temporary lockout reached (429). Please wait before retrying.',
                    'raw' => $data,
                ];
            }

            if ($res->successful() && (int) ($data['status'] ?? 200) === 200) {
                $balance = isset($data['current_balance']) ? (float) $data['current_balance'] : null;
                return [
                    'success' => true,
                    'balance' => $balance,
                    'message' => 'Connected to Steadfast! Current balance: ৳' . number_format($balance ?? 0, 2),
                    'raw' => $data,
                ];
            }

            return [
                'success' => false,
                'balance' => null,
                'message' => $data['message'] ?? ('Steadfast returned HTTP ' . $res->status()),
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'balance' => null,
                'message' => 'Connection error: ' . $e->getMessage(),
                'raw' => null,
            ];
        }
    }

    /**
     * Query Steadfast /fraud_check/score/{phone} for customer delivery history.
     */
    public function fraudCheck(string $phone, int $timeout = 8): array
    {
        $defaultFailure = fn(string $error, ?array $raw = null) => [
            'available' => false,
            'has_exact_counts' => false,
            'total_parcels' => 0,
            'total_delivered' => 0,
            'total_cancelled' => 0,
            'success_rate' => null,
            'return_rate' => null,
            'fraud_reports' => 0,
            'volume_band' => null,
            'volume_range' => null,
            'fraud_categories' => [],
            'doubtful_reports' => false,
            'reasons' => [],
            'status_label' => null,
            'raw' => $raw,
            'error' => $error,
        ];

        $cfg = $this->getConfig();
        if ($cfg['api_key'] === '' || $cfg['secret_key'] === '') {
            return $defaultFailure('Steadfast API credentials not configured.');
        }

        $cleanPhone = $this->normalizePhone($phone);
        if (strlen($cleanPhone) < 10) {
            return $defaultFailure('Invalid phone number.');
        }

        try {
            $res = Http::withHeaders($this->authHeaders($cfg))
                ->timeout($timeout)
                ->connectTimeout(min(4, $timeout))
                ->get($cfg['base_url'] . '/fraud_check/score/' . urlencode($cleanPhone));

            $json = $res->json();
            if (!is_array($json)) {
                $json = null;
            }

            if (!$res->successful()) {
                $errorMsg = match ($res->status()) {
                    401 => 'Invalid Steadfast API Key or Secret Key (401).',
                    429 => 'Steadfast rate limit / lockout (429).',
                    default => $json['message'] ?? ('HTTP ' . $res->status()),
                };
                return $defaultFailure($errorMsg, $json);
            }

            $json = $json ?? [];
            if (isset($json['status']) && is_numeric($json['status']) && (int) $json['status'] !== 200) {
                return $defaultFailure(
                    $json['message'] ?? ('Steadfast API status ' . $json['status']),
                    $json
                );
            }

            $data = is_array($json['data'] ?? null) ? $json['data'] : $json;

            // Exact parcel counts (Packzy currently returns null for delivered_count/cancelled_count when volume-banded)
            $rawDelivered = $data['delivered_count'] ?? $json['delivered_count'] ?? $data['total_delivered'] ?? $json['total_delivered'] ?? null;
            $rawCancelled = $data['cancelled_count'] ?? $json['cancelled_count'] ?? $data['total_cancelled'] ?? $json['total_cancelled'] ?? null;
            $rawTotal = $data['total_parcels'] ?? $json['total_parcels'] ?? $data['total_parcel'] ?? $json['total_parcel'] ?? null;

            $hasExactCounts = ($rawDelivered !== null || $rawCancelled !== null || $rawTotal !== null);
            $totalDelivered = $rawDelivered !== null ? (int) $rawDelivered : 0;
            $totalCancelled = $rawCancelled !== null ? (int) $rawCancelled : 0;
            $totalParcels = $rawTotal !== null ? (int) $rawTotal : ($totalDelivered + $totalCancelled);

            // Fraud reports count (supports total_reports, total_fraud_reports, fraud_reports_count, fraud_reports, unresolved_reports)
            $rawReports = $data['total_reports']
                ?? $json['total_reports']
                ?? $data['total_fraud_reports']
                ?? $json['total_fraud_reports']
                ?? $data['fraud_reports_count']
                ?? $json['fraud_reports_count']
                ?? $data['fraud_reports']
                ?? $json['fraud_reports']
                ?? $data['unresolved_reports']
                ?? $json['unresolved_reports']
                ?? 0;
            $fraudReports = is_array($rawReports) ? count($rawReports) : (int) $rawReports;

            // Success / delivery rate (0-100 scale, preserves exact 0)
            $successRate = null;
            foreach ([
                $data['delivery_ratio'] ?? $json['delivery_ratio'] ?? null,
                $data['delivered_percentage'] ?? $json['delivered_percentage'] ?? null,
                $data['delivery_success_rate'] ?? $json['delivery_success_rate'] ?? null,
                $data['delivery_rate'] ?? $json['delivery_rate'] ?? null,
                $data['success_rate'] ?? $json['success_rate'] ?? null,
                $data['score'] ?? $json['score'] ?? null,
            ] as $candidate) {
                $parsed = $this->parsePercentValue($candidate);
                if ($parsed !== null) {
                    $successRate = $parsed;
                    break;
                }
            }
            if ($successRate === null && $totalParcels > 0) {
                $successRate = round(($totalDelivered / $totalParcels) * 100, 2);
            }

            // Return / cancellation rate (0-100 scale, preserves exact 0)
            $returnRate = null;
            foreach ([
                $data['return_ratio'] ?? $json['return_ratio'] ?? null,
                $data['cancellation_ratio'] ?? $json['cancellation_ratio'] ?? null,
                $data['return_percentage'] ?? $json['return_percentage'] ?? null,
                $data['cancel_rate'] ?? $json['cancel_rate'] ?? null,
                $data['cancellation_rate'] ?? $json['cancellation_rate'] ?? null,
            ] as $candidate) {
                $parsed = $this->parsePercentValue($candidate);
                if ($parsed !== null) {
                    $returnRate = $parsed;
                    break;
                }
            }
            if ($returnRate === null && $totalParcels > 0) {
                $returnRate = round(($totalCancelled / $totalParcels) * 100, 2);
            } elseif ($returnRate === null && $successRate !== null) {
                $returnRate = round(max(0, 100 - $successRate), 2);
            }

            // Volume band & range
            $rawVolumeBand = $data['volume_band'] ?? $json['volume_band'] ?? null;
            $volumeBand = (is_string($rawVolumeBand) && trim($rawVolumeBand) !== '') ? trim($rawVolumeBand) : null;

            $rawVolumeRange = $data['volume_range'] ?? $json['volume_range'] ?? null;
            $volumeRange = (is_string($rawVolumeRange) && trim($rawVolumeRange) !== '') ? trim($rawVolumeRange) : null;

            // Fraud categories (keep only positive numeric entries)
            $rawCategories = $data['fraud_categories'] ?? $json['fraud_categories'] ?? [];
            $fraudCategories = [];
            if (is_array($rawCategories)) {
                foreach ($rawCategories as $catKey => $catVal) {
                    if (is_string($catKey) && is_numeric($catVal) && (int) $catVal > 0) {
                        $fraudCategories[$catKey] = (int) $catVal;
                    }
                }
            }

            $doubtfulReports = (bool) ($data['doubtful_reports'] ?? $json['doubtful_reports'] ?? false);

            $rawReasons = $data['reasons'] ?? $json['reasons'] ?? [];
            $reasons = [];
            if (is_array($rawReasons)) {
                foreach ($rawReasons as $reason) {
                    if (is_string($reason) && trim($reason) !== '') {
                        $reasons[] = trim($reason);
                    }
                }
            }

            $statusLabel = null;
            $rawLevel = $data['level'] ?? $json['level'] ?? null;
            if (is_string($rawLevel) && trim($rawLevel) !== '') {
                $statusLabel = trim($rawLevel);
            } elseif (isset($json['status']) && is_string($json['status']) && trim($json['status']) !== '') {
                $statusLabel = trim($json['status']);
            }

            return [
                'available' => true,
                'has_exact_counts' => $hasExactCounts,
                'total_parcels' => $totalParcels,
                'total_delivered' => $totalDelivered,
                'total_cancelled' => $totalCancelled,
                'success_rate' => $successRate,
                'return_rate' => $returnRate,
                'fraud_reports' => $fraudReports,
                'volume_band' => $volumeBand,
                'volume_range' => $volumeRange,
                'fraud_categories' => $fraudCategories,
                'doubtful_reports' => $doubtfulReports,
                'reasons' => $reasons,
                'status_label' => $statusLabel,
                'raw' => $json,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('Steadfast fraudCheck failed: ' . $e->getMessage());
            return $defaultFailure($e->getMessage());
        }
    }

    public function buildOrderPayload(Order $order): array
    {
        $order->loadMissing('items');

        $itemsDesc = $order->items->map(function ($item) {
            return $item->quantity > 1
                ? ($item->product_name . ' x' . $item->quantity)
                : $item->product_name;
        })->implode(', ');

        $address = trim((string) $order->address);
        if (!empty($order->city) && !str_contains(strtolower($address), strtolower($order->city))) {
            $address = trim($address . ', ' . $order->city, ', ');
        }

        $noteParts = array_filter([
            $order->notes ? trim($order->notes) : null,
            $itemsDesc !== '' ? ('Items: ' . $itemsDesc) : null,
        ]);

        return [
            'invoice' => $this->sanitizeText($order->order_number, 100),
            'recipient_name' => $this->sanitizeText($order->name ?: 'Customer', 100),
            'recipient_phone' => $this->sanitizeText($this->normalizePhone((string) $order->phone), 40),
            'recipient_address' => $this->sanitizeText($address ?: 'Bangladesh', 490),
            'cod_amount' => round((float) $order->total, 2),
            'note' => $this->sanitizeText(implode(' | ', $noteParts), 480),
            'item_description' => $this->sanitizeText($itemsDesc, 250),
        ];
    }

    /**
     * Book a single order with Steadfast (/create_order).
     */
    public function createOrder(Order $order): array
    {
        $cfg = $this->getConfig();
        if ($cfg['api_key'] === '' || $cfg['secret_key'] === '') {
            return [
                'success' => false,
                'message' => 'Steadfast API Key and Secret Key are not configured in Settings → Courier & Fraud.',
            ];
        }

        $payload = $this->buildOrderPayload($order);

        try {
            $res = Http::withHeaders($this->authHeaders($cfg))
                ->timeout(12)
                ->connectTimeout(5)
                ->post($cfg['base_url'] . '/create_order', $payload);

            $data = $res->json() ?? [];

            if ($res->successful() && (int) ($data['status'] ?? 0) === 200 && !empty($data['consignment'])) {
                $consignment = $data['consignment'];
                $update = [
                    'courier_provider' => 'steadfast',
                    'courier_consignment_id' => isset($consignment['consignment_id']) ? (string) $consignment['consignment_id'] : null,
                    'courier_tracking_code' => isset($consignment['tracking_code']) ? (string) $consignment['tracking_code'] : null,
                    'courier_status' => $consignment['status'] ?? 'in_review',
                    'courier_booked_at' => now(),
                    'courier_status_updated_at' => now(),
                    'courier_response' => $data,
                ];
                if (in_array($order->status, ['pending', 'processing', 'confirm'], true)) {
                    $update['status'] = 'shipped';
                }
                $order->update($update);

                return [
                    'success' => true,
                    'message' => "Booked with Steadfast (CID: {$update['courier_consignment_id']}, Tracking: {$update['courier_tracking_code']}).",
                    'data' => $consignment,
                ];
            }

            $errMsg = $data['message'] ?? '';
            if (!empty($data['errors']) && is_array($data['errors'])) {
                $errMsg = collect($data['errors'])->flatten()->implode(' ');
            }
            if ($errMsg === '') {
                $errMsg = 'Steadfast returned HTTP ' . $res->status();
            }

            return ['success' => false, 'message' => $errMsg, 'data' => $data];
        } catch (\Throwable $e) {
            Log::error('Steadfast createOrder exception: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Steadfast error: ' . $e->getMessage()];
        }
    }

    /**
     * Book multiple orders with Steadfast (/create_order/bulk-order), chunked up to 500 per request.
     */
    public function createBulkOrders(Collection $orders): array
    {
        $cfg = $this->getConfig();
        if ($cfg['api_key'] === '' || $cfg['secret_key'] === '') {
            return [
                'booked' => 0,
                'failed' => $orders->count(),
                'skipped' => 0,
                'errors' => ['Steadfast API Key and Secret Key are not configured.'],
            ];
        }

        $booked = 0;
        $failed = 0;
        $skipped = 0;
        $errors = [];

        $eligible = $orders->filter(function (Order $order) use (&$skipped) {
            if (!empty($order->courier_consignment_id)) {
                $skipped++;
                return false;
            }
            return true;
        })->values();

        foreach ($eligible->chunk(500) as $chunk) {
            $payloadItems = [];
            $orderMap = [];
            foreach ($chunk as $order) {
                $item = $this->buildOrderPayload($order);
                $payloadItems[] = $item;
                $orderMap[$item['invoice']] = $order;
            }

            try {
                $res = Http::withHeaders($this->authHeaders($cfg))
                    ->timeout(25)
                    ->connectTimeout(5)
                    ->post($cfg['base_url'] . '/create_order/bulk-order', [
                        'data' => json_encode($payloadItems),
                    ]);

                $json = $res->json() ?? [];
                if (!$res->successful()) {
                    $failed += $chunk->count();
                    $errors[] = $json['message'] ?? ('Steadfast bulk API returned HTTP ' . $res->status());
                    continue;
                }

                $rows = is_array($json['data'] ?? null) ? $json['data'] : [];
                if (empty($rows)) {
                    $failed += $chunk->count();
                    $errors[] = $json['message'] ?? 'Steadfast returned an empty bulk response.';
                    continue;
                }

                foreach ($rows as $row) {
                    $invoice = (string) ($row['invoice'] ?? '');
                    $rowStatus = strtolower((string) ($row['status'] ?? ''));
                    $order = $orderMap[$invoice] ?? null;

                    if ($order && ($rowStatus === 'success' || !empty($row['consignment_id']))) {
                        $update = [
                            'courier_provider' => 'steadfast',
                            'courier_consignment_id' => isset($row['consignment_id']) ? (string) $row['consignment_id'] : null,
                            'courier_tracking_code' => isset($row['tracking_code']) ? (string) $row['tracking_code'] : null,
                            'courier_status' => 'in_review',
                            'courier_booked_at' => now(),
                            'courier_status_updated_at' => now(),
                            'courier_response' => $row,
                        ];
                        if (in_array($order->status, ['pending', 'processing', 'confirm'], true)) {
                            $update['status'] = 'shipped';
                        }
                        $order->update($update);
                        $booked++;
                    } else {
                        $failed++;
                        $errors[] = ($invoice !== '' ? "#{$invoice}: " : '') . ($row['message'] ?? $row['status'] ?? 'Failed');
                    }
                }
            } catch (\Throwable $e) {
                $failed += $chunk->count();
                $errors[] = 'Steadfast bulk exception: ' . $e->getMessage();
            }
        }

        return compact('booked', 'failed', 'skipped', 'errors');
    }

    /**
     * Poll current parcel status by consignment ID or invoice number.
     */
    public function syncOrderStatus(Order $order): array
    {
        $cfg = $this->getConfig();
        if ($cfg['api_key'] === '' || $cfg['secret_key'] === '') {
            return ['success' => false, 'message' => 'Steadfast API credentials are not configured.'];
        }

        $endpoint = !empty($order->courier_consignment_id)
            ? '/status_by_cid/' . urlencode($order->courier_consignment_id)
            : '/status_by_invoice/' . urlencode($order->order_number);

        try {
            $res = Http::withHeaders($this->authHeaders($cfg))
                ->timeout(8)
                ->connectTimeout(4)
                ->get($cfg['base_url'] . $endpoint);

            $data = $res->json() ?? [];
            if ($res->successful() && isset($data['delivery_status'])) {
                $courierStatus = (string) $data['delivery_status'];
                $order->update([
                    'courier_provider' => 'steadfast',
                    'courier_status' => $courierStatus,
                    'courier_status_updated_at' => now(),
                ]);

                $mapped = self::mapToOrderStatus($courierStatus);
                return [
                    'success' => true,
                    'courier_status' => $courierStatus,
                    'mapped_status' => $mapped,
                    'message' => "Steadfast status synced: {$courierStatus}",
                ];
            }

            return [
                'success' => false,
                'message' => $data['message'] ?? ('Steadfast returned HTTP ' . $res->status()),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Sync error: ' . $e->getMessage()];
        }
    }

    /**
     * Map Steadfast delivery status to internal Order status safely.
     * Per Steadfast docs, *_approval_pending states are NOT final — never settle books on them.
     */
    public static function mapToOrderStatus(string $deliveryStatus): ?string
    {
        return match (strtolower(trim($deliveryStatus))) {
            'delivered', 'partial_delivered' => 'delivered',
            'cancelled', 'canceled', 'returned', 'cancelled_return_proccessing', 'cancelled_return_processing', 'cancelled_return_rider_assigned', 'cancelled_return_received' => 'cancelled',
            default => null,
        };
    }
}
