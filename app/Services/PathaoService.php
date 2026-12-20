<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PathaoService
{
    public const PROD_BASE_URL = 'https://api-hermes.pathao.com';
    public const SANDBOX_BASE_URL = 'https://courier-api-sandbox.pathao.com';

    public function getConfig(?array $override = null): array
    {
        $settings = Setting::whereIn('key', [
            'pathao_enabled',
            'pathao_environment',
            'pathao_client_id',
            'pathao_client_secret',
            'pathao_username',
            'pathao_password',
            'pathao_store_id',
            'pathao_default_weight',
            'pathao_webhook_secret',
        ])->pluck('value', 'key')->toArray();

        if ($override) {
            foreach ($override as $k => $v) {
                if ($v !== null && $v !== '') {
                    $settings[$k] = $v;
                }
            }
        }

        $env = ($settings['pathao_environment'] ?? 'production') === 'sandbox' ? 'sandbox' : 'production';
        $baseUrl = $env === 'sandbox' ? self::SANDBOX_BASE_URL : self::PROD_BASE_URL;

        return [
            'enabled' => ($settings['pathao_enabled'] ?? '0') === '1',
            'environment' => $env,
            'base_url' => $baseUrl,
            'client_id' => trim((string) ($settings['pathao_client_id'] ?? '')),
            'client_secret' => trim((string) ($settings['pathao_client_secret'] ?? '')),
            'username' => trim((string) ($settings['pathao_username'] ?? '')),
            'password' => (string) ($settings['pathao_password'] ?? ''),
            'store_id' => trim((string) ($settings['pathao_store_id'] ?? '')),
            'default_weight' => max(0.1, (float) ($settings['pathao_default_weight'] ?? 0.5)),
            'webhook_secret' => trim((string) ($settings['pathao_webhook_secret'] ?? '')),
        ];
    }

    public function isConfigured(?array $override = null): bool
    {
        $cfg = $this->getConfig($override);
        return $cfg['client_id'] !== ''
            && $cfg['client_secret'] !== ''
            && $cfg['username'] !== ''
            && $cfg['password'] !== '';
    }

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        return $digits;
    }

    /**
     * Issue and cache OAuth2 access token from Pathao (/aladdin/api/v1/issue-token).
     */
    public function getAccessToken(bool $forceRefresh = false, ?array $override = null): array
    {
        $cfg = $this->getConfig($override);
        if (!$this->isConfigured($override)) {
            return [
                'success' => false,
                'token' => null,
                'message' => 'Pathao Client ID, Client Secret, Username, and Password are required.',
            ];
        }

        $cacheKey = 'pathao_access_token_' . md5($cfg['client_id'] . '|' . $cfg['environment']);
        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return ['success' => true, 'token' => $cached, 'message' => 'Using cached token.'];
            }
        }

        try {
            $res = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
                ->timeout(10)
                ->connectTimeout(5)
                ->post($cfg['base_url'] . '/aladdin/api/v1/issue-token', [
                    'client_id' => $cfg['client_id'],
                    'client_secret' => $cfg['client_secret'],
                    'username' => $cfg['username'],
                    'password' => $cfg['password'],
                    'grant_type' => 'password',
                ]);

            $data = $res->json() ?? [];
            if ($res->successful() && !empty($data['access_token'])) {
                $expiresIn = (int) ($data['expires_in'] ?? 3600);
                $ttl = min(82800, max(300, $expiresIn - 300));
                Cache::put($cacheKey, $data['access_token'], $ttl);
                return ['success' => true, 'token' => $data['access_token'], 'message' => 'Token issued.'];
            }

            return [
                'success' => false,
                'token' => null,
                'message' => $data['message'] ?? ('Pathao auth failed (HTTP ' . $res->status() . ').'),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'token' => null,
                'message' => 'Pathao auth error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Fetch merchant pickup stores list (/aladdin/api/v1/stores).
     */
    public function getStores(?array $override = null): array
    {
        $cfg = $this->getConfig($override);
        $auth = $this->getAccessToken(true, $override);
        if (!$auth['success']) {
            return [
                'success' => false,
                'stores' => [],
                'message' => $auth['message'],
            ];
        }

        try {
            $res = Http::withToken($auth['token'])
                ->acceptJson()
                ->timeout(10)
                ->get($cfg['base_url'] . '/aladdin/api/v1/stores');

            $data = $res->json() ?? [];
            if ($res->successful()) {
                $stores = $data['data']['data'] ?? $data['data'] ?? [];
                return [
                    'success' => true,
                    'stores' => is_array($stores) ? $stores : [],
                    'message' => 'Connected to Pathao! Found ' . count(is_array($stores) ? $stores : []) . ' store(s).',
                ];
            }

            return [
                'success' => false,
                'stores' => [],
                'message' => $data['message'] ?? ('Pathao returned HTTP ' . $res->status()),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'stores' => [],
                'message' => 'Pathao connection error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Create a Pathao parcel (/aladdin/api/v1/orders).
     */
    public function createOrder(Order $order): array
    {
        $cfg = $this->getConfig();
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Pathao API credentials are not configured in Settings → Courier & Fraud.',
            ];
        }
        if ($cfg['store_id'] === '') {
            return [
                'success' => false,
                'message' => 'Pathao Store ID is required in Settings → Courier & Fraud.',
            ];
        }

        $auth = $this->getAccessToken();
        if (!$auth['success']) {
            return ['success' => false, 'message' => $auth['message']];
        }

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
        if (mb_strlen($address) < 10) {
            $address = trim($address . ', Bangladesh');
        }

        $payload = [
            'store_id' => (int) $cfg['store_id'],
            'merchant_order_id' => $order->order_number,
            'recipient_name' => mb_substr(trim((string) ($order->name ?: 'Customer')), 0, 100),
            'recipient_phone' => $this->normalizePhone((string) $order->phone),
            'recipient_address' => mb_substr($address, 0, 220),
            'delivery_type' => 48,
            'item_type' => 2,
            'special_instruction' => mb_substr(trim((string) ($order->notes ?? '')), 0, 200),
            'item_quantity' => max(1, (int) $order->items->sum('quantity')),
            'item_weight' => (string) $cfg['default_weight'],
            'item_description' => mb_substr($itemsDesc ?: 'Perfume Order', 0, 200),
            'amount_to_collect' => (int) round((float) $order->total),
        ];

        try {
            $res = Http::withToken($auth['token'])
                ->acceptJson()
                ->asJson()
                ->timeout(12)
                ->connectTimeout(5)
                ->post($cfg['base_url'] . '/aladdin/api/v1/orders', $payload);

            // Retry once on expired token
            if ($res->status() === 401) {
                $auth = $this->getAccessToken(true);
                if ($auth['success']) {
                    $res = Http::withToken($auth['token'])
                        ->acceptJson()
                        ->asJson()
                        ->timeout(12)
                        ->connectTimeout(5)
                        ->post($cfg['base_url'] . '/aladdin/api/v1/orders', $payload);
                }
            }

            $data = $res->json() ?? [];
            $orderData = $data['data'] ?? [];

            if ($res->successful() && !empty($orderData['consignment_id'])) {
                $consignmentId = (string) $orderData['consignment_id'];
                $courierStatus = (string) ($orderData['order_status'] ?? 'Pending');

                $update = [
                    'courier_provider' => 'pathao',
                    'courier_consignment_id' => $consignmentId,
                    'courier_tracking_code' => $consignmentId,
                    'courier_status' => $courierStatus,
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
                    'message' => "Booked with Pathao (CID: {$consignmentId}).",
                    'data' => $orderData,
                ];
            }

            $errMsg = $data['message'] ?? '';
            if (!empty($data['errors']) && is_array($data['errors'])) {
                $errMsg .= ' ' . collect($data['errors'])->flatten()->implode(' ');
            }
            return [
                'success' => false,
                'message' => trim($errMsg) ?: ('Pathao returned HTTP ' . $res->status()),
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Pathao createOrder exception: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Pathao error: ' . $e->getMessage()];
        }
    }

    public function createBulkOrders(Collection $orders): array
    {
        $booked = 0;
        $failed = 0;
        $skipped = 0;
        $errors = [];

        foreach ($orders as $order) {
            if (!empty($order->courier_consignment_id)) {
                $skipped++;
                continue;
            }
            $result = $this->createOrder($order);
            if ($result['success']) {
                $booked++;
            } else {
                $failed++;
                $errors[] = "#{$order->order_number}: " . ($result['message'] ?? 'Failed');
            }
        }

        return compact('booked', 'failed', 'skipped', 'errors');
    }

    public function syncOrderStatus(Order $order): array
    {
        if (empty($order->courier_consignment_id)) {
            return ['success' => false, 'message' => 'Order has no Pathao consignment ID.'];
        }

        $cfg = $this->getConfig();
        $auth = $this->getAccessToken();
        if (!$auth['success']) {
            return ['success' => false, 'message' => $auth['message']];
        }

        try {
            $res = Http::withToken($auth['token'])
                ->acceptJson()
                ->timeout(8)
                ->connectTimeout(4)
                ->get($cfg['base_url'] . '/aladdin/api/v1/orders/' . urlencode($order->courier_consignment_id) . '/info');

            $data = $res->json() ?? [];
            $info = $data['data'] ?? [];
            if ($res->successful() && !empty($info['order_status'])) {
                $courierStatus = (string) $info['order_status'];
                $order->update([
                    'courier_provider' => 'pathao',
                    'courier_status' => $courierStatus,
                    'courier_status_updated_at' => now(),
                ]);

                return [
                    'success' => true,
                    'courier_status' => $courierStatus,
                    'mapped_status' => self::mapToOrderStatus((string) ($info['order_status_slug'] ?? $courierStatus)),
                    'message' => "Pathao status synced: {$courierStatus}",
                ];
            }

            return ['success' => false, 'message' => $data['message'] ?? ('Pathao returned HTTP ' . $res->status())];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Sync error: ' . $e->getMessage()];
        }
    }

    public static function mapToOrderStatus(string $status): ?string
    {
        $slug = strtolower(str_replace([' ', '-'], '_', trim($status)));
        return match ($slug) {
            'delivered', 'partial_delivery' => 'delivered',
            'return', 'returned', 'cancelled', 'delivery_failed' => 'cancelled',
            'picked', 'in_transit', 'assigned_for_delivery', 'at_the_sorting_hub', 'pickup_requested' => 'shipped',
            default => null,
        };
    }
}
