<?php

namespace App\Services;

use App\Models\ComboPerfume;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Generates SEO-friendly product titles and clear Bangla descriptions for single perfumes,
 * combo packs and bundles. Slugs are never touched so live ads / indexed URLs keep working.
 */
class ProductSeoContentService
{
    public const SINGLE_SIZES = ['5ml', '6ml', '15ml', '30ml'];

    private const COMBO_PATTERN = '/(?<![a-z])(combo|collection|pack|set|bundle|pcs?|pis|pieces)(?![a-z])|কম্বো|কালেকশন|প্যাক|সেট|পিস/iu';

    private const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    private const EN_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /** Bangla transliteration of the perfume catalogue (lower-cased keys). */
    private const PERFUME_BN = [
        'bleu de chanel' => 'ব্লু দ্য শ্যানেল',
        'dior sauvage' => 'ডিওর সভাজ',
        'creed aventus' => 'ক্রিড অ্যাভেন্টাস',
        'acqua di gio profumo' => 'অ্যাকোয়া ডি জিও প্রোফুমো',
        'versace eros' => 'ভার্সাচে ইরোস',
        'hawas fire' => 'হাওয়াস ফায়ার',
        'azzaro the most wanted' => 'আজারো দ্য মোস্ট ওয়ান্টেড',
        'ysl' => 'ওয়াইএসএল',
        'stronger with you' => 'স্ট্রংগার উইথ ইউ',
        'vampire blood' => 'ভ্যাম্পায়ার ব্লাড',
        'srk' => 'এসআরকে',
        'hawas ice' => 'হাওয়াস আইস',
        'le male gaultier' => 'লে মেল গল্টিয়ে',
        'xerjoff naxos' => 'জারজফ নাক্সোস',
        'cool water' => 'কুল ওয়াটার',
        'imagination' => 'ইমাজিনেশন',
        'lataffa khamrah' => 'লাতাফা খামরাহ',
        'stronger with you absolutely' => 'স্ট্রংগার উইথ ইউ অ্যাবসোলিউটলি',
        'gucci flora gorgeous gardenia' => 'গুচি ফ্লোরা গর্জাস গার্ডেনিয়া',
        'ysl black opium' => 'ওয়াইএসএল ব্ল্যাক ওপিয়াম',
        'miss dior' => 'মিস ডিওর',
        'burberry her' => 'বারবেরি হার',
        'ariana grande cloud' => 'আরিয়ানা গ্র্যান্ডে ক্লাউড',
        "victoria's secret bombshell" => 'ভিক্টোরিয়াস সিক্রেট বম্বশেল',
        'carolina herrera good girl' => 'ক্যারোলিনা হেরেরা গুড গার্ল',
        'tommy girl' => 'টমি গার্ল',
        'baccarat rouge' => 'বাকারা রুজ',
        'lataffa yara pink' => 'লাতাফা ইয়ারা পিংক',
        'chanel coco' => 'শ্যানেল কোকো',
    ];

