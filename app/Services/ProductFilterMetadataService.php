<?php

namespace App\Services;

use App\Models\ComboPerfume;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ProductFilterMetadataService
{
    public const GENDERS = [
        'male' => 'Male',
        'female' => 'Female',
        'unisex' => 'Unisex',
    ];

    public const FRAGRANCE_FAMILIES = [
        'Fresh & Citrus',
        'Woody',
        'Spicy',
        'Sweet & Gourmand',
        'Floral',
        'Fruity',
        'Amber & Oriental',
        'Aquatic & Marine',
        'Musky & Aromatic',
    ];

    public const POPULAR_NOTES = [
        'Bergamot',
        'Vanilla',
        'Lavender',
        'Amber',
        'Musk',
        'Rose',
        'Jasmine',
        'Lemon',
        'Mint',
        'Cedar',
        'Cardamom',
        'Cinnamon',
        'Coffee',
        'Apple',
        'Tonka Bean',
        'Incense',
        'Patchouli',
        'Sandalwood',
        'Peony',
        'Strawberry',
        'Ambroxan',
        'Saffron',
        'Tobacco',
    ];

    public const OCCASIONS = [
        'Daily & Office',
        'Date Night & Evening',
        'Party & Special',
        'Summer & Fresh',
        'Winter & Warm',
        'Gift & Combo',
    ];

    public const BOTTLE_SIZES = [
        '5ml' => '5ml Mini',
        '6ml' => '6ml Pocket',
        '15ml' => '15ml Everyday',
        '30ml' => '30ml Signature',
        'combo' => 'Combo Pack',
    ];

    private const FAMILY_KEYWORDS = [
        'Fresh & Citrus' => [
            'bergamot', 'lemon', 'grapefruit', 'orange', 'citron', 'tangerine', 'neroli',
            'citrus', 'fresh', 'black tea', 'lime', 'mandarin',
        ],
        'Woody' => [
            'cedar', 'cedarwood', 'sandalwood', 'birch', 'oakmoss', 'vetiver', 'wood',
            'woods', 'woody', 'amberwood', 'patchouli', 'fir resin', 'oud',
        ],
        'Spicy' => [
            'pepper', 'pink pepper', 'sichuan pepper', 'cinnamon', 'cardamom', 'ginger',
            'nutmeg', 'saffron', 'star anise', 'anise', 'spicy', 'elemi',
        ],
        'Sweet & Gourmand' => [
            'vanilla', 'caramel', 'toffee', 'praline', 'coffee', 'cocoa', 'honey',
            'brown sugar', 'sugar', 'whipped cream', 'coconut', 'tonka', 'dates',
            'chestnut', 'rum', 'almond', 'sweet', 'gourmand',
        ],
        'Floral' => [
            'rose', 'jasmine', 'gardenia', 'peony', 'iris', 'lavender', 'orchid',
            'tuberose', 'lily', 'white flowers', 'blossom', 'honeysuckle', 'heliotrope', 'floral',
        ],
        'Fruity' => [
            'apple', 'pear', 'pineapple', 'blackcurrant', 'berry', 'berries', 'strawberry',
            'raspberry', 'blackberry', 'plum', 'passionfruit', 'tropical', 'blood orange', 'fruity',
        ],
        'Amber & Oriental' => [
            'amber', 'amberwood', 'ambergris', 'incense', 'tobacco', 'oud', 'resin', 'oriental', 'warm',
        ],
        'Aquatic & Marine' => [
            'marine', 'sea water', 'sea', 'water', 'aquatic', 'mint', 'rosemary', 'sage',
            'ice', 'cool', 'frozen', 'juniper',
        ],
        'Musky & Aromatic' => [
            'musk', 'white musk', 'soft musk', 'ambroxan', 'aromatic', 'powdery',
        ],
    ];

    /**
     * Infer gender, scent_notes, fragrance_family, bottle_size, and occasion for any product.
     *
     * @return array{gender: string, scent_notes: ?string, fragrance_family: ?string, bottle_size: ?string, occasion: ?string}
     */
    public function inferMetadata(Product $product, ?Collection $comboPerfumes = null): array
    {
        $product->loadMissing(['category', 'comboItems.category']);

        if ($comboPerfumes === null && Schema::hasTable('combo_perfumes')) {
            $comboPerfumes = ComboPerfume::orderBy('id')->get();
        }
        $comboPerfumes = $comboPerfumes ?? collect();

        $name = trim((string) $product->name);
        $nameLower = mb_strtolower($name);
        $desc = trim((string) ($product->description ?? ''));
        $catName = trim((string) ($product->category?->name ?? ''));
        $combinedText = mb_strtolower($name . ' ' . $catName . ' ' . $desc);

        // 1. Match against combo_perfumes catalog (single perfumes OR combos mentioning perfume names)
        $matchedPerfumes = $this->matchComboPerfumes($name, $combinedText, $comboPerfumes);

        // 2. Determine bottle_size
        $bottleSize = $this->inferBottleSize($name, $catName, $product);

        // 3. Determine gender
        $gender = $this->inferGender($nameLower, $catName, $desc, $product, $matchedPerfumes);

        // 4. Determine scent_notes
        $scentNotes = $this->inferScentNotes($desc, $product, $matchedPerfumes);

        // 5. Determine fragrance_family from notes + combined text
        $familySource = trim(($scentNotes ?? '') . ' ' . $name . ' ' . $desc);
        $families = $this->inferFragranceFamilies($familySource);
        $fragranceFamily = !empty($families) ? implode(', ', $families) : null;

        // 6. Determine occasion
        $occasions = $this->inferOccasions($families, $bottleSize, $combinedText);
        $occasion = !empty($occasions) ? implode(', ', $occasions) : null;

        return [
            'gender' => $gender,
            'scent_notes' => $scentNotes,
            'fragrance_family' => $fragranceFamily,
            'bottle_size' => $bottleSize,
            'occasion' => $occasion,
        ];
    }

    /**
     * Infer metadata directly for a ComboPerfume + bottle size (used when syncing single products).
     *
     * @return array{gender: string, scent_notes: ?string, fragrance_family: ?string, bottle_size: ?string, occasion: ?string}
     */
    public function inferMetadataForComboPerfume(ComboPerfume $perfume, string $displaySize): array
    {
        $gender = in_array($perfume->gender, ['male', 'female', 'unisex'], true)
            ? $perfume->gender
            : 'unisex';

        $notes = !empty($perfume->notes) ? trim($perfume->notes) : null;
        $bottleSize = $this->normalizeBottleSize($displaySize);
        $families = $this->inferFragranceFamilies(trim(($notes ?? '') . ' ' . $perfume->name));
        $occasions = $this->inferOccasions($families, $bottleSize, mb_strtolower($perfume->name . ' ' . ($notes ?? '')));

        return [
            'gender' => $gender,
            'scent_notes' => $notes,
            'fragrance_family' => !empty($families) ? implode(', ', $families) : null,
            'bottle_size' => $bottleSize,
            'occasion' => !empty($occasions) ? implode(', ', $occasions) : null,
        ];
    }

    /**
     * Backfill fragrance filter metadata on all existing products.
     */
    public function backfillAllProducts(bool $overwrite = false): int
    {
        if (!Schema::hasTable('products') || !Schema::hasColumn('products', 'gender')) {
            return 0;
        }

        $comboPerfumes = Schema::hasTable('combo_perfumes')
            ? ComboPerfume::orderBy('id')->get()
            : collect();

        $updated = 0;

        // Pass 1: Backfill non-combo / single products first so combo products inherit rich child metadata
        $products = Product::with(['category', 'comboItems.category'])->orderBy('id')->get();

        foreach ($products as $product) {
            if ($this->applyMetadataToProduct($product, $comboPerfumes, $overwrite)) {
                $updated++;
            }
        }

        // Pass 2: Re-check products with linked comboItems now that children are populated
        $comboProducts = Product::with(['category', 'comboItems.category'])
            ->whereHas('comboItems')
            ->get();

        foreach ($comboProducts as $product) {
            if ($this->applyMetadataToProduct($product, $comboPerfumes, $overwrite)) {
                $updated++;
            }
        }

        return $updated;
    }

    private function applyMetadataToProduct(Product $product, Collection $comboPerfumes, bool $overwrite): bool
    {
        $inferred = $this->inferMetadata($product, $comboPerfumes);
        $changes = [];

        foreach (['gender', 'scent_notes', 'fragrance_family', 'bottle_size', 'occasion'] as $field) {
            $current = trim((string) ($product->{$field} ?? ''));
            $newVal = $inferred[$field] ?? null;
            if (($overwrite || $current === '') && !empty($newVal) && $current !== $newVal) {
                $changes[$field] = $newVal;
            }
        }

        if (!empty($changes)) {
            $product->update($changes);
            return true;
        }

        return false;
    }

    /**
     * Public wrapper: detect catalogue perfumes mentioned in a text (longest names first, no double matches).
     */
    public function detectComboPerfumes(string $name, string $text, Collection $comboPerfumes): Collection
    {
        return $this->matchComboPerfumes($name, mb_strtolower($text), $comboPerfumes);
    }

    private function matchComboPerfumes(string $name, string $combinedText, Collection $comboPerfumes): Collection
    {
        if ($comboPerfumes->isEmpty()) {
            return collect();
        }

        // Strip trailing size & gender qualifier for exact base match (e.g. "Vampire Blood (Female) 15ml")
        $stripped = trim(preg_replace('/\b\d+\s*ml\b/i', '', $name));
        $genderQualifier = null;
        if (preg_match('/\((male|female|unisex)\)/i', $stripped, $gm)) {
            $genderQualifier = strtolower($gm[1]);
            $stripped = trim(preg_replace('/\((male|female|unisex)\)/i', '', $stripped));
        }
        $strippedLower = mb_strtolower(preg_replace('/\s+/', ' ', $stripped));

        // 1. Exact single perfume name match
        $exactMatches = $comboPerfumes->filter(function (ComboPerfume $cp) use ($strippedLower, $genderQualifier) {
            if (mb_strtolower(trim($cp->name)) !== $strippedLower) {
                return false;
            }
            if ($genderQualifier !== null && strtolower((string) $cp->gender) !== $genderQualifier) {
                return false;
            }
            return true;
        });

        if ($exactMatches->isNotEmpty()) {
            return $exactMatches->values();
        }

        // 2. Substring match inside combo titles/descriptions (prefer longer perfume names first to avoid "YSL" matching "YSL Black Opium")
        $sorted = $comboPerfumes->sortByDesc(fn(ComboPerfume $cp) => mb_strlen($cp->name));
        $matched = collect();
        $matchedLowerNames = [];

        foreach ($sorted as $cp) {
            $cpName = mb_strtolower(trim($cp->name));
            if ($cpName === '' || mb_strlen($cpName) < 3) {
                continue;
            }
            // Skip short name if a longer name containing it already matched
            $alreadyCovered = false;
            foreach ($matchedLowerNames as $prev) {
                if (str_contains($prev, $cpName)) {
                    $alreadyCovered = true;
                    break;
                }
            }
            if ($alreadyCovered) {
                continue;
            }

            $pattern = '/(?<![a-z0-9])' . preg_quote($cpName, '/') . '(?![a-z0-9])/iu';
            if (preg_match($pattern, $combinedText)) {
                $matched->push($cp);
                $matchedLowerNames[] = $cpName;
            }
        }

        return $matched->values();
    }

    private function inferBottleSize(string $name, string $catName, Product $product): ?string
    {
        $isCombo = $product->comboItems->isNotEmpty()
            || preg_match('/\b(combo|collection|pack|set|bundle|pcs|পিস|কম্বো|কালেকশন)\b/iu', $name . ' ' . $catName);

        if ($isCombo) {
            return 'combo';
        }

        if ($catName !== '' && preg_match('/\b(\d+)\s*ml\b/i', $catName, $m)) {
            return strtolower($m[1] . 'ml');
        }

        if (preg_match('/\b(\d+)\s*ml\b/i', $name, $m)) {
            return strtolower($m[1] . 'ml');
        }

        return null;
    }

    public function normalizeBottleSize(?string $raw): ?string
    {
        $val = strtolower(trim((string) $raw));
        if ($val === '') {
            return null;
        }
        if (str_contains($val, 'combo') || str_contains($val, 'pack')) {
            return 'combo';
        }
        if (preg_match('/(\d+)\s*ml/i', $val, $m)) {
            return $m[1] . 'ml';
        }
        return $val;
    }

    private function inferGender(
        string $nameLower,
        string $catName,
        string $desc,
        Product $product,
        Collection $matchedPerfumes
    ): string {
        $catAndName = mb_strtolower($nameLower . ' ' . $catName);

        // Explicit gender markers in title / category
        if (preg_match('/\b(female|women|women\'s|woman|ladies|for her|girl)\b/iu', $catAndName) || str_contains($catAndName, 'মেয়ে') || str_contains($catAndName, 'নারী')) {
            return 'female';
        }
        if (preg_match('/\b(male|men|men\'s|man|for him|gentleman)\b/iu', $catAndName) || str_contains($catAndName, 'ছেলে') || str_contains($catAndName, 'পুরুষ')) {
            return 'male';
        }
        if (preg_match('/\bunisex\b/iu', $catAndName)) {
            return 'unisex';
        }

        // From linked comboItems
        if ($product->comboItems->isNotEmpty()) {
            $childGenders = $product->comboItems->pluck('gender')->filter()->unique()->values();
            if ($childGenders->count() === 1) {
                return (string) $childGenders->first();
            }
            if ($childGenders->count() > 1) {
                return 'unisex';
            }
        }

        // From matched combo_perfumes
        if ($matchedPerfumes->isNotEmpty()) {
            $genders = $matchedPerfumes->pluck('gender')->filter()->unique()->values();
            if ($genders->count() === 1) {
                return (string) $genders->first();
            }
            if ($genders->count() > 1) {
                return 'unisex';
            }
        }

        // From description cues
        $descLower = mb_strtolower($desc);
        if (str_contains($descLower, 'suitable for women') || str_contains($descLower, 'women (female)')) {
            return 'female';
        }
        if (str_contains($descLower, 'suitable for men') || str_contains($descLower, 'men (male)')) {
            return 'male';
        }

        return 'unisex';
    }

    private function inferScentNotes(string $desc, Product $product, Collection $matchedPerfumes): ?string
    {
        $notes = [];

        // 1. From matched combo_perfumes
        foreach ($matchedPerfumes as $cp) {
            if (!empty($cp->notes)) {
                foreach (explode(',', $cp->notes) as $part) {
                    $clean = trim($part);
                    if ($clean !== '') {
                        $notes[mb_strtolower($clean)] = $clean;
                    }
                }
            }
        }

        // 2. From linked comboItems
        if ($product->comboItems->isNotEmpty()) {
            foreach ($product->comboItems as $child) {
                if (!empty($child->scent_notes)) {
                    foreach (explode(',', $child->scent_notes) as $part) {
                        $clean = trim($part);
                        if ($clean !== '') {
                            $notes[mb_strtolower($clean)] = $clean;
                        }
                    }
                }
            }
        }

        // 3. Extract from "Fragrance Notes:" line in description if still empty
        if (empty($notes) && preg_match('/Fragrance Notes:\s*(?:\r?\n)+\s*[•\-\*]?\s*([^\r\n]+)/iu', $desc, $m)) {
            $line = trim($m[1]);
            if ($line !== '' && !str_contains(strtolower($line), 'balanced top, heart')) {
                foreach (explode(',', $line) as $part) {
                    $clean = trim($part, " \t\n\r\0\x0B.");
                    if ($clean !== '') {
                        $notes[mb_strtolower($clean)] = $clean;
                    }
                }
            }
        }

        // 4. Keyword scan in description if still empty
        if (empty($notes) && $desc !== '') {
            $descLower = mb_strtolower($desc);
            foreach (self::POPULAR_NOTES as $popular) {
                if (preg_match('/(?<![a-z])' . preg_quote(mb_strtolower($popular), '/') . '(?![a-z])/iu', $descLower)) {
                    $notes[mb_strtolower($popular)] = $popular;
                }
            }
        }

        if (empty($notes)) {
            return null;
        }

        return implode(', ', array_slice(array_values($notes), 0, 14));
    }

    /**
     * @return string[]
     */
    public function inferFragranceFamilies(string $text): array
    {
        $lower = mb_strtolower($text);
        if ($lower === '') {
            return [];
        }

        $scores = [];
        foreach (self::FAMILY_KEYWORDS as $family => $keywords) {
            $hits = 0;
            foreach ($keywords as $kw) {
                if (preg_match('/(?<![a-z])' . preg_quote($kw, '/') . '(?![a-z])/iu', $lower)) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $scores[$family] = $hits;
            }
        }

        arsort($scores);
        return array_slice(array_keys($scores), 0, 3);
    }

    /**
     * @param string[] $families
     * @return string[]
     */
    public function inferOccasions(array $families, ?string $bottleSize, string $lowerText): array
    {
        $occasions = [];

        if (in_array('Fresh & Citrus', $families, true) || in_array('Aquatic & Marine', $families, true)) {
            $occasions[] = 'Daily & Office';
            $occasions[] = 'Summer & Fresh';
        }
        if (in_array('Floral', $families, true) || in_array('Fruity', $families, true)) {
            $occasions[] = 'Daily & Office';
            $occasions[] = 'Date Night & Evening';
        }
        if (in_array('Sweet & Gourmand', $families, true) || in_array('Amber & Oriental', $families, true)) {
            $occasions[] = 'Date Night & Evening';
            $occasions[] = 'Winter & Warm';
        }
        if (in_array('Spicy', $families, true) || in_array('Woody', $families, true)) {
            $occasions[] = 'Party & Special';
            $occasions[] = 'Date Night & Evening';
        }
        if (in_array('Musky & Aromatic', $families, true) && empty($occasions)) {
            $occasions[] = 'Daily & Office';
        }
        if ($bottleSize === 'combo' || str_contains($lowerText, 'gift') || str_contains($lowerText, 'combo')) {
            $occasions[] = 'Gift & Combo';
        }
        if (empty($occasions)) {
            $occasions[] = 'Daily & Office';
        }

        return array_values(array_unique($occasions));
    }
}
