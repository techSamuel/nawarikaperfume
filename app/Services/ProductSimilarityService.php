<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

class ProductSimilarityService
{
    /**
     * Rank and return genuinely similar active, in-stock products based on
     * gender, shared scent notes, fragrance family, occasion, base perfume
     * (alternate ML / combo containment), category, and price band.
     */
    public function getSimilarProducts(Product $product, int $limit = 8): Collection
    {
        $product->loadMissing(['category', 'comboItems']);

        $candidates = Product::active()
            ->inStock()
            ->where('id', '!=', $product->id)
            ->with(['category', 'comboItems'])
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        $targetBase = $this->extractBasePerfumeName($product);
        $targetGender = strtolower(trim((string) ($product->gender ?? '')));
        $targetNotes = $this->tokenizeCsv($product->scent_notes);
        $targetFamilies = $this->tokenizeCsv($product->fragrance_family);
        $targetOccasions = $this->tokenizeCsv($product->occasion);
        $targetPrice = (float) $product->display_price;
        $targetComboChildIds = $product->comboItems->pluck('id')->all();
        $mlService = app(BehavioralRecommendationService::class);
        $mlEnabled = $mlService->isEnabled();

        $scored = $candidates->map(function (Product $candidate) use (
            $product,
            $targetBase,
            $targetGender,
            $targetNotes,
            $targetFamilies,
            $targetOccasions,
            $targetPrice,
            $targetComboChildIds,
            $mlService,
            $mlEnabled
        ) {
            $score = 0.0;
            $reasons = [];

            $candBase = $this->extractBasePerfumeName($candidate);
            $candGender = strtolower(trim((string) ($candidate->gender ?? '')));
            $candNotes = $this->tokenizeCsv($candidate->scent_notes);
            $candFamilies = $this->tokenizeCsv($candidate->fragrance_family);
            $candOccasions = $this->tokenizeCsv($candidate->occasion);
            $candPrice = (float) $candidate->display_price;

            $sameBase = $targetBase !== '' && $candBase !== '' && $targetBase === $candBase;
            $comboContainsTarget = $candidate->comboItems->contains('id', $product->id)
                || ($targetBase !== '' && mb_strlen($targetBase) >= 4 && str_contains(mb_strtolower($candidate->name), $targetBase) && strtolower((string) $candidate->bottle_size) === 'combo');
            $targetContainsCand = in_array($candidate->id, $targetComboChildIds, true);

            if ($sameBase) {
                $score += 28;
                $ml = $candidate->ml_label;
                $reasons[] = $ml ? "Also in {$ml}" : 'Same fragrance';
            } elseif ($comboContainsTarget) {
                $score += 24;
                $reasons[] = 'Combo includes this scent';
            } elseif ($targetContainsCand) {
                $score += 20;
                $reasons[] = 'Single bottle from combo';
            }

            // Shared scent notes (fuzzy token overlap)
            $sharedNotes = $this->findSharedNotes($targetNotes, $candNotes);
            if (!empty($sharedNotes)) {
                $score += min(42, count($sharedNotes) * 14);
                $topNotes = array_slice($sharedNotes, 0, 2);
                $reasons[] = 'Similar notes: ' . implode(', ', $topNotes);
            }

            // Shared fragrance family
            $sharedFamilies = array_values(array_intersect($targetFamilies, $candFamilies));
            if (!empty($sharedFamilies)) {
                $score += min(36, count($sharedFamilies) * 18);
                if (empty($sharedNotes)) {
                    $reasons[] = ucwords($sharedFamilies[0]) . ' scent';
                }
            }

            // Gender match (strongly separate Men vs Women unless Unisex)
            if ($targetGender !== '' && $candGender !== '') {
                if ($targetGender === $candGender) {
                    $score += 26;
                } elseif ($targetGender === 'unisex' || $candGender === 'unisex') {
                    $score += 12;
                } else {
                    $score -= 18;
                }
            }

            // Occasion overlap
            $sharedOccasions = array_values(array_intersect($targetOccasions, $candOccasions));
            if (!empty($sharedOccasions)) {
                $score += min(16, count($sharedOccasions) * 8);
            }

            // Same category / bottle size tier
            if ($product->category_id && $candidate->category_id === $product->category_id) {
                $score += 10;
            }

            // Price proximity
            if ($targetPrice > 0 && $candPrice > 0) {
                $ratio = abs($candPrice - $targetPrice) / max($targetPrice, 1);
                if ($ratio <= 0.35) {
                    $score += 10;
                } elseif ($ratio <= 0.65) {
                    $score += 5;
                }
            }

            // Quality / featured tie-breaker
            if ($candidate->is_featured) {
                $score += 4;
            }

            // Tier 1B (Order/Combo Co-Occurrence) + Tier 2 (Pre-computed Gemini Neural Embedding) boost
            if ($mlEnabled) {
                $pair = $mlService->getPairSignals((int) $product->id, (int) $candidate->id);
                if ($pair['co_bonus'] > 0) {
                    $score += $pair['co_bonus'];
                    if (empty($reasons) && $pair['co_bonus'] >= 10) {
                        $reasons[] = __('messages.ml_reason_paired');
                    }
                }
                if ($pair['embedding_bonus'] > 0) {
                    $score += $pair['embedding_bonus'];
                    if (empty($reasons) && $pair['embedding_bonus'] >= 22) {
                        $reasons[] = __('messages.ml_reason_vibe');
                    }
                }
            }

            $candidate->setAttribute('similarity_score', $score);
            $candidate->setAttribute('similarity_reason', $reasons[0] ?? ($candidate->fragrance_family ? explode(',', $candidate->fragrance_family)[0] : null));
            $candidate->setAttribute('_base_perfume_key', $candBase ?: ('id_' . $candidate->id));
            $candidate->setAttribute('_is_same_base', $sameBase);

            return $candidate;
        })->sortByDesc(fn(Product $c) => (float) $c->getAttribute('similarity_score'))
          ->values();

        // Diversity pass: allow at most 2 items with the same base perfume name so user discovers other scents too
        $selected = collect();
        $baseCounts = [];
        $deferred = collect();

        foreach ($scored as $cand) {
            $baseKey = (string) $cand->getAttribute('_base_perfume_key');
            $maxForBase = $cand->getAttribute('_is_same_base') ? 2 : 1;

            if (($baseCounts[$baseKey] ?? 0) < $maxForBase) {
                $selected->push($cand);
                $baseCounts[$baseKey] = ($baseCounts[$baseKey] ?? 0) + 1;
                if ($selected->count() >= $limit) {
                    break;
                }
            } else {
                $deferred->push($cand);
            }
        }

        // Fill any remaining slots if catalog is small
        if ($selected->count() < $limit) {
            foreach ($deferred as $cand) {
                $selected->push($cand);
                if ($selected->count() >= $limit) {
                    break;
                }
            }
        }

        return $selected->values();
    }

