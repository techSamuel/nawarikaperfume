<?php

namespace App\Support;

class FontHelper
{
    public const DEFAULT_ENGLISH = 'Outfit';
    public const DEFAULT_BANGLA = 'Hind Siliguri';
    public const DEFAULT_HEADING = 'same';

    /**
     * Curated best English Google Fonts for luxury e-commerce.
     *
     * @return array<string, array{label: string, tag: string, category: string, weights: string}>
     */
    public static function englishFonts(): array
    {
        return [
            'Outfit' => [
                'label' => 'Outfit',
                'tag' => 'Modern Luxury Geometric (Default)',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Plus Jakarta Sans' => [
                'label' => 'Plus Jakarta Sans',
                'tag' => 'Ultra-Modern E-Commerce UI',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Poppins' => [
                'label' => 'Poppins',
                'tag' => 'Clean Geometric & Friendly',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Inter' => [
                'label' => 'Inter',
                'tag' => 'Crisp Minimal Precision',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'DM Sans' => [
                'label' => 'DM Sans',
                'tag' => 'Sleek Boutique Sans',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700',
            ],
            'Montserrat' => [
                'label' => 'Montserrat',
                'tag' => 'Bold Luxury Brand',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Manrope' => [
                'label' => 'Manrope',
                'tag' => 'Sharp Contemporary Sans',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Jost' => [
                'label' => 'Jost',
                'tag' => 'Perfume House Futura Style',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Playfair Display' => [
                'label' => 'Playfair Display',
                'tag' => 'Classic Parisian Luxury Serif',
                'category' => 'serif',
                'weights' => '400;500;600;700;800',
            ],
            'Cormorant Garamond' => [
                'label' => 'Cormorant Garamond',
                'tag' => 'Haute Couture Editorial Serif',
                'category' => 'serif',
                'weights' => '500;600;700',
            ],
        ];
    }

    /**
     * Curated best Bangla Google Fonts for high readability and modern aesthetics.
     *
     * @return array<string, array{label: string, native: string, tag: string, category: string, weights: string}>
     */
    public static function banglaFonts(): array
    {
        return [
            'Hind Siliguri' => [
                'label' => 'Hind Siliguri',
                'native' => 'হিন্দ শিলিগুড়ি',
                'tag' => 'Modern Clean E-Commerce (Default)',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700',
            ],
            'Anek Bangla' => [
                'label' => 'Anek Bangla',
                'native' => 'অনেক বাংলা',
                'tag' => 'Contemporary Stylish Geometric',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Noto Sans Bengali' => [
                'label' => 'Noto Sans Bengali',
                'native' => 'নোটো স্যান্স বাংলা',
                'tag' => 'Crystal-Clear Universal Sans',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Baloo Da 2' => [
                'label' => 'Baloo Da 2',
                'native' => 'বালু দা ২',
                'tag' => 'Soft Rounded & Bold Modern',
                'category' => 'sans-serif',
                'weights' => '400;500;600;700;800',
            ],
            'Tiro Bangla' => [
                'label' => 'Tiro Bangla',
                'native' => 'তিরো বাংলা',
                'tag' => 'Luxury Editorial Serif',
                'category' => 'serif',
                'weights' => '400',
            ],
            'Noto Serif Bengali' => [
                'label' => 'Noto Serif Bengali',
                'native' => 'নোটো সেরিফ বাংলা',
                'tag' => 'Classic Refined Perfume Serif',
                'category' => 'serif',
                'weights' => '400;500;600;700',
            ],
            'Mina' => [
                'label' => 'Mina',
                'native' => 'মিনা',
                'tag' => 'Minimalist Geometric Sans',
                'category' => 'sans-serif',
                'weights' => '400;700',
            ],
            'Galada' => [
                'label' => 'Galada',
                'native' => 'গলদা',
                'tag' => 'Artistic Expressive Script',
                'category' => 'cursive',
                'weights' => '400',
            ],
        ];
    }

    /**
     * Optional dedicated English Heading/Display font choices.
     *
     * @return array<string, array{label: string, tag: string, category: string, weights: string}>
     */
    public static function headingFonts(): array
    {
        return array_merge([
            'same' => [
                'label' => 'Same as English Body Font',
                'tag' => 'Unified clean typography',
                'category' => 'sans-serif',
                'weights' => '',
            ],
            'Cinzel' => [
                'label' => 'Cinzel',
                'tag' => 'Royal Luxury Engraved Display',
                'category' => 'serif',
                'weights' => '500;600;700;800',
            ],
        ], self::englishFonts());
    }

    /**
     * One-click curated font pairings for Admin Panel.
     *
     * @return array<int, array{id: string, name: string, desc: string, english: string, bangla: string, heading: string}>
     */
    public static function presets(): array
    {
        return [
            [
                'id' => 'nawarika_luxury',
                'name' => '✨ Nawarika Luxury',
                'desc' => 'Outfit + Playfair headings + Hind Siliguri',
                'english' => 'Outfit',
                'bangla' => 'Hind Siliguri',
                'heading' => 'Playfair Display',
            ],
            [
                'id' => 'modern_ecommerce',
                'name' => '⚡ Modern E-Commerce',
                'desc' => 'Plus Jakarta Sans + Anek Bangla',
                'english' => 'Plus Jakarta Sans',
                'bangla' => 'Anek Bangla',
                'heading' => 'same',
            ],
            [
                'id' => 'parisian_boutique',
                'name' => '🌸 Parisian Boutique',
                'desc' => 'DM Sans + Cormorant Garamond + Noto Serif Bengali',
                'english' => 'DM Sans',
                'bangla' => 'Noto Serif Bengali',
                'heading' => 'Cormorant Garamond',
            ],
            [
                'id' => 'bold_pop',
                'name' => '🔥 Bold & Friendly',
                'desc' => 'Poppins + Baloo Da 2',
                'english' => 'Poppins',
                'bangla' => 'Baloo Da 2',
                'heading' => 'same',
            ],
            [
                'id' => 'clean_minimal',
                'name' => '💎 Ultra Clean',
                'desc' => 'Inter + Noto Sans Bengali',
                'english' => 'Inter',
                'bangla' => 'Noto Sans Bengali',
                'heading' => 'same',
            ],
        ];
    }

    /**
     * Build a Google Fonts CSS2 URL for a single font family (used for Admin live preview or bundle building).
     */
    public static function googleFamilyParam(string $family, string $weights): string
    {
        $encoded = str_replace(' ', '+', trim($family));
        $weights = trim($weights);

        if ($weights === '' || $weights === '400') {
            return 'family=' . $encoded;
        }

        return 'family=' . $encoded . ':wght@' . $weights;
    }

    /**
     * Resolve normalized font config, CSS stacks, and trimmed Google Fonts stylesheet URL from site settings.
     *
     * @param array<string, mixed> $settings
     * @return array{
     *   english: string,
     *   bangla: string,
     *   heading: string,
     *   resolved_heading: string,
     *   google_url: string,
     *   sans_en: string,
     *   sans_bn: string,
     *   heading_en: string,
     *   heading_bn: string
     * }
     */
    public static function fromSettings(array $settings): array
    {
        $enMap = self::englishFonts();
        $bnMap = self::banglaFonts();
        $hdMap = self::headingFonts();

        $english = trim((string) ($settings['font_english'] ?? self::DEFAULT_ENGLISH));
        if (!array_key_exists($english, $enMap)) {
            $english = self::DEFAULT_ENGLISH;
        }

        $bangla = trim((string) ($settings['font_bangla'] ?? self::DEFAULT_BANGLA));
        if (!array_key_exists($bangla, $bnMap)) {
            $bangla = self::DEFAULT_BANGLA;
        }

        $heading = trim((string) ($settings['font_heading'] ?? self::DEFAULT_HEADING));
        if (!array_key_exists($heading, $hdMap)) {
            $heading = self::DEFAULT_HEADING;
        }

        $resolvedHeading = $heading === 'same' ? $english : $heading;

        $families = [];
        $families[$english] = $enMap[$english]['weights'];
        $families[$bangla] = $bnMap[$bangla]['weights'];
        if ($resolvedHeading !== $english && isset($hdMap[$resolvedHeading])) {
            $families[$resolvedHeading] = $hdMap[$resolvedHeading]['weights'];
        }

        $params = [];
        foreach ($families as $fam => $weights) {
            $params[] = self::googleFamilyParam($fam, $weights);
        }
        $googleUrl = 'https://fonts.googleapis.com/css2?' . implode('&', $params) . '&display=swap';

        $enCat = $enMap[$english]['category'] ?? 'sans-serif';
        $bnCat = $bnMap[$bangla]['category'] ?? 'sans-serif';
        $hdCat = $hdMap[$resolvedHeading]['category'] ?? $enCat;

        $q = static fn (string $name): string => "'" . str_replace("'", '', $name) . "'";

        return [
            'english' => $english,
            'bangla' => $bangla,
            'heading' => $heading,
            'resolved_heading' => $resolvedHeading,
            'google_url' => $googleUrl,
            'sans_en' => $q($english) . ', ' . $q($bangla) . ', -apple-system, BlinkMacSystemFont, ' . $enCat,
            'sans_bn' => $q($bangla) . ', ' . $q($english) . ', -apple-system, BlinkMacSystemFont, ' . $bnCat,
            'heading_en' => $q($resolvedHeading) . ', ' . $q($bangla) . ', ' . $hdCat,
            'heading_bn' => $q($bangla) . ', ' . $q($resolvedHeading) . ', ' . $bnCat,
        ];
    }
}
