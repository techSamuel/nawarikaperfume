<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BehavioralRecommendationService
{
    public const TASTE_COOKIE = '_nwk_taste';
    public const CACHE_CO_OCCURRENCE = 'ml_co_occurrence_v1';
    public const CACHE_EMBEDDINGS = 'ml_product_embeddings_v1';

    public const SETTING_ENABLED = 'ml_recommendations_enabled';
    public const SETTING_LAST_ERROR = 'ai_embedding_last_error';
    public const SETTING_LAST_ERROR_AT = 'ai_embedding_last_error_at';
    public const SETTING_LAST_SYNC_AT = 'ai_embedding_last_sync_at';
    public const SETTING_EMBED_MODEL = 'ai_embedding_model';

    /**
     * Check whether personalized ML recommendations are enabled in Admin settings.
     */
    public function isEnabled(): bool
    {
        try {
            return (string) (Setting::get(self::SETTING_ENABLED, '1') ?? '1') === '1';
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Parse the lightweight first-party _nwk_taste cookie (zero DB writes on storefront).
     *
     * @return array{
     *   has_signals: bool,
     *   products: array<int, float>,
     *   genders: array<string, float>,
     *   families: array<string, float>,
     *   notes: array<string, float>,
     *   sizes: array<string, float>,
     *   prices: float[]
     * }
     */
    public function extractVisitorProfile(?Request $request = null): array
    {
        $req = $request ?: (app()->bound('request') ? request() : null);

        $profile = [
            'has_signals' => false,
            'products' => [],
            'genders' => [],
            'families' => [],
            'notes' => [],
            'sizes' => [],
            'prices' => [],
        ];

        $now = time();
        $halfLifeSec = 14 * 86400; // 14-day gentle recency decay

        // 1. Parse compact first-party taste cookie
        $raw = $req ? ($req->cookie(self::TASTE_COOKIE) ?? ($_COOKIE[self::TASTE_COOKIE] ?? null)) : null;
        if (is_string($raw) && $raw !== '' && strlen($raw) <= 4096) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $decoded = json_decode(urldecode($raw), true);
            }

            if (is_array($decoded)) {
                // Viewed / interacted products: [[productId, weight, unixTs], ...]
                foreach ((array) ($decoded['v'] ?? []) as $row) {
                    if (!is_array($row) || count($row) < 2) {
                        continue;
                    }
                    $pid = (int) ($row[0] ?? 0);
                    $w = max(0.5, min(20.0, (float) ($row[1] ?? 1.0)));
                    $ts = isset($row[2]) && is_numeric($row[2]) ? (int) $row[2] : $now;
                    if ($pid <= 0) {
                        continue;
                    }
                    $age = max(0, $now - $ts);
                    $decay = pow(0.5, $age / $halfLifeSec);
                    $profile['products'][$pid] = ($profile['products'][$pid] ?? 0.0) + ($w * max(0.25, $decay));
                    $profile['has_signals'] = true;
                }

                // Explicit gender filter/browse affinities
                foreach ((array) ($decoded['g'] ?? []) as $gKey => $gWeight) {
                    $g = strtolower(trim((string) $gKey));
                    if (in_array($g, ['male', 'female', 'unisex'], true) && is_numeric($gWeight) && (float) $gWeight > 0) {
                        $profile['genders'][$g] = ($profile['genders'][$g] ?? 0.0) + min(30.0, (float) $gWeight);
                        $profile['has_signals'] = true;
                    }
                }

                // Fragrance families
                foreach ((array) ($decoded['f'] ?? []) as $fKey => $fWeight) {
                    $f = mb_strtolower(trim((string) $fKey));
                    if ($f !== '' && is_numeric($fWeight) && (float) $fWeight > 0) {
                        $profile['families'][$f] = ($profile['families'][$f] ?? 0.0) + min(30.0, (float) $fWeight);
                        $profile['has_signals'] = true;
                    }
                }

                // Scent notes & search terms
                foreach ((array) ($decoded['n'] ?? []) as $nKey => $nWeight) {
                    $n = mb_strtolower(trim((string) $nKey));
                    if ($n !== '' && is_numeric($nWeight) && (float) $nWeight > 0) {
                        $profile['notes'][$n] = ($profile['notes'][$n] ?? 0.0) + min(30.0, (float) $nWeight);
                        $profile['has_signals'] = true;
                    }
                }

                // Bottle sizes
                foreach ((array) ($decoded['s'] ?? []) as $sKey => $sWeight) {
                    $s = strtolower(trim((string) $sKey));
                    if ($s !== '' && is_numeric($sWeight) && (float) $sWeight > 0) {
                        $profile['sizes'][$s] = ($profile['sizes'][$s] ?? 0.0) + min(30.0, (float) $sWeight);
                        $profile['has_signals'] = true;
                    }
                }

                // Price interaction samples
                foreach (array_slice((array) ($decoded['p'] ?? []), -10) as $pVal) {
                    if (is_numeric($pVal) && (float) $pVal > 0) {
                        $profile['prices'][] = (float) $pVal;
                    }
                }
            }
        }

        // 2. Merge current session cart items (+6 high-intent signal)
        try {
            $sessionCart = session()->get('cart', []);
            if (is_array($sessionCart) && !empty($sessionCart)) {
                foreach ($sessionCart as $key => $entry) {
                    $type = $entry['type'] ?? 'product';
                    if ($type === 'product') {
                        $pid = (int) ($entry['product_id'] ?? $key);
                        if ($pid > 0) {
                            $profile['products'][$pid] = ($profile['products'][$pid] ?? 0.0) + 6.0;
                            $profile['has_signals'] = true;
                        }
                    } elseif ($type === 'offer' && !empty($entry['included_items']) && is_array($entry['included_items'])) {
                        foreach ($entry['included_items'] as $inc) {
                            $pid = (int) ($inc['product_id'] ?? 0);
                            if ($pid > 0) {
                                $profile['products'][$pid] = ($profile['products'][$pid] ?? 0.0) + 4.5;
                                $profile['has_signals'] = true;
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Session unavailable (e.g. stateless request)
        }

        // 3. Merge authenticated user's real non-cancelled order history (+10 signal)
        try {
            if (auth()->check() && Schema::hasTable('orders') && Schema::hasTable('order_items')) {
                $pastProductIds = \App\Models\OrderItem::query()
                    ->whereNotNull('product_id')
                    ->whereHas('order', fn ($q) => $q->where('user_id', auth()->id())->where('status', '!=', 'cancelled'))
                    ->latest('id')
                    ->take(10)
                    ->pluck('product_id');

                foreach ($pastProductIds as $pid) {
                    $pidInt = (int) $pid;
                    if ($pidInt > 0) {
                        $profile['products'][$pidInt] = ($profile['products'][$pidInt] ?? 0.0) + 10.0;
                        $profile['has_signals'] = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fail silently on user side
        }

        return $profile;
    }

    /**
     * Recommend top products tailored to a visitor's real-time behavior (Tier 1 Content + Tier 1B Co-Occurrence + Tier 2 Embeddings).
     * Never throws; gracefully returns empty collection if disabled or visitor has no signals yet.
     */
    public function recommendForVisitor(
        ?Request $request = null,
        array $excludeProductIds = [],
        int $limit = 4,
        bool $requireSignals = true
    ): Collection {
        if (!$this->isEnabled()) {
            return collect();
        }

        try {
            $profile = $this->extractVisitorProfile($request);
            if ($requireSignals && !$profile['has_signals']) {
                return collect();
            }

            $allActive = Product::active()
                ->inStock()
                ->with('category')
                ->withAvg(['reviews as approved_reviews_avg_rating' => fn ($q) => $q->where('is_approved', true)], 'rating')
                ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('is_approved', true)])
                ->get();

            if ($allActive->isEmpty()) {
                return collect();
            }

            $byId = $allActive->keyBy('id');

            // Hydrate taste affinities from visitor's interacted products
            $taste = $this->enrichTasteProfileFromProducts($profile, $byId);
            $embeddingsMap = $this->getCachedEmbeddingsMap();
            $userCentroid = $this->buildUserEmbeddingCentroid($profile['products'], $embeddingsMap);
            $coMatrix = $this->getCoOccurrenceMatrix();

            $excludeMap = array_flip(array_map('intval', $excludeProductIds));
            $interactedIds = array_keys($profile['products']);

            $scored = $allActive
                ->filter(fn (Product $p) => !isset($excludeMap[$p->id]))
                ->map(function (Product $cand) use ($taste, $profile, $embeddingsMap, $userCentroid, $coMatrix, $interactedIds) {
                    $res = $this->scoreCandidateProduct(
                        $cand,
                        $taste,
                        $profile['products'],
                        $embeddingsMap,
                        $userCentroid,
                        $coMatrix,
                        $interactedIds
                    );

                    // Gently nudge down already-viewed items so visitors discover fresh matches
                    $score = $res['score'];
                    if (isset($profile['products'][$cand->id])) {
                        $score *= 0.65;
                    }

                    $cand->setAttribute('ml_score', round($score, 3));
                    $cand->setAttribute('ml_reason', $res['reason']);
                    $cand->setAttribute('ml_tier_used', $res['used_embedding'] ? 'hybrid_v2' : 'tier1_behavioral');
                    $cand->setAttribute('_ml_base_key', $this->extractBasePerfumeName($cand) ?: ('id_' . $cand->id));

                    return $cand;
                })
                ->filter(fn (Product $p) => (float) $p->getAttribute('ml_score') > 0)
                ->sortByDesc(fn (Product $p) => (float) $p->getAttribute('ml_score'))
                ->values();

            // Diversity pass: max 1 bottle per base perfume name so every slot showcases a distinct fragrance
            return $this->applyBaseDiversity($scored, $limit, 1);
        } catch (\Throwable $e) {
            Log::warning('BehavioralRecommendationService::recommendForVisitor fallback', [
                'error' => $e->getMessage(),
            ]);
            return collect();
        }
    }

    /**
     * Recommend smart cart-aware complementary upsell items for the Quick Checkout Sidebar.
     * Combines current cart items + visitor taste + co-occurrence + pre-computed embeddings.
     */
    public function recommendCheckoutUpsells(array $cartItems, ?Request $request = null, int $limit = 2): Collection
    {
        if (empty($cartItems)) {
            return collect();
        }

        try {
            $inCartProductIds = [];
            $inCartBaseNames = [];
            $cartAnchorWeights = [];

            foreach ($cartItems as $ci) {
                if (!empty($ci['product']) && $ci['product'] instanceof Product) {
                    $p = $ci['product'];
                    $inCartProductIds[] = (int) $p->id;
                    $cartAnchorWeights[(int) $p->id] = 10.0;
                    $base = $this->extractBasePerfumeName($p);
                    if ($base !== '') {
                        $inCartBaseNames[] = $base;
                    }
                } elseif (($ci['type'] ?? '') === 'offer' && !empty($ci['offer_included_items'])) {
                    foreach ($ci['offer_included_items'] as $inc) {
                        $pid = (int) ($inc['product_id'] ?? 0);
                        if ($pid > 0) {
                            $inCartProductIds[] = $pid;
                            $cartAnchorWeights[$pid] = 8.0;
                        }
                    }
                } else {
                    $n = trim((string) ($ci['name'] ?? ''));
                    if ($n !== '') {
                        $inCartBaseNames[] = mb_strtolower(trim(preg_replace('/\s*[-–—(]?\s*\d+\s*ml\s*\)?$/iu', '', $n)));
                    }
                }
            }

            $inCartProductIds = array_values(array_unique($inCartProductIds));
            $inCartBaseNames = array_values(array_unique(array_filter($inCartBaseNames)));

            $allActive = Product::active()->inStock()->with('category')->get();
            if ($allActive->isEmpty()) {
                return collect();
            }

            $byId = $allActive->keyBy('id');
            $profile = $this->extractVisitorProfile($request);
            foreach ($cartAnchorWeights as $pid => $w) {
                $profile['products'][$pid] = ($profile['products'][$pid] ?? 0.0) + $w;
                $profile['has_signals'] = true;
            }

            $taste = $this->enrichTasteProfileFromProducts($profile, $byId);
            $embeddingsMap = $this->getCachedEmbeddingsMap();
            $userCentroid = $this->buildUserEmbeddingCentroid($profile['products'], $embeddingsMap);
            $coMatrix = $this->getCoOccurrenceMatrix();

            $excludeIdMap = array_flip($inCartProductIds);
            $excludeBaseMap = array_flip($inCartBaseNames);

            $scored = $allActive
                ->filter(function (Product $cand) use ($excludeIdMap, $excludeBaseMap) {
                    if (isset($excludeIdMap[$cand->id])) {
                        return false;
                    }
                    $candBase = $this->extractBasePerfumeName($cand);
                    if ($candBase !== '' && isset($excludeBaseMap[$candBase])) {
                        return false;
                    }
                    return true;
                })
                ->map(function (Product $cand) use ($taste, $profile, $embeddingsMap, $userCentroid, $coMatrix, $inCartProductIds) {
                    $res = $this->scoreCandidateProduct(
                        $cand,
                        $taste,
                        $profile['products'],
                        $embeddingsMap,
                        $userCentroid,
                        $coMatrix,
                        $inCartProductIds
                    );

                    // Favor impulse-friendly add-on price tier (<= ৳450 gets a clean conversion boost in checkout)
                    $price = (float) $cand->display_price;
                    $impulseBoost = $price <= 250 ? 18.0 : ($price <= 450 ? 10.0 : ($price <= 650 ? 3.0 : -8.0));

                    $cand->setAttribute('ml_score', round($res['score'] + $impulseBoost, 3));
                    $cand->setAttribute('ml_reason', $res['reason']);
                    $cand->setAttribute('_ml_base_key', $this->extractBasePerfumeName($cand) ?: ('id_' . $cand->id));

                    return $cand;
                })
                ->sortByDesc(fn (Product $p) => (float) $p->getAttribute('ml_score'))
                ->values();

            return $this->applyBaseDiversity($scored, $limit, 1);
        } catch (\Throwable $e) {
            Log::warning('BehavioralRecommendationService::recommendCheckoutUpsells fallback', [
                'error' => $e->getMessage(),
            ]);
            return collect();
        }
    }

    /**
     * Compute optional semantic embedding + co-occurrence bonus between two products.
     * Used by ProductSimilarityService so Product pages benefit from Tier 1B + Tier 2 with zero API risk.
     *
     * @return array{embedding_bonus: float, co_bonus: float, used_embedding: bool}
     */
    public function getPairSignals(int $sourceProductId, int $candidateProductId): array
    {
        $embeddingBonus = 0.0;
        $coBonus = 0.0;
        $usedEmbedding = false;

        try {
            $embeddings = $this->getCachedEmbeddingsMap();
            if (isset($embeddings[$sourceProductId], $embeddings[$candidateProductId])) {
                $cos = $this->dotProduct($embeddings[$sourceProductId], $embeddings[$candidateProductId]);
                if ($cos > 0) {
                    $embeddingBonus = round($cos * 35.0, 3);
                    $usedEmbedding = true;
                }
            }

            $coMatrix = $this->getCoOccurrenceMatrix();
            if (!empty($coMatrix[$sourceProductId][$candidateProductId])) {
                $coBonus = round(min(30.0, (float) $coMatrix[$sourceProductId][$candidateProductId] * 45.0), 3);
            }
        } catch (\Throwable $e) {
            // Silently ignore so Product pages never fail
        }

        return [
            'embedding_bonus' => $embeddingBonus,
            'co_bonus' => $coBonus,
            'used_embedding' => $usedEmbedding,
        ];
    }

    /**
     * Rebuild Order + Custom Combo Co-Occurrence matrix (cached 12h).
     * Parses both regular catalog product orders and perfume pairings inside Custom Combo / Offer order items.
     *
     * @return array<int, array<int, float>>
     */
    public function rebuildCoOccurrenceMatrix(): array
    {
        Cache::forget(self::CACHE_CO_OCCURRENCE);
        return $this->getCoOccurrenceMatrix(true);
    }

    /**
     * @return array<int, array<int, float>>
     */
    public function getCoOccurrenceMatrix(bool $forceRebuild = false): array
    {
        if (!$forceRebuild && Cache::has(self::CACHE_CO_OCCURRENCE)) {
            $cached = Cache::get(self::CACHE_CO_OCCURRENCE);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $matrix = [];
        try {
            if (!Schema::hasTable('orders') || !Schema::hasTable('order_items')) {
                return [];
            }

            // Build lookup from normalized base perfume name -> representative active product IDs
            $nameToProductIds = [];
            foreach (Product::active()->get(['id', 'name', 'perfume_name', 'bottle_size']) as $p) {
                $base = $this->extractBasePerfumeName($p);
                if ($base !== '' && mb_strlen($base) >= 3) {
                    $nameToProductIds[$base][] = (int) $p->id;
                }
            }

            $orders = Order::query()
                ->where('status', '!=', 'cancelled')
                ->with('items:id,order_id,product_id,product_name')
                ->latest('id')
                ->take(1500)
                ->get(['id']);

            $itemFreq = [];
            $pairFreq = [];

            foreach ($orders as $order) {
                $orderPids = [];

                foreach ($order->items as $item) {
                    if (!empty($item->product_id)) {
                        $orderPids[(int) $item->product_id] = true;
                        continue;
                    }

                    // Parse Custom Combo / Offer perfume pairings inside "(Perfume A, Perfume B, ...)"
                    $rawName = mb_strtolower((string) ($item->product_name ?? ''));
                    if ($rawName !== '' && !empty($nameToProductIds)) {
                        foreach ($nameToProductIds as $baseName => $mappedIds) {
                            if (str_contains($rawName, $baseName)) {
                                // Map to representative product ID so pairings reinforce cross-size discovery
                                $orderPids[$mappedIds[0]] = true;
                            }
                        }
                    }
                }

                $pids = array_keys($orderPids);
                if (count($pids) < 2) {
                    continue;
                }
                // Guard against unusually large orders creating huge pair explosions
                $pids = array_slice($pids, 0, 15);

                foreach ($pids as $pid) {
                    $itemFreq[$pid] = ($itemFreq[$pid] ?? 0) + 1;
                }
                $n = count($pids);
                for ($i = 0; $i < $n; $i++) {
                    for ($j = $i + 1; $j < $n; $j++) {
                        $a = $pids[$i];
                        $b = $pids[$j];
                        $pairFreq[$a][$b] = ($pairFreq[$a][$b] ?? 0) + 1;
                        $pairFreq[$b][$a] = ($pairFreq[$b][$a] ?? 0) + 1;
                    }
                }
            }

            foreach ($pairFreq as $a => $neighbors) {
                $scoredNeighbors = [];
                foreach ($neighbors as $b => $coCount) {
                    $denom = sqrt(max(1, ($itemFreq[$a] ?? 1) * ($itemFreq[$b] ?? 1)));
                    $scoredNeighbors[$b] = round($coCount / $denom, 4);
                }
                arsort($scoredNeighbors);
                $matrix[$a] = array_slice($scoredNeighbors, 0, 12, true);
            }

            Cache::put(self::CACHE_CO_OCCURRENCE, $matrix, now()->addHours(12));
        } catch (\Throwable $e) {
            Log::warning('Failed to build ML co-occurrence matrix', ['error' => $e->getMessage()]);
            return [];
        }

        return $matrix;
    }

    /**
     * Build the canonical semantic description text for embedding a Product (stable MD5 hash avoids redundant API calls).
     */
    public function buildProductEmbeddingText(Product $product): string
    {
        $parts = array_filter([
            'Perfume: ' . trim((string) $product->name),
            !empty($product->perfume_name) ? ('Fragrance Name: ' . trim((string) $product->perfume_name)) : null,
            !empty($product->gender) ? ('Gender: ' . trim((string) $product->gender)) : null,
            !empty($product->bottle_size) ? ('Bottle Size: ' . trim((string) $product->bottle_size)) : null,
            !empty($product->fragrance_family) ? ('Fragrance Family: ' . trim((string) $product->fragrance_family)) : null,
            !empty($product->scent_notes) ? ('Scent Notes: ' . trim((string) $product->scent_notes)) : null,
            !empty($product->occasion) ? ('Occasion: ' . trim((string) $product->occasion)) : null,
            $product->category ? ('Category: ' . trim((string) $product->category->name)) : null,
            !empty($product->description) ? ('Description: ' . mb_substr(trim(strip_tags((string) $product->description)), 0, 450, 'UTF-8')) : null,
        ]);

        return implode("\n", $parts);
    }

    /**
     * Shared-hosting-safe batch embedding sync (Tier 2 Gemini Embeddings).
     * Processes at most $batchSize products per call so PHP never times out.
     * On ANY API error, records a visible Admin Panel warning without throwing or breaking storefront behavior.
     *
     * @return array{
     *   success: bool,
     *   processed: int,
     *   remaining: int,
     *   total_active: int,
     *   embedded_total: int,
     *   model: ?string,
     *   error: ?string
     * }
     */
    public function syncEmbeddingsBatch(int $batchSize = 15, bool $force = false): array
    {
        $batchSize = max(1, min(30, $batchSize));

        if (!Schema::hasColumn('products', 'embedding_vector')) {
            return [
                'success' => false,
                'processed' => 0,
                'remaining' => 0,
                'total_active' => 0,
                'embedded_total' => 0,
                'model' => null,
                'error' => 'Database migration pending: run php artisan migrate to add embedding columns.',
            ];
        }

        $gemini = app(GeminiService::class);
        if ($force) {
            // Mark hashes stale while preserving existing embedding_vector values so
            // subsequent batches finish re-embedding all products without interrupting storefront users.
            Product::active()->update(['embedding_hash' => null]);
        }

        $activeProducts = Product::active()->with('category')->orderBy('id')->get();
        $totalActive = $activeProducts->count();

        $pending = [];
        foreach ($activeProducts as $prod) {
            $text = $this->buildProductEmbeddingText($prod);
            $hash = md5($text);
            if ($force || empty($prod->embedding_vector) || $prod->embedding_hash !== $hash) {
                $pending[] = ['product' => $prod, 'text' => $text, 'hash' => $hash];
            }
        }

        if (empty($pending)) {
            $this->clearApiError();
            $this->saveSetting(self::SETTING_LAST_SYNC_AT, now()->toDateTimeString());
            Cache::forget(self::CACHE_EMBEDDINGS);

            return [
                'success' => true,
                'processed' => 0,
                'remaining' => 0,
                'total_active' => $totalActive,
                'embedded_total' => $totalActive,
                'model' => Setting::get(self::SETTING_EMBED_MODEL),
                'error' => null,
            ];
        }

        $batch = array_slice($pending, 0, $batchSize);
        $processed = 0;
        $usedModel = null;
        $apiError = null;

        foreach ($batch as $entry) {
            $res = $gemini->generateEmbedding($entry['text']);
            if (!$res['success'] || empty($res['vector'])) {
                $apiError = $res['error'] ?: 'Gemini Embedding API returned an unknown error.';
                break;
            }

            /** @var Product $prod */
            $prod = $entry['product'];
            $prod->embedding_vector = json_encode($res['vector']);
            $prod->embedding_hash = $entry['hash'];
            $prod->embedding_updated_at = now();
            $prod->save();

            $processed++;
            $usedModel = $res['model'] ?: $usedModel;
        }

        Cache::forget(self::CACHE_EMBEDDINGS);

        $embeddedNow = Product::active()
            ->whereNotNull('embedding_vector')
            ->where('embedding_vector', '!=', '')
            ->count();

        if ($apiError !== null) {
            $this->recordApiError($apiError);

            return [
                'success' => false,
                'processed' => $processed,
                'remaining' => max(0, count($pending) - $processed),
                'total_active' => $totalActive,
                'embedded_total' => $embeddedNow,
                'model' => $usedModel,
                'error' => $apiError,
            ];
        }

        $this->clearApiError();
        $this->saveSetting(self::SETTING_LAST_SYNC_AT, now()->toDateTimeString());
        if ($usedModel) {
            $this->saveSetting(self::SETTING_EMBED_MODEL, $usedModel);
        }

        return [
            'success' => true,
            'processed' => $processed,
            'remaining' => max(0, count($pending) - $processed),
            'total_active' => $totalActive,
            'embedded_total' => $embeddedNow,
            'model' => $usedModel,
            'error' => null,
        ];
    }

    /**
     * Record a Gemini Embedding API warning so Admin Panel displays a clear alert without affecting storefront users.
     */
    public function recordApiError(string $message): void
    {
        $clean = mb_substr(trim($message), 0, 500, 'UTF-8');
        $this->saveSetting(self::SETTING_LAST_ERROR, $clean);
        $this->saveSetting(self::SETTING_LAST_ERROR_AT, now()->toDateTimeString());
    }

    public function clearApiError(): void
    {
        $this->saveSetting(self::SETTING_LAST_ERROR, '');
        $this->saveSetting(self::SETTING_LAST_ERROR_AT, '');
    }

    /**
     * Summarize recommendation engine health for Admin Dashboard / Sidebar / AI Settings warnings.
     *
     * @return array{
     *   enabled: bool,
     *   status: string,
     *   has_warning: bool,
     *   warning_message: ?string,
     *   warning_at: ?string,
     *   has_api_key: bool,
     *   total_active: int,
     *   embedded_count: int,
     *   coverage_percent: int,
     *   co_occurrence_products: int,
     *   last_sync_at: ?string,
     *   embed_model: ?string
     * }
     */
    public function getAdminHealthStatus(): array
    {
        try {
            $enabled = $this->isEnabled();
            $lastError = trim((string) (Setting::get(self::SETTING_LAST_ERROR, '') ?? ''));
            $lastErrorAt = trim((string) (Setting::get(self::SETTING_LAST_ERROR_AT, '') ?? ''));
            $lastSyncAt = trim((string) (Setting::get(self::SETTING_LAST_SYNC_AT, '') ?? ''));
            $embedModel = trim((string) (Setting::get(self::SETTING_EMBED_MODEL, '') ?? ''));
            $hasApiKey = !empty(app(GeminiService::class)->getApiKey());

            $totalActive = Schema::hasTable('products') ? Product::active()->count() : 0;
            $embeddedCount = (Schema::hasTable('products') && Schema::hasColumn('products', 'embedding_vector'))
                ? Product::active()->whereNotNull('embedding_vector')->where('embedding_vector', '!=', '')->count()
                : 0;
            $coveragePct = $totalActive > 0 ? (int) round(($embeddedCount / $totalActive) * 100) : 0;

            $coCached = Cache::get(self::CACHE_CO_OCCURRENCE);
            $coProducts = is_array($coCached) ? count($coCached) : 0;

            $hasWarning = $lastError !== '';
            $status = $hasWarning
                ? 'api_error'
                : ($embeddedCount > 0 ? 'hybrid_active' : 'tier1_only');

            return [
                'enabled' => $enabled,
                'status' => $status,
                'has_warning' => $hasWarning,
                'warning_message' => $hasWarning ? $lastError : null,
                'warning_at' => $lastErrorAt !== '' ? $lastErrorAt : null,
                'has_api_key' => $hasApiKey,
                'total_active' => $totalActive,
                'embedded_count' => $embeddedCount,
                'coverage_percent' => $coveragePct,
                'co_occurrence_products' => $coProducts,
                'last_sync_at' => $lastSyncAt !== '' ? $lastSyncAt : null,
                'embed_model' => $embedModel !== '' ? $embedModel : null,
            ];
        } catch (\Throwable $e) {
            return [
                'enabled' => true,
                'status' => 'tier1_only',
                'has_warning' => false,
                'warning_message' => null,
                'warning_at' => null,
                'has_api_key' => false,
                'total_active' => 0,
                'embedded_count' => 0,
                'coverage_percent' => 0,
                'co_occurrence_products' => 0,
                'last_sync_at' => null,
                'embed_model' => null,
            ];
        }
    }

    /**
     * Load compact cached product embedding map (id => float[]) without hitting Gemini API.
     *
     * @return array<int, float[]>
     */
    protected function getCachedEmbeddingsMap(): array
    {
        if (!Schema::hasTable('products') || !Schema::hasColumn('products', 'embedding_vector')) {
            return [];
        }

        return Cache::remember(self::CACHE_EMBEDDINGS, now()->addHours(6), function () {
            $map = [];
            $rows = Product::active()
                ->whereNotNull('embedding_vector')
                ->where('embedding_vector', '!=', '')
                ->get(['id', 'embedding_vector']);

            foreach ($rows as $row) {
                $vec = json_decode((string) $row->embedding_vector, true);
                if (is_array($vec) && count($vec) >= 32) {
                    $map[(int) $row->id] = array_map('floatval', $vec);
                }
            }
            return $map;
        });
    }

    /**
     * Build a unit-normalized centroid vector representing the visitor's semantic scent taste.
     *
     * @param array<int, float> $productWeights
     * @param array<int, float[]> $embeddingsMap
     * @return float[]|null
     */
    protected function buildUserEmbeddingCentroid(array $productWeights, array $embeddingsMap): ?array
    {
        if (empty($productWeights) || empty($embeddingsMap)) {
            return null;
        }

        $sum = [];
        $dim = 0;

        foreach ($productWeights as $pid => $weight) {
            if (!isset($embeddingsMap[$pid]) || $weight <= 0) {
                continue;
            }
            $vec = $embeddingsMap[$pid];
            if ($dim === 0) {
                $dim = count($vec);
                $sum = array_fill(0, $dim, 0.0);
            } elseif (count($vec) !== $dim) {
                continue;
            }
            for ($i = 0; $i < $dim; $i++) {
                $sum[$i] += $vec[$i] * $weight;
            }
        }

        if ($dim === 0) {
            return null;
        }

        $norm = 0.0;
        for ($i = 0; $i < $dim; $i++) {
            $norm += $sum[$i] * $sum[$i];
        }
        $norm = sqrt($norm);
        if ($norm <= 1e-12) {
            return null;
        }

        for ($i = 0; $i < $dim; $i++) {
            $sum[$i] /= $norm;
        }

        return $sum;
    }

    /**
     * Enrich visitor taste signals using metadata of products they interacted with.
     */
    protected function enrichTasteProfileFromProducts(array $profile, Collection $productsById): array
    {
        $genders = $profile['genders'];
        $families = $profile['families'];
        $notes = $profile['notes'];
        $occasions = [];
        $sizes = $profile['sizes'];
        $prices = $profile['prices'];

        foreach ($profile['products'] as $pid => $weight) {
            /** @var Product|null $p */
            $p = $productsById->get($pid);
            if (!$p) {
                continue;
            }
            $g = strtolower(trim((string) ($p->gender ?? '')));
            if (in_array($g, ['male', 'female', 'unisex'], true)) {
                $genders[$g] = ($genders[$g] ?? 0.0) + $weight;
            }
            foreach ($this->tokenizeCsv($p->fragrance_family) as $fam) {
                $families[$fam] = ($families[$fam] ?? 0.0) + $weight;
            }
            foreach ($this->tokenizeCsv($p->scent_notes) as $note) {
                $notes[$note] = ($notes[$note] ?? 0.0) + ($weight * 0.7);
            }
            foreach ($this->tokenizeCsv($p->occasion) as $occ) {
                $occasions[$occ] = ($occasions[$occ] ?? 0.0) + ($weight * 0.5);
            }
            $sz = strtolower(trim((string) ($p->bottle_size ?? '')));
            if ($sz !== '') {
                $sizes[$sz] = ($sizes[$sz] ?? 0.0) + ($weight * 0.6);
            }
            if ((float) $p->display_price > 0) {
                $prices[] = (float) $p->display_price;
            }
        }

        $medianPrice = null;
        if (!empty($prices)) {
            sort($prices);
            $mid = (int) floor(count($prices) / 2);
            $medianPrice = $prices[$mid];
        }

        return [
            'genders' => $genders,
            'families' => $families,
            'notes' => $notes,
            'occasions' => $occasions,
            'sizes' => $sizes,
            'median_price' => $medianPrice,
        ];
    }

    /**
     * Score one candidate product across Tier 1 Content + Tier 1B Co-Occurrence + Tier 2 Embeddings.
     *
     * @return array{score: float, reason: ?string, used_embedding: bool}
     */
    protected function scoreCandidateProduct(
        Product $cand,
        array $taste,
        array $productWeights,
        array $embeddingsMap,
        ?array $userCentroid,
        array $coMatrix,
        array $anchorProductIds
    ): array {
        // 1. Tier 1A: Behavioral Content Score (normalized 0..100)
        $contentScore = 0.0;
        $topReason = null;

        // Gender affinity
        $candGender = strtolower(trim((string) ($cand->gender ?? '')));
        if (!empty($taste['genders']) && $candGender !== '') {
            $maxG = max($taste['genders']);
            if (isset($taste['genders'][$candGender])) {
                $contentScore += 28.0 * ($taste['genders'][$candGender] / max(0.01, $maxG));
            } elseif ($candGender === 'unisex') {
                $contentScore += 14.0;
            } else {
                // Strongly avoid recommending opposite gender unless user browsed unisex
                $contentScore -= 22.0;
            }
        }

        // Fragrance family affinity
        if (!empty($taste['families'])) {
            $maxF = max($taste['families']);
            $candFams = $this->tokenizeCsv($cand->fragrance_family);
            $famHit = 0.0;
            $matchedFam = null;
            foreach ($candFams as $cf) {
                foreach ($taste['families'] as $tf => $tw) {
                    if ($cf === $tf || str_contains($cf, $tf) || str_contains($tf, $cf)) {
                        $famHit += ($tw / max(0.01, $maxF));
                        $matchedFam ??= ucwords($cf);
                    }
                }
            }
            if ($famHit > 0) {
                $contentScore += min(28.0, $famHit * 20.0);
                if ($matchedFam) {
                    $topReason = __('messages.ml_reason_family', ['family' => $matchedFam]);
                }
            }
        }

        // Scent notes & search keyword affinity
        if (!empty($taste['notes'])) {
            $maxN = max($taste['notes']);
            $candNotes = $this->tokenizeCsv($cand->scent_notes);
            $candSearchHay = mb_strtolower($cand->name . ' ' . ($cand->scent_notes ?? '') . ' ' . ($cand->fragrance_family ?? ''));
            $noteHit = 0.0;
            $matchedNote = null;
            foreach ($taste['notes'] as $tn => $tw) {
                if (mb_strlen($tn) < 3) {
                    continue;
                }
                if (in_array($tn, $candNotes, true) || str_contains($candSearchHay, $tn)) {
                    $noteHit += ($tw / max(0.01, $maxN));
                    $matchedNote ??= ucwords($tn);
                }
            }
            if ($noteHit > 0) {
                $contentScore += min(24.0, $noteHit * 14.0);
                if ($matchedNote && !$topReason) {
                    $topReason = __('messages.ml_reason_note', ['note' => $matchedNote]);
                }
            }
        }

        // Occasion overlap
        if (!empty($taste['occasions'])) {
            $candOccs = $this->tokenizeCsv($cand->occasion);
            $occHits = array_intersect($candOccs, array_keys($taste['occasions']));
            if (!empty($occHits)) {
                $contentScore += min(10.0, count($occHits) * 5.0);
            }
        }

        // Bottle size affinity
        $candSize = strtolower(trim((string) ($cand->bottle_size ?? '')));
        if (!empty($taste['sizes']) && $candSize !== '' && isset($taste['sizes'][$candSize])) {
            $maxS = max($taste['sizes']);
            $contentScore += 10.0 * ($taste['sizes'][$candSize] / max(0.01, $maxS));
        }

        // Price comfort proximity
        if ($taste['median_price'] !== null && (float) $cand->display_price > 0) {
            $ratio = abs((float) $cand->display_price - (float) $taste['median_price']) / max(1.0, (float) $taste['median_price']);
            if ($ratio <= 0.35) {
                $contentScore += 8.0;
            } elseif ($ratio <= 0.7) {
                $contentScore += 4.0;
            }
        }

        if ($cand->is_featured) {
            $contentScore += 3.0;
        }
        $contentScore = max(0.0, min(100.0, $contentScore));

        // 2. Tier 1B: Order & Custom Combo Co-Occurrence Score (0..100)
        $coScore = 0.0;
        $coMax = 0.0;
        foreach ($anchorProductIds as $aid) {
            if (!empty($coMatrix[$aid][$cand->id])) {
                $w = max(1.0, (float) ($productWeights[$aid] ?? 1.0));
                $val = (float) $coMatrix[$aid][$cand->id] * min(2.0, 0.8 + ($w / 10.0));
                if ($val > $coMax) {
                    $coMax = $val;
                }
            }
        }
        if ($coMax > 0) {
            $coScore = min(100.0, $coMax * 100.0);
            if ($coScore >= 25.0) {
                $topReason = __('messages.ml_reason_paired');
            }
        }

        // 3. Tier 2: Pre-computed Gemini Semantic Embedding Cosine Similarity (0..100)
        $embedScore = 0.0;
        $usedEmbedding = false;
        if ($userCentroid !== null && isset($embeddingsMap[$cand->id])) {
            $cos = $this->dotProduct($userCentroid, $embeddingsMap[$cand->id]);
            if ($cos > 0) {
                $embedScore = min(100.0, $cos * 100.0);
                $usedEmbedding = true;
                if (!$topReason && $embedScore >= 65.0) {
                    $topReason = __('messages.ml_reason_vibe');
                }
            }
        }

        // 4. Adaptive Fail-Safe Blend (automatically shifts weight when embeddings or co-occurrence aren't available yet)
        if ($usedEmbedding && $coScore > 0) {
            $finalScore = ($contentScore * 0.50) + ($embedScore * 0.30) + ($coScore * 0.20);
        } elseif ($usedEmbedding) {
            $finalScore = ($contentScore * 0.62) + ($embedScore * 0.38);
        } elseif ($coScore > 0) {
            $finalScore = ($contentScore * 0.72) + ($coScore * 0.28);
        } else {
            $finalScore = $contentScore;
        }

        if (!$topReason && $finalScore > 0) {
            $topReason = __('messages.ml_reason_taste');
        }

        return [
            'score' => $finalScore,
            'reason' => $topReason,
            'used_embedding' => $usedEmbedding,
        ];
    }

    protected function applyBaseDiversity(Collection $scored, int $limit, int $maxPerBase = 1): Collection
    {
        $selected = collect();
        $deferred = collect();
        $counts = [];

        foreach ($scored as $item) {
            $key = (string) ($item->getAttribute('_ml_base_key') ?: ('id_' . $item->id));
            if (($counts[$key] ?? 0) < $maxPerBase) {
                $selected->push($item);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                if ($selected->count() >= $limit) {
                    return $selected->values();
                }
            } else {
                $deferred->push($item);
            }
        }

        foreach ($deferred as $item) {
            $selected->push($item);
            if ($selected->count() >= $limit) {
                break;
            }
        }

        return $selected->values();
    }

    /**
     * @param float[] $a
     * @param float[] $b
     */
    protected function dotProduct(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0) {
            return 0.0;
        }
        $sum = 0.0;
        for ($i = 0; $i < $len; $i++) {
            $sum += $a[$i] * $b[$i];
        }
        return $sum;
    }

    protected function extractBasePerfumeName(Product $product): string
    {
        $stored = trim((string) ($product->perfume_name ?? ''));
        if ($stored !== '') {
            return mb_strtolower($stored);
        }

        $clean = preg_replace('/\b\d+\s*ml\b/i', '', (string) $product->name);
        $clean = preg_replace('/\s*[-–—]?\s*\binspired(?:\s+unisex)?\s+perfume(?:\s+for\s+(?:men|women))?\s*$/iu', '', (string) $clean);
        $clean = preg_replace('/\((male|female|unisex)\)/i', '', (string) $clean);
        $clean = trim(preg_replace('/\s+/', ' ', (string) $clean), " \t\n\r\0\x0B-–—");

        return mb_strtolower($clean);
    }

    /**
     * @return string[]
     */
    protected function tokenizeCsv(?string $csv): array
    {
        if (empty($csv)) {
            return [];
        }
        $tokens = [];
        foreach (explode(',', $csv) as $part) {
            $t = mb_strtolower(trim($part));
            if ($t !== '') {
                $tokens[] = $t;
            }
        }
        return array_values(array_unique($tokens));
    }

    protected function saveSetting(string $key, string $value): void
    {
        try {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            Cache::forget('site_settings');
        } catch (\Throwable $e) {
            Log::warning('Failed to persist ML setting: ' . $key, ['error' => $e->getMessage()]);
        }
    }
}