    private function extractBasePerfumeName(Product $product): string
    {
        // Stable base perfume name saved on single perfumes (survives SEO title changes)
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
    private function tokenizeCsv(?string $csv): array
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

    /**
     * Match exact notes or shared root words (e.g. "Calabrian Bergamot" matches "Bergamot").
     *
     * @param string[] $targetNotes
     * @param string[] $candNotes
     * @return string[]
     */
    private function findSharedNotes(array $targetNotes, array $candNotes): array
    {
        if (empty($targetNotes) || empty($candNotes)) {
            return [];
        }

        $matched = [];
        foreach ($targetNotes as $tNote) {
            foreach ($candNotes as $cNote) {
                if ($tNote === $cNote) {
                    $matched[$tNote] = ucwords($tNote);
                    break;
                }
                // Check significant word match (4+ chars)
                $tWords = array_filter(explode(' ', $tNote), fn($w) => mb_strlen($w) >= 4 && !in_array($w, ['soft', 'warm', 'wild', 'dark', 'white', 'black', 'notes', 'sweet', 'fresh'], true));
                foreach ($tWords as $w) {
                    if (str_contains($cNote, $w)) {
                        $matched[$w] = ucwords($w);
                        break 2;
                    }
                }
            }
        }

        return array_values($matched);
    }
}
