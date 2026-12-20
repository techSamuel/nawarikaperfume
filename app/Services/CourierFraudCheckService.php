<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CourierFraudCheckService
{
    public function __construct(
        private SteadfastService $steadfast,
        private ?PathaoService $pathao = null,
        private ?RedxService $redx = null
    ) {
        $this->pathao ??= app(PathaoService::class);
        $this->redx ??= app(RedxService::class);
    }

    /**
     * Run fraud & delivery success check across Steadfast official API,
     * Pathao merchant API, RedX API, optional third-party multi-courier
     * aggregator (e.g. BDCourier / FraudBD / SmartPOSBD), and internal store history.
     */
    public function checkOrder(Order $order, int $timeout = 8): array
    {
        try {
            $phone = $this->steadfast->normalizePhone((string) $order->phone);

            $baseEntry = [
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
                'error' => null,
            ];

            $enabledFlags = Setting::whereIn('key', [
                'steadfast_enabled',
                'pathao_enabled',
                'redx_enabled',
            ])->pluck('value', 'key')->toArray();

            $steadfastEnabled = ($enabledFlags['steadfast_enabled'] ?? '0') === '1';
            $pathaoEnabled = ($enabledFlags['pathao_enabled'] ?? '0') === '1';
            $redxEnabled = ($enabledFlags['redx_enabled'] ?? '0') === '1';

            $couriers = [];

            // 1. Official Steadfast fraud score lookup (only when enabled)
            if ($steadfastEnabled) {
                $couriers['steadfast'] = array_merge($baseEntry, ['source' => 'Steadfast API']);
                if ($this->steadfast->isConfigured()) {
                    $sf = $this->steadfast->fraudCheck($phone, $timeout);
                    $couriers['steadfast'] = array_merge($couriers['steadfast'], $sf, ['source' => 'Steadfast Packzy API']);
                } else {
                    $couriers['steadfast']['error'] = 'Steadfast API keys not configured.';
                }
            }

            // 2. Direct Pathao merchant customer success lookup (only when enabled)
            if ($pathaoEnabled) {
                $couriers['pathao'] = array_merge($baseEntry, ['source' => 'Not available via official Pathao API']);
                if ($this->pathao->isMerchantLoginConfigured()) {
                    $pt = $this->pathao->fraudCheck($phone, $timeout);
                    $couriers['pathao'] = array_merge($couriers['pathao'], $pt, ['source' => 'Pathao Merchant API']);
                } else {
                    $couriers['pathao']['error'] = 'Pathao merchant login not configured.';
                }
            }

            // 3. Direct RedX customer delivery/return rate lookup (only when enabled)
            if ($redxEnabled) {
                $couriers['redx'] = array_merge($baseEntry, ['source' => 'Not available via official RedX API']);
                if ($this->redx->isFraudConfigured()) {
                    $rx = $this->redx->fraudCheck($phone, $timeout);
                    $couriers['redx'] = array_merge($couriers['redx'], $rx, ['source' => 'RedX API']);
                } else {
                    $couriers['redx']['error'] = 'RedX API token / merchant login not configured.';
                }
            }

            $couriers['store_history'] = array_merge($baseEntry, [
                'available' => true,
                'has_exact_counts' => true,
                'source' => 'Internal Store History',
            ]);

            // 4. Optional external multi-courier aggregator (fills any courier not yet available)
            $aggUrl = trim((string) Setting::get('fraud_check_provider_url', ''));
            $aggKey = trim((string) Setting::get('fraud_check_provider_key', ''));
            if ($aggUrl !== '' && $aggKey !== '' && strlen($phone) >= 10) {
                $this->mergeAggregatorData($couriers, $aggUrl, $aggKey, $phone, $timeout);
            }

            // 5. Internal store history grouped by phone (tracks repeat buyers across Steadfast/Pathao/RedX)
            $historyOrders = Order::where('id', '!=', $order->id)
                ->where(function ($q) use ($phone, $order) {
                    $q->where('phone', $phone)
                      ->orWhere('phone', $order->phone);
                    if (strlen($phone) === 11 && str_starts_with($phone, '01')) {
                        $q->orWhere('phone', '88' . $phone);
                    }
                })
                ->get(['status', 'courier_provider']);

            $storeDelivered = $historyOrders->where('status', 'delivered')->count();
            $storeCancelled = $historyOrders->where('status', 'cancelled')->count();
            $storeTotal = $storeDelivered + $storeCancelled;
            $couriers['store_history']['total_parcels'] = $storeTotal;
            $couriers['store_history']['total_delivered'] = $storeDelivered;
            $couriers['store_history']['total_cancelled'] = $storeCancelled;
            if ($storeTotal > 0) {
                $couriers['store_history']['success_rate'] = round(($storeDelivered / $storeTotal) * 100, 2);
                $couriers['store_history']['return_rate'] = round(($storeCancelled / $storeTotal) * 100, 2);
            }

            // 4. Aggregate overall risk score across all available sources
            $totalParcels = 0;
            $totalDelivered = 0;
            $totalCancelled = 0;
            $fraudReports = 0;

            foreach ($couriers as $c) {
                if (!empty($c['available'])) {
                    $totalParcels += (int) ($c['total_parcels'] ?? 0);
                    $totalDelivered += (int) ($c['total_delivered'] ?? 0);
                    $totalCancelled += (int) ($c['total_cancelled'] ?? 0);
                    $fraudReports += (int) ($c['fraud_reports'] ?? 0);
                }
            }

            $sf = $couriers['steadfast'] ?? [];
            $sfRatioOnly = !empty($sf['available']) && empty($sf['has_exact_counts']) && ($sf['success_rate'] ?? null) !== null;

            $successRate = null;
            $returnRate = null;

            if ($sfRatioOnly) {
                if ($totalParcels === 0) {
                    $successRate = round((float) $sf['success_rate'], 2);
                    $returnRate = $sf['return_rate'] !== null
                        ? round((float) $sf['return_rate'], 2)
                        : round(max(0, 100 - $successRate), 2);
                } else {
                    $sfWeight = $this->estimateVolumeWeight($sf['volume_range'] ?? null, $sf['volume_band'] ?? null);
                    $exactSuccessPct = ($totalDelivered / $totalParcels) * 100;
                    $exactReturnPct = ($totalCancelled / $totalParcels) * 100;
                    $sfReturnPct = $sf['return_rate'] !== null ? (float) $sf['return_rate'] : max(0, 100 - (float) $sf['success_rate']);

                    $successRate = round((($exactSuccessPct * $totalParcels) + ((float) $sf['success_rate'] * $sfWeight)) / ($totalParcels + $sfWeight), 2);
                    $returnRate = round((($exactReturnPct * $totalParcels) + ($sfReturnPct * $sfWeight)) / ($totalParcels + $sfWeight), 2);
                }
            } elseif ($totalParcels > 0) {
                $successRate = round(($totalDelivered / $totalParcels) * 100, 2);
                $returnRate = round(($totalCancelled / $totalParcels) * 100, 2);
            } elseif (!empty($sf['available']) && $sf['success_rate'] !== null) {
                $successRate = round((float) $sf['success_rate'], 2);
                $returnRate = $sf['return_rate'] !== null
                    ? round((float) $sf['return_rate'], 2)
                    : round(max(0, 100 - $successRate), 2);
            }

            $volumeBand = $sf['volume_band'] ?? null;
            $volumeRange = $sf['volume_range'] ?? null;
            $fraudCategories = is_array($sf['fraud_categories'] ?? null) ? $sf['fraud_categories'] : [];
            $doubtfulReports = (bool) ($sf['doubtful_reports'] ?? false);
            $reasons = is_array($sf['reasons'] ?? null) ? $sf['reasons'] : [];
            $statusLabel = $sf['status_label'] ?? null;

            $riskLevel = $this->classifyRiskLevel(
                $totalParcels,
                $totalCancelled,
                $successRate,
                $returnRate,
                $fraudReports,
                $statusLabel,
                $doubtfulReports
            );

            $providerErrors = [];
            foreach (['steadfast', 'pathao', 'redx'] as $pk) {
                if (!isset($couriers[$pk])) {
                    continue;
                }
                $err = $couriers[$pk]['error'] ?? null;
                if (is_string($err) && $err !== '' && !str_contains(strtolower($err), 'not configured')) {
                    $providerErrors[$pk] = $err;
                }
            }

            $result = [
                'phone' => $phone,
                'risk_level' => $riskLevel,
                'risk_label' => match ($riskLevel) {
                    'high' => 'HIGH RISK',
                    'medium' => 'MEDIUM RISK',
                    'low' => 'LOW RISK (SAFE)',
                    default => 'NEW CUSTOMER',
                },
                'summary' => [
                    'has_exact_counts' => $totalParcels > 0,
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
                ],
                'couriers' => $couriers,
                'steadfast_error' => $couriers['steadfast']['error'] ?? null,
                'provider_errors' => $providerErrors,
                'db_error' => null,
                'checked_at' => now()->toIso8601String(),
            ];

            $order->fraud_risk_score = $successRate;
            $order->fraud_risk_level = $riskLevel;
            $order->fraud_check_data = $result;
            $order->fraud_checked_at = now();

            try {
                $order->save();
            } catch (\Throwable $dbEx) {
                Log::error("Failed saving fraud check for order #{$order->order_number}: " . $dbEx->getMessage());
                $result['db_error'] = $dbEx->getMessage();
            }

            return $result;
        } catch (\Throwable $e) {
            Log::error("CourierFraudCheckService failed for order #{$order->order_number}: " . $e->getMessage());
            return [
                'risk_level' => 'new',
                'risk_label' => 'CHECK UNAVAILABLE',
                'summary' => [
                    'total_parcels' => 0,
                    'total_delivered' => 0,
                    'total_cancelled' => 0,
                    'success_rate' => null,
                    'return_rate' => null,
                    'fraud_reports' => 0,
                ],
                'couriers' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    private function mergeAggregatorData(array &$couriers, string $url, string $apiKey, string $phone, int $timeout = 8): void
    {
        try {
            $res = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->connectTimeout(min(4, $timeout))
                ->post($url, ['phone' => $phone]);

            if (!$res->successful()) {
                Log::warning('External fraud aggregator returned HTTP ' . $res->status());
                return;
            }

            $json = $res->json() ?? [];
            $courierData = $json['courierData'] ?? $json['data'] ?? $json['response'] ?? [];
            if (!is_array($courierData)) {
                return;
            }

            foreach (['steadfast', 'pathao', 'redx'] as $provider) {
                if (!empty($couriers[$provider]['available'])) {
                    continue;
                }
                $rawEntry = $courierData[$provider] ?? null;
                if (!is_array($rawEntry)) {
                    continue;
                }
                $entry = is_array($rawEntry['data'] ?? null) ? $rawEntry['data'] : $rawEntry;

                $delivered = (int) ($entry['success_parcel'] ?? $entry['total_delivered'] ?? $entry['delivered'] ?? $entry['success'] ?? 0);
                $cancelled = (int) ($entry['cancelled_parcel'] ?? $entry['cancel_parcel'] ?? $entry['total_cancelled'] ?? $entry['cancelled'] ?? $entry['cancel'] ?? 0);
                $total = (int) ($entry['total_parcel'] ?? $entry['total_parcels'] ?? $entry['total'] ?? ($delivered + $cancelled));
                $reports = is_array($entry['fraud_reports'] ?? null)
                    ? count($entry['fraud_reports'])
                    : (int) ($entry['fraud_reports'] ?? $entry['total_reports'] ?? 0);

                $successRate = null;
                $rawSuccess = $entry['success_ratio'] ?? $entry['deliveredPercentage'] ?? $entry['delivered_percentage'] ?? $entry['success_rate'] ?? null;
                if ($rawSuccess !== null && is_numeric(str_replace('%', '', (string) $rawSuccess))) {
                    $successRate = round((float) str_replace('%', '', (string) $rawSuccess), 2);
                } elseif ($total > 0) {
                    $successRate = round(($delivered / $total) * 100, 2);
                }

                $returnRate = null;
                $rawReturn = $entry['returnPercentage'] ?? $entry['return_percentage'] ?? $entry['return_rate'] ?? null;
                if ($rawReturn !== null && is_numeric(str_replace('%', '', (string) $rawReturn))) {
                    $returnRate = round((float) str_replace('%', '', (string) $rawReturn), 2);
                } elseif ($total > 0) {
                    $returnRate = round(($cancelled / $total) * 100, 2);
                } elseif ($successRate !== null) {
                    $returnRate = round(max(0, 100 - $successRate), 2);
                }

                $couriers[$provider] = [
                    'available' => true,
                    'has_exact_counts' => true,
                    'total_parcels' => $total,
                    'total_delivered' => $delivered,
                    'total_cancelled' => $cancelled,
                    'success_rate' => $successRate,
                    'return_rate' => $returnRate,
                    'fraud_reports' => $reports,
                    'volume_band' => null,
                    'volume_range' => null,
                    'fraud_categories' => [],
                    'doubtful_reports' => false,
                    'reasons' => [],
                    'status_label' => null,
                    'source' => 'External Aggregator API',
                    'error' => null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('External fraud aggregator failed: ' . $e->getMessage());
        }
    }

    private function estimateVolumeWeight(?string $volumeRange, ?string $volumeBand): int
    {
        if (is_string($volumeRange) && preg_match('/(\d+)/', $volumeRange, $m)) {
            return max(1, (int) $m[1]);
        }
        return match (strtolower(trim((string) $volumeBand))) {
            'high' => 25,
            'medium' => 10,
            'low' => 3,
            default => 5,
        };
    }

    private function classifyRiskLevel(
        int $totalParcels,
        int $totalCancelled,
        ?float $successRate,
        ?float $returnRate,
        int $fraudReports,
        ?string $statusLabel = null,
        bool $doubtfulReports = false
    ): string {
        if ($fraudReports > 0 || $doubtfulReports) {
            return 'high';
        }

        $label = strtolower(trim((string) $statusLabel));
        if (in_array($label, ['high', 'high_risk', 'risky', 'fraud'], true)) {
            return 'high';
        }

        if ($successRate !== null) {
            if ($successRate < 60.0) {
                return 'high';
            }
            if ($successRate < 80.0) {
                return 'medium';
            }
            return 'low';
        }

        if ($totalCancelled >= 3 && $returnRate !== null && $returnRate >= 40.0) {
            return 'high';
        }

        if (in_array($label, ['medium', 'moderate', 'medium_risk'], true)) {
            return 'medium';
        }
        if (in_array($label, ['low', 'safe', 'low_risk'], true)) {
            return 'low';
        }

        return 'new';
    }
}