    private const NOTE_BN = [
        'grapefruit' => 'গ্রেপফ্রুট', 'lemon' => 'লেবু', 'mint' => 'পুদিনা', 'incense' => 'ধূপ',
        'cedarwood' => 'সিডারউড', 'sandalwood' => 'চন্দন', 'calabrian bergamot' => 'ক্যালাব্রিয়ান বার্গামট',
        'sichuan pepper' => 'সিচুয়ান গোলমরিচ', 'lavender' => 'ল্যাভেন্ডার', 'ambroxan' => 'অ্যাম্ব্রক্সান',
        'pineapple' => 'আনারস', 'blackcurrant' => 'ব্ল্যাককারেন্ট', 'birch' => 'বার্চ কাঠ', 'oakmoss' => 'ওকমস',
        'musk' => 'মাস্ক', 'marine notes' => 'সামুদ্রিক নোটস', 'bergamot' => 'বার্গামট', 'rosemary' => 'রোজমেরি',
        'patchouli' => 'প্যাচৌলি', 'green apple' => 'সবুজ আপেল', 'tonka bean' => 'টঙ্কা বিন', 'vanilla' => 'ভ্যানিলা',
        'spicy cinnamon' => 'মশলাদার দারুচিনি', 'cardamom' => 'এলাচ', 'amber' => 'অ্যাম্বার', 'woody musk' => 'উডি মাস্ক',
        'toffee caramel' => 'টফি ক্যারামেল', 'amberwood' => 'অ্যাম্বারউড', 'apple' => 'আপেল', 'ginger' => 'আদা',
        'sage' => 'সেজ', 'juniper berries' => 'জুনিপার বেরি', 'tonka' => 'টঙ্কা', 'pink pepper' => 'পিঙ্ক পেপার',
        'chestnut' => 'চেস্টনাট', 'blood orange' => 'ব্লাড অরেঞ্জ', 'dark plum' => 'ডার্ক প্লাম', 'wild berries' => 'বুনো বেরি',
        'warm amber' => 'উষ্ণ অ্যাম্বার', 'spicy pepper' => 'মশলাদার গোলমরিচ', 'warm woods' => 'উষ্ণ উডি নোটস',
        'vetiver' => 'ভেটিভার', 'frozen apple' => 'ফ্রোজেন আপেল', 'italian lemon' => 'ইতালিয়ান লেবু', 'star anise' => 'স্টার অ্যানিস',
        'plum' => 'প্লাম', 'cinnamon' => 'দারুচিনি', 'honey' => 'মধু', 'tobacco' => 'টোব্যাকো লিফ', 'sea water' => 'সমুদ্রের পানি',
        'citron' => 'সিট্রন', 'neroli' => 'নেরোলি', 'black tea' => 'ব্ল্যাক টি', 'nutmeg' => 'জায়ফল', 'dates' => 'খেজুর',
        'praline' => 'প্রালিন', 'rum' => 'রাম', 'elemi' => 'এলেমি', 'madagascar vanilla' => 'মাদাগাস্কার ভ্যানিলা',
        'pear blossom' => 'পিয়ার ব্লসম', 'white gardenia' => 'সাদা গার্ডেনিয়া', 'jasmine' => 'জুঁই', 'brown sugar' => 'ব্রাউন সুগার',
        'black coffee' => 'ব্ল্যাক কফি', 'white flowers' => 'সাদা ফুল', 'pear' => 'নাশপাতি', 'cedar' => 'সিডার', 'peony' => 'পিওনি',
        'rose' => 'গোলাপ', 'lily of the valley' => 'লিলি অব দ্য ভ্যালি', 'iris' => 'আইরিস', 'soft musk' => 'সফট মাস্ক',
        'strawberry' => 'স্ট্রবেরি', 'raspberry' => 'র‍্যাস্পবেরি', 'blackberry' => 'ব্ল্যাকবেরি', 'whipped cream' => 'হুইপড ক্রিম',
        'coconut' => 'নারকেল', 'passionfruit' => 'প্যাশনফ্রুট', 'vanilla orchid' => 'ভ্যানিলা অর্কিড', 'almond' => 'কাঠবাদাম',
        'coffee' => 'কফি', 'tuberose' => 'রজনীগন্ধা', 'cocoa' => 'কোকো', 'apple blossom' => 'অ্যাপল ব্লসম', 'tangerine' => 'ট্যাঞ্জারিন',
        'honeysuckle' => 'হানিসাকল', 'saffron' => 'জাফরান', 'ambergris' => 'অ্যাম্বারগ্রিস', 'fir resin' => 'ফির রেজিন',
        'orchid' => 'অর্কিড', 'heliotrope' => 'হেলিওট্রোপ', 'tropical fruits' => 'ট্রপিক্যাল ফল', 'orange' => 'কমলা',
        'white musk' => 'হোয়াইট মাস্ক', 'wild strawberry' => 'বুনো স্ট্রবেরি', 'red rose' => 'লাল গোলাপ', 'sweet musk' => 'সুইট মাস্ক',
    ];

    private const FAMILY_BN = [
        'Fresh & Citrus' => 'সতেজ ও সাইট্রাস',
        'Woody' => 'উডি (কাঠের ঘ্রাণ)',
        'Spicy' => 'স্পাইসি (মশলাদার)',
        'Sweet & Gourmand' => 'মিষ্টি ও গুরমান্ড',
        'Floral' => 'ফ্লোরাল (ফুলের ঘ্রাণ)',
        'Fruity' => 'ফ্রুটি (ফলের ঘ্রাণ)',
        'Amber & Oriental' => 'অ্যাম্বার ও ওরিয়েন্টাল',
        'Aquatic & Marine' => 'অ্যাকুয়াটিক ও মেরিন',
        'Musky & Aromatic' => 'মাস্কি ও অ্যারোমেটিক',
    ];

    private const OCCASION_BN = [
        'Daily & Office' => 'প্রতিদিনের ব্যবহার ও অফিস',
        'Date Night & Evening' => 'ডেট নাইট ও সন্ধ্যার আয়োজন',
        'Party & Special' => 'পার্টি ও বিশেষ অনুষ্ঠান',
        'Summer & Fresh' => 'গরম ও সতেজ দিন',
        'Winter & Warm' => 'শীত ও উষ্ণ আবহাওয়া',
        'Gift & Combo' => 'উপহার দেওয়ার জন্য',
    ];

    private const SIZE_FACTS = [
        '5ml' => [
            'use' => 'মিনি পকেট স্প্রে বোতল — নতুন ঘ্রাণ ট্রাই করা, পকেট/ব্যাগে রাখা ও ভ্রমণের জন্য দারুণ',
            'sprays' => 'প্রায় ৫০–৭০ স্প্রে',
        ],
        '6ml' => [
            'use' => 'কমপ্যাক্ট পকেট স্প্রে বোতল — পছন্দের ঘ্রাণ ট্রাই করা, পকেটে রাখা ও ভ্রমণের জন্য উপযোগী',
            'sprays' => 'প্রায় ৬০–৮০ স্প্রে',
        ],
        '15ml' => [
            'use' => 'সহজে বহনযোগ্য স্প্রে বোতল — অফিস, ইউনিভার্সিটি ও প্রতিদিনের ব্যবহারের জন্য সঠিক সাইজ',
            'sprays' => 'প্রায় ১৫০–২০০ স্প্রে',
        ],
        '30ml' => [
            'use' => 'সিগনেচার স্প্রে বোতল — দীর্ঘদিনের ব্যবহার ও উপহার দেওয়ার জন্য সেরা',
            'sprays' => 'প্রায় ৩০০–৪০০ স্প্রে',
        ],
    ];

    private ?Collection $comboPerfumeCache = null;

