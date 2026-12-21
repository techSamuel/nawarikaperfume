<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ThemeHelper
{
    public const BD_TIMEZONE = 'Asia/Dhaka';
    public const DEFAULT_LIGHT_START_HOUR = 6;  // 6:00 AM BD Time
    public const DEFAULT_DARK_START_HOUR = 18;  // 6:00 PM BD Time

    /**
     * Resolve effective theme ('light' or 'dark') from a mode ('auto'|'light'|'dark')
     * using Bangladesh Standard Time (Asia/Dhaka, GMT+6).
     */
    public static function resolve(
        ?string $mode = 'dark',
        int $lightStartHour = self::DEFAULT_LIGHT_START_HOUR,
        int $darkStartHour = self::DEFAULT_DARK_START_HOUR,
        ?CarbonInterface $at = null
    ): string {
        $normalized = strtolower(trim((string) $mode));

        if ($normalized === 'light' || $normalized === 'dark') {
            return $normalized;
        }

        // 'auto' (or unknown fallback): resolve strictly by Bangladesh time (GMT+6)
        $lightStart = max(0, min(23, $lightStartHour));
        $darkStart = max(0, min(23, $darkStartHour));

        $bdNow = $at
            ? Carbon::instance($at)->copy()->setTimezone(self::BD_TIMEZONE)
            : Carbon::now(self::BD_TIMEZONE);
        $hour = (int) $bdNow->format('G');

        if ($lightStart === $darkStart) {
            return 'light';
        }

        if ($lightStart < $darkStart) {
            return ($hour >= $lightStart && $hour < $darkStart) ? 'light' : 'dark';
        }

        // Wraparound schedule (e.g. light 20:00 -> 04:00)
        return ($hour >= $lightStart || $hour < $darkStart) ? 'light' : 'dark';
    }

    /**
     * Extract normalized theme config array from site settings.
     *
     * @param array<string, mixed> $settings
     * @return array{mode: string, admin_mode: string, light_start: int, dark_start: int, resolved_site: string, resolved_admin: string}
     */
    public static function fromSettings(array $settings, ?CarbonInterface $at = null): array
    {
        $siteMode = strtolower(trim((string) ($settings['theme_mode'] ?? 'dark')));
        if (!in_array($siteMode, ['dark', 'light', 'auto'], true)) {
            $siteMode = 'dark';
        }

        $adminMode = strtolower(trim((string) ($settings['admin_theme_mode'] ?? $siteMode)));
        if (!in_array($adminMode, ['dark', 'light', 'auto'], true)) {
            $adminMode = $siteMode;
        }

        $lightStart = isset($settings['theme_light_start_hour']) && is_numeric($settings['theme_light_start_hour'])
            ? max(0, min(23, (int) $settings['theme_light_start_hour']))
            : self::DEFAULT_LIGHT_START_HOUR;

        $darkStart = isset($settings['theme_dark_start_hour']) && is_numeric($settings['theme_dark_start_hour'])
            ? max(0, min(23, (int) $settings['theme_dark_start_hour']))
            : self::DEFAULT_DARK_START_HOUR;

        return [
            'mode' => $siteMode,
            'admin_mode' => $adminMode,
            'light_start' => $lightStart,
            'dark_start' => $darkStart,
            'resolved_site' => self::resolve($siteMode, $lightStart, $darkStart, $at),
            'resolved_admin' => self::resolve($adminMode, $lightStart, $darkStart, $at),
        ];
    }
}
