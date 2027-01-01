<?php

namespace App\Support;

class SocialHelper
{
    /**
     * Supported social media platforms (key => metadata).
     *
     * @return array<string, array<string, string>>
     */
    public static function platforms(): array
    {
        return [
            'social_facebook' => [
                'id' => 'facebook',
                'label' => 'Facebook',
                'placeholder' => 'https://www.facebook.com/yourpage',
                'color' => '#1877F2',
                'hover_bg' => 'linear-gradient(135deg, #1877F2, #0c5dc7)',
            ],
            'social_instagram' => [
                'id' => 'instagram',
                'label' => 'Instagram',
                'placeholder' => 'https://www.instagram.com/yourhandle',
                'color' => '#E1306C',
                'hover_bg' => 'linear-gradient(135deg, #f58529, #dd2a7b, #8134af)',
            ],
            'social_tiktok' => [
                'id' => 'tiktok',
                'label' => 'TikTok',
                'placeholder' => 'https://www.tiktok.com/@yourhandle',
                'color' => '#fe2c55',
                'hover_bg' => 'linear-gradient(135deg, #111827, #fe2c55)',
            ],
            'social_youtube' => [
                'id' => 'youtube',
                'label' => 'YouTube',
                'placeholder' => 'https://www.youtube.com/@yourchannel',
                'color' => '#FF0000',
                'hover_bg' => 'linear-gradient(135deg, #FF0000, #cc0000)',
            ],
            'social_whatsapp_channel' => [
                'id' => 'whatsapp',
                'label' => 'WhatsApp',
                'placeholder' => 'https://whatsapp.com/channel/... or https://wa.me/8801XXXXXXXXX',
                'color' => '#25D366',
                'hover_bg' => 'linear-gradient(135deg, #25D366, #128C7E)',
            ],
            'social_threads' => [
                'id' => 'threads',
                'label' => 'Threads',
                'placeholder' => 'https://www.threads.net/@yourhandle',
                'color' => '#111827',
                'hover_bg' => 'linear-gradient(135deg, #111827, #374151)',
            ],
            'social_x' => [
                'id' => 'x',
                'label' => 'X (Twitter)',
                'placeholder' => 'https://x.com/yourhandle',
                'color' => '#0f172a',
                'hover_bg' => 'linear-gradient(135deg, #0f172a, #334155)',
            ],
            'social_pinterest' => [
                'id' => 'pinterest',
                'label' => 'Pinterest',
                'placeholder' => 'https://www.pinterest.com/yourhandle',
                'color' => '#E60023',
                'hover_bg' => 'linear-gradient(135deg, #E60023, #bd081c)',
            ],
            'social_linkedin' => [
                'id' => 'linkedin',
                'label' => 'LinkedIn',
                'placeholder' => 'https://www.linkedin.com/company/yourcompany',
                'color' => '#0A66C2',
                'hover_bg' => 'linear-gradient(135deg, #0A66C2, #004182)',
            ],
            'social_telegram' => [
                'id' => 'telegram',
                'label' => 'Telegram',
                'placeholder' => 'https://t.me/yourchannel',
                'color' => '#229ED9',
                'hover_bg' => 'linear-gradient(135deg, #229ED9, #0088cc)',
            ],
        ];
    }

    /**
     * Normalize and sanitize a social profile URL. Returns empty string for invalid/unsafe values.
     */
    public static function sanitizeUrl(?string $raw): string
    {
        $url = trim((string) $raw);
        if ($url === '') {
            return '';
        }

        // Reject unsafe schemes (javascript:, data:, vbscript:, etc.)
        if (preg_match('/^[a-z][a-z0-9+\-.]*:/i', $url) && !preg_match('#^https?://#i', $url)) {
            return '';
        }

        // Auto-prepend https:// when admin enters bare domain like facebook.com/nawarika
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }

        return $url;
    }

    /**
     * Return active configured social links ready for rendering.
     *
     * @param  array<string, mixed>  $settings
     * @return array<int, array<string, string>>
     */
    public static function activeLinks(array $settings): array
    {
        $links = [];
        foreach (self::platforms() as $key => $meta) {
            $url = self::sanitizeUrl(isset($settings[$key]) ? (string) $settings[$key] : null);
            if ($url === '') {
                continue;
            }
            $links[] = array_merge($meta, [
                'key' => $key,
                'url' => $url,
            ]);
        }

        return $links;
    }

    /**
     * Flat list of verified URLs for Organization JSON-LD `sameAs`.
     *
     * @param  array<string, mixed>  $settings
     * @return array<int, string>
     */
    public static function sameAsUrls(array $settings): array
    {
        return array_values(array_map(
            static fn (array $item) => $item['url'],
            self::activeLinks($settings)
        ));
    }
}
