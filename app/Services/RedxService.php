<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RedxService
{
    public const PROD_BASE_URL = 'https://openapi.redx.com.bd/v1.0.0-beta';
    public const SANDBOX_BASE_URL = 'https://sandbox.redx.com.bd/v1.0.0-beta';
    public const DEFAULT_FRAUD_BASE_URL = 'https://redx.com.bd';
    public const DEFAULT_AUTH_BASE_URL = 'https://api.redx.com.bd';

    public function getConfig(?array $override = null): array
    {
        $settings = Setting::whereIn('key', [
            'redx_enabled',
            'redx_environment',
            'redx_base_url',
            'redx_api_token',
            'redx_pickup_store_id',
            'redx_webhook_secret',
            'redx_fraud_base_url',
            'redx_phone',
            'redx_password',
        ])->pluck('value', 'key')->toArray();

        if ($override) {
            foreach ($override as $k => $v) {
                if ($v !== null && $v !== '') {
                    $settings[$k] = $v;
                }
            }
        }

        $env = ($settings['redx_environment'] ?? 'production') === 'sandbox' ? 'sandbox' : 'production';
        $customBaseUrl = rtrim(trim((string) ($settings['redx_base_url'] ?? '')), '/');
        $baseUrl = $customBaseUrl !== ''
            ? $customBaseUrl
            : ($env === 'sandbox' ? self::SANDBOX_BASE_URL : self::PROD_BASE_URL);

        $fraudBaseUrl = rtrim(trim((string) ($settings['redx_fraud_base_url'] ?? '')), '/');
        if ($fraudBaseUrl === '') {
            $fraudBaseUrl = self::DEFAULT_FRAUD_BASE_URL;
        }

        return [
            'enabled' => ($settings['redx_enabled'] ?? '0') === '1',
            'environment' => $env,
            'base_url' => $baseUrl,
            'api_token' => trim((string) ($settings['redx_api_token'] ?? '')),
            'pickup_store_id' => trim((string) ($settings['redx_pickup_store_id'] ?? '')),
            'webhook_secret' => trim((string) ($settings['redx_webhook_secret'] ?? '')),
            'fraud_base_url' => $fraudBaseUrl,
            'phone' => trim((string) ($settings['redx_phone'] ?? '')),
            'password' => (string) ($settings['redx_password'] ?? ''),
        ];
    }

    public function isConfigured(?array $override = null): bool
    {
        $cfg = $this->getConfig($override);
        return $cfg['api_token'] !== '';
    }

    public function isFraudConfigured(?array $override = null): bool
    {
        $cfg = $this->getConfig($override);
        return ($cfg['phone'] !== '' && $cfg['password'] !== '') || $cfg['api_token'] !== '';
    }

    public function normalizePhone(string $phone): string
    {
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $digits = preg_replace('/[^0-9]/', '', str_replace($bn, $en, $phone));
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

    public function toInternationalPhone(string $phone): string
    {
        $clean = $this->normalizePhone($phone);
        if (str_starts_with($clean, '01') && strlen($clean) === 11) {
            return '88' . $clean;
        }
        return $clean;
    }

    /**
     * Test RedX OpenAPI connection by fetching pickup stores (/pickup/stores).
     */
    public function testConnection(?array $override = null): array
    {
        $cfg = $this->getConfig($override);
        if ($cfg['api_token'] === '') {
            return [
                'success' => false,
                'stores' => [],
                'message' => 'RedX API Access Token is required.',
            ];
        }

        try {
            $res = Http::withHeaders([
                'API-ACCESS-TOKEN' => 'Bearer ' . $cfg['api_token'],
                'Accept' => 'application/json',
            ])
                ->timeout(10)
                ->connectTimeout(5)
                ->get($cfg['base_url'] . '/pickup/stores');

            $data = $res->json() ?? [];
            if ($res->successful()) {
                $stores = $data['pickup_stores'] ?? $data['stores'] ?? $data['data'] ?? [];
                $stores = is_array($stores) ? $stores : [];
                return [
                    'success' => true,
                    'stores' => $stores,
                    'message' => 'Connected to RedX! Found ' . count($stores) . ' pickup store(s).',
                ];
            }

            return [
                'success' => false,
                'stores' => [],
                'message' => $data['message'] ?? ('RedX returned HTTP ' . $res->status()),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'stores' => [],
                'message' => 'RedX connection error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Authenticate RedX merchant account for customer delivery/return rate lookup.
     */
    public function getMerchantToken(bool $forceRefresh = false, ?array $override = null): array
    {
        $cfg = $this->getConfig($override);
        if ($cfg['phone'] === '' || $cfg['password'] === '') {
            return [
                'success' => false,
                'token' => null,
                'message' => 'RedX merchant phone & password not configured.',
            ];
        }

        $cacheKey = 'redx_merchant_token_' . md5($cfg['phone']);
        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return ['success' => true, 'token' => $cached, 'message' => 'Using cached RedX token.'];
            }
        }

        try {
            $res = Http::acceptJson()
                ->asJson()
                ->timeout(10)
                ->connectTimeout(5)
                ->post(self::DEFAULT_AUTH_BASE_URL . '/v1/auth/login', [
                    'phone' => $this->toInternationalPhone($cfg['phone']),
                    'password' => $cfg['password'],
                ]);

            $data = $res->json() ?? [];
            $token = ($data['data']['accessToken'] ?? null)
                ?? ($data['accessToken'] ?? null)
                ?? ($data['token'] ?? null)
                ?? ($data['data']['token'] ?? null);

            if ($res->successful() && is_string($token) && $token !== '') {
                Cache::put($cacheKey, $token, 21600);
                return ['success' => true, 'token' => $token, 'message' => 'RedX merchant token issued.'];
            }

            return [
                'success' => false,
                'token' => null,
                'message' => $data['message'] ?? ('RedX merchant login failed (HTTP ' . $res->status() . ').'),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'token' => null,
                'message' => 'RedX merchant login error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check customer delivery & return rate via RedX merchant endpoint.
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
        if (!$this->isFraudConfigured()) {
            return $defaultFailure('RedX API token / merchant login not configured.');
        }

        $cleanPhone = $this->normalizePhone($phone);
        if (strlen($cleanPhone) < 10) {
            return $defaultFailure('Invalid phone number.');
        }
        $intlPhone = $this->toInternationalPhone($cleanPhone);

        $useMerchantLogin = ($cfg['phone'] !== '' && $cfg['password'] !== '');
        if ($useMerchantLogin) {
            $auth = $this->getMerchantToken();
            if (!$auth['success']) {
                return $defaultFailure($auth['message']);
            }
            $token = $auth['token'];
        } else {
            $token = $cfg['api_token'];
        }

        $endpoint = $cfg['fraud_base_url'] . '/api/redx_se/admin/parcel/customer-success-return-rate';

        try {
            $res = Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
                'API-ACCESS-TOKEN' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->connectTimeout(min(4, $timeout))
                ->get($endpoint, ['phoneNumber' => $intlPhone]);

            if ($res->status() === 401 && $useMerchantLogin) {
                $auth = $this->getMerchantToken(true);
                if (!$auth['success']) {
                    return $defaultFailure($auth['message']);
                }
                $token = $auth['token'];
                $res = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $token,
                    'API-ACCESS-TOKEN' => 'Bearer ' . $token,
                    'Accept' => 'application/json',
                ])
                    ->timeout($timeout)
                    ->connectTimeout(min(4, $timeout))
                    ->get($endpoint, ['phoneNumber' => $intlPhone]);
            }

            $json = $res->json();
            if (!is_array($json)) {
                $json = null;
            }

            if (!$res->successful()) {
                return $defaultFailure($json['message'] ?? ('RedX HTTP ' . $res->status()), $json);
            }

            $json = $json ?? [];
            $data = is_array($json['data'] ?? null) ? $json['data'] : $json;

            $rawDelivered = $data['deliveredParcels'] ?? $data['delivered_parcels'] ?? $data['total_delivered'] ?? $data['success_parcel'] ?? null;
            $rawTotal = $data['totalParcels'] ?? $data['total_parcels'] ?? $data['total_parcel'] ?? null;
            $rawCancelled = $data['cancelledParcels']
                ?? $data['returnedParcels']
                ?? $data['total_cancelled']
                ?? $data['cancelled_parcel']
                ?? (($rawTotal !== null && $rawDelivered !== null) ? max(0, (int) $rawTotal - (int) $rawDelivered) : null);

            $hasExactCounts = ($rawTotal !== null || $rawDelivered !== null || $rawCancelled !== null);
            $totalDelivered = $rawDelivered !== null ? (int) $rawDelivered : 0;
            $totalCancelled = $rawCancelled !== null ? (int) $rawCancelled : 0;
            $totalParcels = $rawTotal !== null ? (int) $rawTotal : ($totalDelivered + $totalCancelled);

            $returnRate = null;
            $rawReturnRate = $data['returnPercentage'] ?? $data['return_percentage'] ?? $data['return_rate'] ?? null;
            if ($rawReturnRate !== null && is_numeric(str_replace('%', '', (string) $rawReturnRate))) {
                $returnRate = round((float) str_replace('%', '', (string) $rawReturnRate), 2);
            } elseif ($totalParcels > 0) {
                $returnRate = round(($totalCancelled / $totalParcels) * 100, 2);
            }

            $successRate = null;
            $rawSuccessRate = $data['deliveryPercentage'] ?? $data['delivered_percentage'] ?? $data['success_rate'] ?? null;
            if ($rawSuccessRate !== null && is_numeric(str_replace('%', '', (string) $rawSuccessRate))) {
                $successRate = round((float) str_replace('%', '', (string) $rawSuccessRate), 2);
            } elseif ($totalParcels > 0) {
                $successRate = round(($totalDelivered / $totalParcels) * 100, 2);
            } elseif ($returnRate !== null) {
                $successRate = round(max(0, 100 - $returnRate), 2);
            }

            $rawLabel = $data['customerSegment'] ?? $data['segment'] ?? (is_string($data['status'] ?? null) ? $data['status'] : null);
            $statusLabel = (is_string($rawLabel) && trim($rawLabel) !== '') ? trim($rawLabel) : null;
            $fraudReports = (int) ($data['fraud_reports'] ?? $data['total_reports'] ?? 0);

            if (($json['success'] ?? null) === false || (!$hasExactCounts && $successRate === null && $returnRate === null && $statusLabel === null)) {
                return $defaultFailure($json['message'] ?? 'No delivery history returned.', $json);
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
                'volume_band' => null,
                'volume_range' => null,
                'fraud_categories' => [],
                'doubtful_reports' => false,
                'reasons' => [],
                'status_label' => $statusLabel,
                'raw' => $json,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('RedX fraudCheck failed: ' . $e->getMessage());
            return $defaultFailure($e->getMessage());
        }
    }
}
