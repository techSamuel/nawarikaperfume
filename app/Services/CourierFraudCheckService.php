<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CourierFraudCheckService
{
    public function __construct(private SteadfastService $steadfast)
    {
    }

    /**
     * Run fraud & delivery success check across Steadfast official API,
     * optional third-party multi-courier aggregator (Pathao / RedX),
     * and internal store order history.
     */
    public function checkOrder(Order $order): array
    {
        try {
            $phone = $this->steadfast->normalizePhone((string) $order->phone);

            $couriers = [
                'steadfast' => [
                    'available' => false,
                    'total_parcels' => 0,
                    'total_delivered' => 0,
                    'total_cancelled' => 0,
                    'success_rate' => null,
                    'return_rate' => null,
                    'fraud_reports' => 0,
                    'source' => 'Steadfast API',
                    'error' => null,
                ],
                'pathao' => [
                    'available' => false,
                    'total_parcels' => 0,
                    'total_delivered' => 0,
                    'total_cancelled' => 0,
                    'success_rate' => null,
                    'return_rate' => null,
                    'fraud_reports' => 0,
                    'source' => 'Not available via official Pathao API',
                    'error' => null,
                ],
                'redx' => [
                    'available' => false,
                    'total_parcels' => 0,
                    'total_delivered' => 0,
                    'total_cancelled' => 0,
                    'success_rate' => null,
                    'return_rate' => null,
                    'fraud_reports' => 0,
                    'source' => 'Not available via official RedX API',
                    'error' => null,
                ],
                'store_history' => [
                    'available' => true,
                    'total_parcels' => 0,
                    'total_delivered' => 0,
                    'total_cancelled' => 0,
                    'success_rate' => null,
                    'return_rate' => null,
                    'fraud_reports' => 0,
                    'source' => 'Internal Store History',
                    'error' => null,
                ],
            ];

            // 1. Official Steadfast fraud score lookup
            if ($this->steadfast->isConfigured()) {
                $sf = $this->steadfast->fraudCheck($phone);
                $couriers['steadfast'] = array_merge($couriers['steadfast'], $sf, ['source' => 'Steadfast Packzy API']);
            } else {
                $couriers['steadfast']['error'] = 'Steadfast API keys not configured.';
            }

            // 2. Optional external multi-courier aggregator (for Pathao & RedX network history)
            $aggUrl = trim((string) Setting::get('fraud_check_provider_url', ''));
            $aggKey = trim((string) Setting::get('fraud_check_provider_key', ''));
            if ($aggUrl !== '' && $aggKey !== '' && strlen($phone) >= 10) {
                $this->mergeAggregatorData($couriers, $aggUrl, $aggKey, $phone);
            }

            // 3. Internal store history grouped by phone (tracks repeat buyers across Steadfast/Pathao/RedX)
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

            $successRate = $totalParcels > 0 ? round(($totalDelivered / $totalParcels) * 100, 2) : null;
            $returnRate = $totalParcels > 0 ? round(($totalCancelled / $totalParcels) * 100, 2) : null;

            // Fall back to Steadfast direct score percentage if parcels count wasn't provided
            if ($successRate === null && $couriers['steadfast']['available'] && $couriers['steadfast']['success_rate'] !== null) {
                $successRate = (float) $couriers['steadfast']['success_rate'];
                $returnRate = $couriers['steadfast']['return_rate'] ?? round(100 - $successRate, 2);
            }

            $riskLevel = $this->classifyRiskLevel($totalParcels, $totalCancelled, $successRate, $returnRate, $fraudReports);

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
                    'total_parcels' => $totalParcels,
                    'total_delivered' => $totalDelivered,
                    'total_cancelled' => $totalCancelled,
                    'success_rate' => $successRate,
                    'return_rate' => $returnRate,
                    'fraud_reports' => $fraudReports,
                ],
                'couriers' => $couriers,
                'checked_at' => now()->toIso8601String(),
            ];

            $order->update([
                'fraud_risk_score' => $successRate,
                'fraud_risk_level' => $riskLevel,
                'fraud_check_data' => $result,
                'fraud_checked_at' => now(),
            ]);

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

    private function mergeAggregatorData(array &$couriers, string $url, string $apiKey, string $phone): void
    {
        try {
            $res = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout(4)
                ->connectTimeout(3)
                ->post($url, ['phone' => $phone]);

            if (!$res->successful()) {
                return;
            }

            $json = $res->json() ?? [];
            $courierData = $json['courierData'] ?? $json['data'] ?? [];
            if (!is_array($courierData)) {
                return;
            }

            foreach (['steadfast', 'pathao', 'redx'] as $provider) {
                if ($provider === 'steadfast' && !empty($couriers['steadfast']['available'])) {
                    continue;
                }
                $entry = $courierData[$provider] ?? null;
                if (!is_array($entry)) {
                    continue;
                }
                $delivered = (int) ($entry['success_parcel'] ?? $entry['total_delivered'] ?? $entry['delivered'] ?? 0);
                $cancelled = (int) ($entry['cancelled_parcel'] ?? $entry['total_cancelled'] ?? $entry['cancelled'] ?? 0);
                $total = (int) ($entry['total_parcel'] ?? $entry['total_parcels'] ?? ($delivered + $cancelled));
                $reports = is_array($entry['fraud_reports'] ?? null)
                    ? count($entry['fraud_reports'])
                    : (int) ($entry['fraud_reports'] ?? 0);

                $couriers[$provider] = [
                    'available' => true,
                    'total_parcels' => $total,
                    'total_delivered' => $delivered,
                    'total_cancelled' => $cancelled,
                    'success_rate' => $total > 0 ? round(($delivered / $total) * 100, 2) : null,
                    'return_rate' => $total > 0 ? round(($cancelled / $total) * 100, 2) : null,
                    'fraud_reports' => $reports,
                    'source' => 'External Aggregator API',
                    'error' => null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('External fraud aggregator failed: ' . $e->getMessage());
        }
    }

    private function classifyRiskLevel(
        int $totalParcels,
        int $totalCancelled,
        ?float $successRate,
        ?float $returnRate,
        int $fraudReports
    ): string {
        if ($fraudReports > 0) {
            return 'high';
        }
        if ($totalParcels >= 2 && $successRate !== null && $successRate < 60.0) {
            return 'high';
        }
        if ($totalCancelled >= 3 && $returnRate !== null && $returnRate >= 40.0) {
            return 'high';
        }
        if ($totalParcels >= 2 && $successRate !== null && $successRate < 80.0) {
            return 'medium';
        }
        if ($totalParcels >= 1 && $successRate !== null && $successRate >= 80.0) {
            return 'low';
        }
        if ($successRate !== null && $successRate < 60.0) {
            return 'high';
        }
        if ($successRate !== null && $successRate < 80.0) {
            return 'medium';
        }
        return 'new';
    }
}