    public function __construct(private ?ProductFilterMetadataService $filterMetadata = null)
    {
        $this->filterMetadata ??= app(ProductFilterMetadataService::class);
    }

    /* ------------------------------------------------------------------ */
    /* Small helpers                                                       */
    /* ------------------------------------------------------------------ */

    public function bnDigits(string|int|float $value): string
    {
        return str_replace(self::EN_DIGITS, self::BN_DIGITS, (string) $value);
    }

    public function enDigits(string $value): string
    {
        return str_replace(self::BN_DIGITS, self::EN_DIGITS, $value);
    }

    public function normalizeSize(?string $size): string
    {
        return strtolower(preg_replace('/\s+/', '', (string) $size));
    }

    public function sizeLabelBn(string $size): string
    {
        $n = (int) preg_replace('/\D+/', '', $size);
        return $n > 0 ? $this->bnDigits($n) . ' মি.লি.' : $size;
    }

    public function perfumeBn(string $name): ?string
    {
        return self::PERFUME_BN[mb_strtolower(trim($name))] ?? null;
    }

    /** @return string[] Bangla notes with the English term in brackets, e.g. "বার্গামট (Bergamot)". */
    public function notesBn(?string $csv, int $limit = 10): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $csv))) as $note) {
            $bn = self::NOTE_BN[mb_strtolower($note)] ?? null;
            $out[] = $bn ? "{$bn} ({$note})" : $note;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    private function mapCsv(?string $csv, array $dict): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $csv))) as $item) {
            $out[] = $dict[$item] ?? $item;
        }
        return array_values(array_unique($out));
    }

    public function genderMeta(?string $gender): array
    {
        return match (strtolower((string) $gender)) {
            'male' => ['key' => 'male', 'en' => 'Men', 'bn' => 'পুরুষদের জন্য', 'bn_short' => 'পুরুষ'],
            'female' => ['key' => 'female', 'en' => 'Women', 'bn' => 'নারীদের জন্য', 'bn_short' => 'নারী'],
            default => ['key' => 'unisex', 'en' => 'Unisex', 'bn' => 'ছেলে ও মেয়ে সবার জন্য (ইউনিসেক্স)', 'bn_short' => 'ইউনিসেক্স'],
        };
    }

    private function comboPerfumes(): Collection
    {
        if ($this->comboPerfumeCache === null) {
            $this->comboPerfumeCache = Schema::hasTable('combo_perfumes')
                ? ComboPerfume::orderBy('id')->get()
                : collect();
        }
        return $this->comboPerfumeCache;
    }

    private function hasBangla(string $text): bool
    {
        return (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $text);
    }

    private function cleanCap(string $text): string
    {
        $text = trim($text);
        // ALL-CAPS brand words (e.g. NAWARIKA) -> Nawarika; keep short acronyms
        return preg_replace_callback('/\b([A-Z]{4,})\b/u', fn ($m) => ucfirst(strtolower($m[1])), $text);
    }

    /* ------------------------------------------------------------------ */
    /* Single perfume content                                              */
    /* ------------------------------------------------------------------ */

    public function singleTitle(string $perfume, ?string $gender, string $size): string
    {
        $perfume = trim($perfume);
        $size = $this->normalizeSize($size);
        return match (strtolower((string) $gender)) {
            'male' => "{$perfume} Inspired Perfume for Men – {$size}",
            'female' => "{$perfume} Inspired Perfume for Women – {$size}",
            default => "{$perfume} Inspired Unisex Perfume – {$size}",
        };
    }

    public function singleTitleBn(string $perfume, ?string $gender, string $size): string
    {
        $bn = $this->perfumeBn($perfume) ?? trim($perfume);
        $g = $this->genderMeta($gender);
        $genderPhrase = $g['key'] === 'unisex' ? 'ইউনিসেক্স' : $g['bn'];
        return "{$bn} ইন্সপায়ার্ড পারফিউম – {$genderPhrase} " . $this->sizeLabelBn($size);
    }

    /**
     * @return array{name: string, name_bn: string, description: string, description_bn: string, perfume_name: string}
     */
    public function singleContent(
        string $perfume,
        ?string $gender,
        string $size,
        ?string $notes = null,
        ?string $families = null,
        ?string $occasions = null
    ): array {
        $perfume = trim($perfume);
        $sizeKey = $this->normalizeSize($size);
        $g = $this->genderMeta($gender);
        $bnName = $this->perfumeBn($perfume);
        $nameBnLabel = $bnName ? "{$bnName} ({$perfume})" : $perfume;
        $facts = self::SIZE_FACTS[$sizeKey] ?? [
            'use' => 'প্রিমিয়াম স্প্রে বোতল — সহজে বহনযোগ্য ও ব্যবহারে আরামদায়ক',
            'sprays' => 'ফাইন-মিস্ট স্প্রে',
        ];
        $sizeBn = $this->sizeLabelBn($size);

        $titleBn = $this->singleTitleBn($perfume, $gender, $size);

        $lines = [];
        $lines[] = "{$titleBn}\n";
        $lines[] = "Nawarika-র {$perfume} ইন্সপায়ার্ড পারফিউম — {$g['bn']}। বিশ্বখ্যাত {$perfume}-এর জনপ্রিয় ঘ্রাণ থেকে অনুপ্রাণিত এই ফ্র্যাগ্রান্স দীর্ঘস্থায়ী ও আকর্ষণীয়; আর {$sizeBn} সাইজটি {$facts['use']}।";
        $lines[] = '';
        $lines[] = '📌 এক নজরে:';
        $lines[] = "• পারফিউম: {$nameBnLabel} ইন্সপায়ার্ড";
        $lines[] = "• কাদের জন্য: {$g['bn']}";
        $lines[] = "• সাইজ: {$sizeBn} স্প্রে বোতল";
        $familyList = $this->mapCsv($families, self::FAMILY_BN);
        if (!empty($familyList)) {
            $lines[] = '• ঘ্রাণের ধরন: ' . implode(', ', $familyList);
        }
        $lines[] = '• ব্র্যান্ড: Nawarika';
        $lines[] = '• পেমেন্ট: ক্যাশ অন ডেলিভারি (পণ্য হাতে পেয়ে মূল্য পরিশোধ)';

        $noteList = $this->notesBn($notes);
        if (!empty($noteList)) {
            $lines[] = '';
            $lines[] = '🌿 ঘ্রাণের নোটস (Fragrance Notes):';
            $lines[] = '• ' . implode(', ', $noteList);
        }

        $lines[] = '';
        $lines[] = '✨ কেন কিনবেন:';
        $lines[] = '• দীর্ঘস্থায়ী ঘ্রাণ — বাংলাদেশের আবহাওয়ায় ব্যবহারের উপযোগী';
        $lines[] = "• ফাইন-মিস্ট স্প্রে অ্যাটোমাইজার ({$facts['sprays']}, ব্যবহারের ধরন অনুযায়ী কম-বেশি হতে পারে)";
        $lines[] = '• গ্লাস স্প্রে বোতল — ব্যাগ বা পকেটে বহন করা সহজ';
        $lines[] = '• ডিজাইনার ব্র্যান্ডের দামের তুলনায় অনেক সাশ্রয়ী';

        $occasionList = $this->mapCsv($occasions, self::OCCASION_BN);
        $occasionList = array_values(array_filter($occasionList, fn ($o) => $o !== self::OCCASION_BN['Gift & Combo']));
        if (!empty($occasionList)) {
            $lines[] = '';
            $lines[] = '🎯 কখন ব্যবহার করবেন:';
            $lines[] = '• ' . implode(', ', array_slice($occasionList, 0, 4));
        }

        $lines[] = '';
        $lines[] = '💡 ব্যবহারবিধি:';
        $lines[] = '• কবজি, গলার দুই পাশ ও কানের পেছনে ১৫–২০ সেমি দূর থেকে স্প্রে করুন। স্প্রে করে ঘষবেন না — তাতে ঘ্রাণ দ্রুত উড়ে যেতে পারে।';

        $lines[] = '';
        $lines[] = '🚚 অর্ডার ও ডেলিভারি:';
        $lines[] = '• সারা বাংলাদেশে হোম ডেলিভারি — ক্যাশ অন ডেলিভারি সুবিধা আছে।';
        $lines[] = '• অর্ডারের পর কনফার্মেশনের জন্য আমাদের টিম ফোন করতে পারে — অনুগ্রহ করে ফোন রিসিভ করুন।';

        $lines[] = '';
        $lines[] = 'ℹ️ জেনে রাখুন: এটি Nawarika-র নিজস্ব ইন্সপায়ার্ড ফ্র্যাগ্রান্স; উল্লিখিত ব্র্যান্ডের অফিসিয়াল পণ্য নয়। ঘ্রাণ ত্বক ও শরীরের গঠনভেদে ভিন্নভাবে অনুভূত হতে পারে।';

        if (Setting::get('custom_combo_enabled', '1') !== '0') {
            $lines[] = '';
            $lines[] = '🎁 একাধিক ঘ্রাণ চান? আমাদের "Customise Your Perfume Combo" পেজ থেকে পছন্দমতো ঘ্রাণ বেছে নিজের কম্বো বানিয়ে নিন।';
        }

        $description = implode("\n", $lines);

        return [
            'name' => $this->singleTitle($perfume, $gender, $size),
            'name_bn' => $titleBn,
            'description' => $description,
            'description_bn' => $description,
            'perfume_name' => $perfume,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Product classification                                              */
    /* ------------------------------------------------------------------ */

    public function isCombo(Product $product): bool
    {
        $product->loadMissing(['category', 'comboItems']);
        if ($product->comboItems->isNotEmpty() || strtolower((string) $product->bottle_size) === 'combo') {
            return true;
        }
        $text = (string) $product->name . ' ' . (string) ($product->category?->name ?? '');
        return (bool) preg_match(self::COMBO_PATTERN, $text);
    }

    public function singleSize(Product $product): ?string
    {
        $candidates = [
            $this->normalizeSize($product->bottle_size),
            $this->normalizeSize($product->category?->name),
        ];
        if (preg_match('/(\d+)\s*ml/i', (string) $product->name, $m)) {
            $candidates[] = $m[1] . 'ml';
        }
        foreach ($candidates as $c) {
            if (in_array($c, self::SINGLE_SIZES, true)) {
                return $c;
            }
        }
        return null;
    }

    /**
     * @return array{0: string, 1: ?ComboPerfume}
     */
    private function resolveSingleBase(Product $product, Collection $comboPerfumes): array
    {
        $gender = strtolower((string) $product->gender);
        $base = trim((string) ($product->perfume_name ?? ''));

        if ($base === '') {
            $stripped = $this->stripSeoSingleSuffix((string) $product->name);
            if (preg_match('/\((male|female|unisex)\)/i', $stripped, $gm)) {
                $gender = $gender ?: strtolower($gm[1]);
                $stripped = trim(preg_replace('/\((male|female|unisex)\)/i', '', $stripped));
            }
            $base = trim(preg_replace('/\s+/', ' ', $stripped), " \t\n\r\0\x0B-–—");
        }

        $matches = $comboPerfumes->filter(fn (ComboPerfume $cp) => mb_strtolower(trim($cp->name)) === mb_strtolower($base));
        $cp = $matches->first(fn (ComboPerfume $c) => $gender !== '' && strtolower((string) $c->gender) === $gender)
            ?? $matches->first();

        return [$cp ? trim($cp->name) : $base, $cp];
    }

    /**
     * Build new content for a product or null when it is not a perfume we can safely rewrite.
     *
     * @return array{type: string, name: string, name_bn: ?string, description: string, description_bn: string, perfume_name: ?string}|null
     */
    public function contentForProduct(Product $product, ?Collection $comboPerfumes = null): ?array
    {
        $product->loadMissing(['category', 'comboItems']);
        $comboPerfumes ??= $this->comboPerfumes();

        if ($this->isCombo($product)) {
            return ['type' => 'combo'] + $this->comboContent($product, $comboPerfumes);
        }

        $size = $this->singleSize($product);
        if ($size === null) {
            return null;
        }

        [$perfumeName, $cp] = $this->resolveSingleBase($product, $comboPerfumes);
        if ($perfumeName === '') {
            return null;
        }

        $gender = in_array($product->gender, ['male', 'female', 'unisex'], true)
            ? $product->gender
            : ($cp && in_array($cp->gender, ['male', 'female', 'unisex'], true) ? $cp->gender : 'unisex');

        $content = $this->singleContent(
            $perfumeName,
            $gender,
            $size,
            $product->scent_notes ?: ($cp?->notes),
            $product->fragrance_family,
            $product->occasion
        );

        return ['type' => 'single'] + $content;
    }

    /* ------------------------------------------------------------------ */
    /* Combo content                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * @return array{pieces: ?int, ml: ?int, noun: string, prefix: ?string, audience: ?string}
     */
    public function parseComboFacts(string $rawName): array
    {
        $name = $this->enDigits(trim($rawName));
        $withoutTotal = preg_replace('/\(\s*\d+\s*ml\s*total\s*\)/i', ' ', $name);

        $pieces = null;
        if (preg_match('/(\d{1,3})\s*(?:pcs?\.?|pis|pieces?|পিস|টি|টা)(?![a-z])/iu', $withoutTotal, $m)) {
            $pieces = (int) $m[1];
        } elseif (preg_match('/(\d{1,3})\s+(?:perfumes?|bottles?|scents?|fragrances?)\b/iu', $withoutTotal, $m)) {
            $pieces = (int) $m[1];
        }
        $ml = null;
        if (preg_match('/(\d{1,3})\s*(?:ml|মিলি|মি\.?\s?লি\.?)/iu', $withoutTotal, $m)) {
            $ml = (int) $m[1];
        }

        $noun = 'Combo';
        $bestPos = null;
        foreach (['combo' => 'Combo', 'collection' => 'Collection', 'pack' => 'Pack', 'set' => 'Set', 'bundle' => 'Bundle',
                  'কম্বো' => 'Combo', 'কালেকশন' => 'Collection', 'প্যাক' => 'Pack', 'সেট' => 'Set'] as $needle => $label) {
            $pos = mb_stripos($name, $needle);
            if ($pos !== false && ($bestPos === null || $pos < $bestPos)) {
                $bestPos = $pos;
                $noun = $label;
            }
        }

        $prefix = null;
        if (preg_match('/^([A-Za-z0-9\'’&.\- ]+)/u', $name, $lm)) {
            $lead = trim($lm[1]);
            if (preg_match('/^(.{2,40}?)\s+(?:perfume\s+)?(?:combo|collection|pack|set|bundle)(?![a-z])/i', $lead, $mm)) {
                $prefix = trim($mm[1], " \t-–—");
            } elseif (preg_match_all('/[A-Za-z][A-Za-z\']+/', $lead, $words) && !empty($words[0])) {
                $prefix = implode(' ', array_slice($words[0], 0, 2));
            }
        }
        if ($prefix !== null) {
            if ($pieces !== null) {
                $prefix = trim((string) preg_replace('/\b' . preg_quote((string) $pieces, '/') . '\s*(?:pcs?\.?|pis|pieces?)?\s*$/i', '', $prefix));
            }
            $prefix = $this->cleanCap($prefix);
            // Title-case plain lowercase words in English prefix (e.g. "world best" -> "World Best")
            $prefix = preg_replace_callback('/\b([a-z]{2,})\b/u', function ($m) {
                return in_array($m[1], ['of', 'for', 'and', 'in', 'the', 'to', 'by', 'with'], true) ? $m[1] : ucfirst($m[1]);
            }, $prefix);
            $prefix = trim((string) $prefix, " \t-–—");
            if (mb_strlen($prefix) < 2) {
                $prefix = null;
            }
        }

        $audience = null;
        if (preg_match('/(?<![a-z])(men\'?s?|male|gents?)(?![a-z])|ছেলে|পুরুষ/iu', $name)) {
            $audience = 'male';
        }
        if (preg_match('/(?<![a-z])(women\'?s?|female|ladies|lady)(?![a-z])|মেয়ে|নারী|মহিলা/iu', $name)) {
            $audience = 'female';
        }

        return compact('pieces', 'ml', 'noun', 'prefix', 'audience');
    }

    /**
     * Strip size tokens and any previously applied SEO suffix so re-running is always idempotent.
     */
    private function stripSeoSingleSuffix(string $rawName): string
    {
        $s = trim($rawName);
        $s = (string) preg_replace('/\s*[-–—]?\s*\b\d+\s*ml\b\s*$/iu', '', $s);
        $s = (string) preg_replace('/\b\d+\s*ml\b/iu', '', $s);
        // Strip repeated or single occurrences of "Inspired [Unisex] Perfume [for Men|Women]"
        do {
            $prev = $s;
            $s = trim((string) preg_replace('/\s*[-–—]?\s*\binspired(?:\s+unisex)?\s+perfume(?:\s+for\s+(?:men|women))?\s*$/iu', '', $s), " \t\n\r\0\x0B-–—");
        } while ($s !== $prev);

        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /**
     * @return array<int, array{name: string, qty: int, ml: ?string, notes: ?string, gender: ?string}>
     */
    private function comboItemsFor(Product $product, Collection $comboPerfumes, ?string $audience): array
    {
        $items = [];

        if ($product->comboItems->isNotEmpty()) {
            foreach ($product->comboItems as $child) {
                $qty = max(1, (int) ($child->pivot->quantity ?? 1));
                $baseName = trim((string) ($child->perfume_name ?: $this->stripSeoSingleSuffix((string) $child->name)));
                $items[] = [
                    'name' => trim($baseName),
                    'qty' => $qty,
                    'ml' => $child->ml_label ? strtolower($child->ml_label) : null,
                    'notes' => $child->scent_notes,
                    'gender' => $child->gender,
                ];
            }
            return $items;
        }

        $name = (string) $product->name;
        $detected = $this->filterMetadata->detectComboPerfumes('', $name, $comboPerfumes);
        $byName = [];
        foreach ($detected as $cp) {
            $byName[mb_strtolower(trim($cp->name))][] = $cp;
        }
        $picked = [];
        foreach ($byName as $group) {
            $preferred = collect($group)->first(function (ComboPerfume $c) use ($audience) {
                if ($audience === 'male') {
                    return in_array($c->gender, ['male', 'unisex'], true);
                }
                if ($audience === 'female') {
                    return $c->gender === 'female';
                }
                return true;
            }) ?? $group[0];
            $picked[] = $preferred;
        }
        usort($picked, fn ($a, $b) => (mb_stripos($name, $a->name) ?: 0) <=> (mb_stripos($name, $b->name) ?: 0));

        foreach ($picked as $cp) {
            $items[] = [
                'name' => trim($cp->name),
                'qty' => 1,
                'ml' => null,
                'notes' => $cp->notes,
                'gender' => $cp->gender,
            ];
        }

        return $items;
    }

    private function joinList(array $names, string $and): string
    {
        $names = array_values($names);
        if (count($names) <= 1) {
            return $names[0] ?? '';
        }
        $last = array_pop($names);
        return implode(', ', $names) . " {$and} " . $last;
    }

    /**
     * @return array{name: string, name_bn: ?string, description: string, description_bn: string, perfume_name: ?string}
     */
    public function comboContent(Product $product, ?Collection $comboPerfumes = null): array
    {
        $comboPerfumes ??= $this->comboPerfumes();
        $originalName = trim((string) $product->name);
        $facts = $this->parseComboFacts($originalName);

        $items = $this->comboItemsFor($product, $comboPerfumes, $facts['audience']);

        // Derive pieces / total ml / audience from linked items when available
        $pieces = $facts['pieces'];
        $bottleMl = $facts['ml'];
        $totalMl = null;
        if ($product->comboItems->isNotEmpty()) {
            $pieces = array_sum(array_column($items, 'qty'));
            $mlValues = [];
            foreach ($items as $it) {
                $mlValues[] = $it['ml'] ? ((int) preg_replace('/\D+/', '', $it['ml'])) * $it['qty'] : null;
            }
            if (!in_array(null, $mlValues, true) && !empty($mlValues)) {
                $totalMl = array_sum($mlValues);
            }
            $distinctMl = array_values(array_unique(array_filter(array_map(fn ($i) => $i['ml'] ? (int) preg_replace('/\D+/', '', $i['ml']) : null, $items))));
            $bottleMl = count($distinctMl) === 1 ? $distinctMl[0] : $bottleMl;
        }

        $audience = $facts['audience'];
        if ($audience === null && !empty($items)) {
            $genders = array_values(array_unique(array_filter(array_column($items, 'gender'))));
            $audience = count($genders) === 1 && $genders[0] !== 'unisex' ? $genders[0] : ($genders ? 'unisex' : null);
        }
        $audience ??= strtolower((string) $product->gender) ?: 'unisex';
        if (!in_array($audience, ['male', 'female', 'unisex'], true)) {
            $audience = 'unisex';
        }
        $g = $this->genderMeta($audience);

        $noun = $facts['noun'];
        $prefix = $facts['prefix'] ?: ($audience === 'unisex' ? 'Nawarika' : $g['en']);

        $names = array_values(array_unique(array_column($items, 'name')));
        $listEn = null;
        if (!empty($names) && count($names) <= 4) {
            $listEn = $this->joinList($names, '&');
        } elseif (count($names) > 4) {
            $listEn = count($names) . ' Single Perfumes';
        }

        $details = [];
        if ($pieces) {
            $details[] = "{$pieces} Pcs";
        }
        if ($bottleMl) {
            $details[] = "{$bottleMl}ml";
        }
        $detailsText = implode(' ', $details);

        if ($listEn) {
            $title = "{$prefix} Perfume {$noun} – {$listEn} Inspired" . ($detailsText !== '' ? " ({$detailsText})" : '');
        } elseif ($detailsText !== '') {
            $title = "{$prefix} Perfume {$noun} – {$detailsText} Inspired Set";
        } else {
            $title = "{$prefix} Perfume {$noun} – Long Lasting Inspired Set";
        }
        $title = trim(preg_replace('/\s+/', ' ', $title));
        if (mb_strlen($title) > 150) {
            $title = rtrim(mb_substr($title, 0, 147)) . '…';
        }

        // Bangla title: keep owner's own Bangla title when present
        $existingBn = trim((string) ($product->name_bn ?? ''));
        if ($existingBn !== '') {
            $titleBn = $existingBn;
        } elseif ($this->hasBangla($originalName)) {
            $titleBn = $originalName;
        } else {
            $nounBn = ['Combo' => 'কম্বো', 'Collection' => 'কালেকশন', 'Pack' => 'প্যাক', 'Set' => 'সেট', 'Bundle' => 'বান্ডেল'][$noun] ?? 'কম্বো';
            $listBn = null;
            if (!empty($names) && count($names) <= 4) {
                $listBn = $this->joinList(array_map(fn ($n) => $this->perfumeBn($n) ?? $n, $names), 'ও');
            }
            $detailsBn = [];
            if ($pieces) {
                $detailsBn[] = $this->bnDigits($pieces) . ' পিস';
            }
            if ($bottleMl) {
                $detailsBn[] = $this->bnDigits($bottleMl) . ' মি.লি.';
            }
            $tail = $listBn ? "{$listBn} ইন্সপায়ার্ড" : (empty($detailsBn) ? 'দীর্ঘস্থায়ী ইন্সপায়ার্ড সেট' : implode(' ', $detailsBn) . ' ইন্সপায়ার্ড সেট');
            $titleBn = "{$prefix} পারফিউম {$nounBn} – {$tail}";
            if ($listBn && !empty($detailsBn)) {
                $titleBn .= ' (' . implode(' ', $detailsBn) . ')';
            }
        }

        $description = $this->comboDescription($product, $items, $pieces, $bottleMl, $totalMl, $g, $titleBn);

        return [
            'name' => $title,
            'name_bn' => $titleBn,
            'description' => $description,
            'description_bn' => $description,
            'perfume_name' => null,
        ];
    }

    private function comboDescription(Product $product, array $items, ?int $pieces, ?int $bottleMl, ?int $totalMl, array $g, string $titleBn): string
    {
        $lines = [];
        $lines[] = "{$titleBn}\n";

        $countText = $pieces ? $this->bnDigits($pieces) . 'টি' : null;
        $mlText = $bottleMl ? $this->bnDigits($bottleMl) . ' মি.লি.' : null;
        $intro = 'Nawarika-র এই পারফিউম কম্বোতে';
        if ($countText) {
            $intro .= " {$countText}";
        }
        $intro .= ' ইন্সপায়ার্ড পারফিউম স্প্রে বোতল পাচ্ছেন';
        if ($mlText) {
            $intro .= " (বোতলের সাইজ: {$mlText})";
        }
        $intro .= " — {$g['bn']}। একসাথে কিনলে আলাদা আলাদা কেনার ঝামেলা থাকে না, আর উপহার দেওয়ার জন্যও দারুণ।";
        $lines[] = $intro;

        if (!empty($items)) {
            $lines[] = '';
            $lines[] = '🧴 কম্বোতে যা যা পাচ্ছেন:';
            foreach ($items as $it) {
                $bn = $this->perfumeBn($it['name']);
                $label = $bn ? "{$bn} ({$it['name']})" : $it['name'];
                $extra = [];
                if ($it['qty'] > 1) {
                    $extra[] = $this->bnDigits($it['qty']) . 'টি';
                }
                if (!empty($it['ml'])) {
                    $extra[] = $this->sizeLabelBn($it['ml']);
                }
                $noteBn = $this->notesBn($it['notes'], 4);
                $row = "• {$label}";
                if (!empty($extra)) {
                    $row .= ' — ' . implode(', ', $extra);
                }
                if (!empty($noteBn)) {
                    $row .= ' | ঘ্রাণ: ' . implode(', ', $noteBn);
                }
                $lines[] = $row;
            }
        } else {
            $lines[] = '';
            $lines[] = '🧴 কম্বোতে যা যা পাচ্ছেন:';
            $lines[] = '• ' . ($countText ? "{$countText} " : '') . 'ইন্সপায়ার্ড পারফিউম স্প্রে বোতল' . ($mlText ? " (প্রতিটি {$mlText})" : '');
            $lines[] = '• বিভিন্ন ঘ্রাণের সমন্বয়, যাতে একেক দিন একেক ঘ্রাণ ব্যবহার করতে পারেন';
        }

        if ($totalMl) {
            $lines[] = '';
            $lines[] = '📦 মোট পরিমাণ: ' . $this->bnDigits($totalMl) . ' মি.লি.';
        }

        if ($product->isOnSale()) {
            $lines[] = '';
            $lines[] = '🔥 বর্তমানে ছাড়ের বিশেষ অফার মূল্যে পাওয়া যাচ্ছে — অফার শেষ হওয়ার আগেই অর্ডার করুন।';
        }

        $lines[] = '';
        $lines[] = '✨ কেন কিনবেন:';
        $lines[] = '• দীর্ঘস্থায়ী ঘ্রাণ — বাংলাদেশের আবহাওয়ায় ব্যবহারের উপযোগী';
        $lines[] = '• ফাইন-মিস্ট স্প্রে বোতল — সহজে বহনযোগ্য';
        $lines[] = '• ডিজাইনার ব্র্যান্ডের দামের তুলনায় অনেক সাশ্রয়ী';
        $lines[] = '• নিজের জন্য, প্রিয়জনের জন্য বা উপহার হিসেবে উপযোগী';

        $lines[] = '';
        $lines[] = '💡 ব্যবহারবিধি:';
        $lines[] = '• কবজি, গলার দুই পাশ ও কানের পেছনে ১৫–২০ সেমি দূর থেকে স্প্রে করুন। স্প্রে করে ঘষবেন না।';

        $lines[] = '';
        $lines[] = '🚚 অর্ডার ও ডেলিভারি:';
        $lines[] = '• সারা বাংলাদেশে হোম ডেলিভারি — ক্যাশ অন ডেলিভারি সুবিধা আছে।';
        $lines[] = '• অর্ডারের পর কনফার্মেশনের জন্য আমাদের টিম ফোন করতে পারে — অনুগ্রহ করে ফোন রিসিভ করুন।';

        $lines[] = '';
        $lines[] = 'ℹ️ জেনে রাখুন: এগুলো Nawarika-র নিজস্ব ইন্সপায়ার্ড ফ্র্যাগ্রান্স; উল্লিখিত ব্র্যান্ডগুলোর অফিসিয়াল পণ্য নয়। ঘ্রাণ ত্বক ও শরীরের গঠনভেদে ভিন্নভাবে অনুভূত হতে পারে।';

        return implode("\n", $lines);
    }

    /* ------------------------------------------------------------------ */
    /* Bulk rewrite / backup / restore                                     */
    /* ------------------------------------------------------------------ */

    /** Keep the very first (original) copy only, so re-running never overwrites the real original. */
    private function backup(int $productId, array $original): void
    {
        if (!Schema::hasTable('product_seo_backups')) {
            return;
        }
        DB::table('product_seo_backups')->insertOrIgnore([
            'product_id' => $productId,
            'name' => $original['name'] ?? null,
            'name_bn' => $original['name_bn'] ?? null,
            'description' => $original['description'] ?? null,
            'description_bn' => $original['description_bn'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function apply(Product $product, array $content): bool
    {
        $data = [
            'name' => $content['name'],
            'name_bn' => $content['name_bn'] ?? $product->name_bn,
            'description' => $content['description'],
            'description_bn' => $content['description_bn'],
        ];
        if (!empty($content['perfume_name']) && Schema::hasColumn('products', 'perfume_name')) {
            $data['perfume_name'] = $content['perfume_name'];
        }

        $product->fill($data);
        if (!$product->isDirty()) {
            return false;
        }

        $this->backup($product->id, $product->getOriginal());
        $product->save();

        return true;
    }

    /**
     * @return array<int, array{id: int, type: string, old: string, new: string, changed: bool}>
     */
    public function rewriteAll(bool $dryRun = false, ?string $only = null): array
    {
        $rows = [];
        $comboPerfumes = $this->comboPerfumes();

        Product::with(['category', 'comboItems'])->orderBy('id')->chunkById(100, function ($products) use (&$rows, $dryRun, $only, $comboPerfumes) {
            foreach ($products as $product) {
                $content = $this->contentForProduct($product, $comboPerfumes);
                if ($content === null) {
                    $rows[] = ['id' => $product->id, 'type' => 'skipped', 'old' => $product->name, 'new' => $product->name, 'changed' => false];
                    continue;
                }
                if ($only && $content['type'] !== $only) {
                    continue;
                }

                $oldName = $product->name;
                $changed = false;
                if ($dryRun) {
                    $changed = $content['name'] !== $product->name
                        || $content['description'] !== (string) $product->description;
                } else {
                    $changed = $this->apply($product, $content);
                }

                $rows[] = [
                    'id' => $product->id,
                    'type' => $content['type'],
                    'old' => $oldName,
                    'new' => $content['name'],
                    'changed' => $changed,
                ];
            }
        });

        return $rows;
    }

    public function restoreAll(): int
    {
        if (!Schema::hasTable('product_seo_backups')) {
            return 0;
        }

        $restored = 0;
        foreach (DB::table('product_seo_backups')->orderBy('id')->get() as $backup) {
            $updated = Product::where('id', $backup->product_id)->update([
                'name' => $backup->name,
                'name_bn' => $backup->name_bn,
                'description' => $backup->description,
                'description_bn' => $backup->description_bn,
            ]);
            if ($updated) {
                $restored++;
            }
        }
        DB::table('product_seo_backups')->delete();

        return $restored;
    }
}
