<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class BottleMockupService
{
    /**
     * Detect the bounding box (in normalized percentages 0..100) of the black sticker area
     * on the lower body of a bottle image, avoiding dark caps near the top.
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    public function detectBlackStickerBox(string $absoluteImagePath): ?array
    {
        if (!extension_loaded('gd') || !file_exists($absoluteImagePath)) {
            return null;
        }

        $img = $this->loadGdImage($absoluteImagePath);
        if (!$img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 20 || $h < 20) {
            imagedestroy($img);
            return null;
        }

        // Scan lower body region (y from 38% to 94%) where bottle labels sit, skipping top caps
        $yStart = (int) floor($h * 0.38);
        $yEnd = (int) floor($h * 0.94);
        $stepX = max(1, (int) floor($w / 400));
        $stepY = max(1, (int) floor($h / 500));

        $darkThreshold = 68;
        $rowSegments = [];

        for ($y = $yStart; $y <= $yEnd; $y += $stepY) {
            $leftX = null;
            $rightX = null;
            $darkPixels = 0;

            for ($x = 0; $x < $w; $x += $stepX) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $alpha = ($rgb >> 24) & 0x7F;

                if ($alpha < 100 && $r <= $darkThreshold && $g <= $darkThreshold && $b <= $darkThreshold) {
                    if ($leftX === null) {
                        $leftX = $x;
                    }
                    $rightX = $x;
                    $darkPixels++;
                }
            }

            if ($leftX !== null && $rightX !== null) {
                $span = $rightX - $leftX;
                $spanSamples = max(1, (int) ceil($span / $stepX));
                $density = $darkPixels / $spanSamples;

                // Require a horizontal span of at least 16% of image width and at least 35% dark coverage
                // (allows demo bottles that already have white text printed inside the black label)
                if ($span >= ($w * 0.16) && $density >= 0.35) {
                    $rowSegments[$y] = [$leftX, $rightX];
                }
            }
        }

        imagedestroy($img);

        if (empty($rowSegments)) {
            return null;
        }

        // Group contiguous y rows (allowing small vertical gaps where white text lines span wide)
        $bands = [];
        $currentBand = null;
        $maxGap = max(8, (int) floor($h * 0.035));

        foreach ($rowSegments as $y => [$lx, $rx]) {
            if ($currentBand === null) {
                $currentBand = [
                    'y1' => $y,
                    'y2' => $y,
                    'x1s' => [$lx],
                    'x2s' => [$rx],
                ];
            } else {
                $prevCenter = (end($currentBand['x1s']) + end($currentBand['x2s'])) / 2;
                $currCenter = ($lx + $rx) / 2;
                $prevWidth = end($currentBand['x2s']) - end($currentBand['x1s']);
                $currWidth = $rx - $lx;

                $sameColumn = abs($currCenter - $prevCenter) <= ($w * 0.12)
                    && abs($currWidth - $prevWidth) <= ($w * 0.18);

                if (($y - $currentBand['y2']) <= $maxGap && $sameColumn) {
                    $currentBand['y2'] = $y;
                    $currentBand['x1s'][] = $lx;
                    $currentBand['x2s'][] = $rx;
                } else {
                    $bands[] = $currentBand;
                    $currentBand = [
                        'y1' => $y,
                        'y2' => $y,
                        'x1s' => [$lx],
                        'x2s' => [$rx],
                    ];
                }
            }
        }
        if ($currentBand !== null) {
            $bands[] = $currentBand;
        }

        // Pick the tallest/largest valid label band
        $bestBand = null;
        $bestScore = 0;

        foreach ($bands as $band) {
            $bandH = $band['y2'] - $band['y1'];
            if ($bandH < ($h * 0.10)) {
                continue;
            }
            sort($band['x1s']);
            sort($band['x2s']);
            $x1 = $band['x1s'][(int) floor(count($band['x1s']) * 0.1)];
            $x2 = $band['x2s'][(int) floor(count($band['x2s']) * 0.9)];
            $bandW = $x2 - $x1;
            $areaScore = $bandW * $bandH;
            if ($areaScore > $bestScore) {
                $bestScore = $areaScore;
                $bestBand = [
                    'x1' => $x1,
                    'y1' => $band['y1'],
                    'x2' => $x2,
                    'y2' => $band['y2'],
                    'w' => $bandW,
                    'h' => $bandH,
                ];
            }
        }

        if (!$bestBand) {
            return null;
        }

        $finalX = max(0, $bestBand['x1']);
        $finalY = max(0, $bestBand['y1']);
        $finalW = max(10, $bestBand['w']);
        $finalH = max(10, $bestBand['h']);

        return [
            'x' => round(($finalX / $w) * 100, 2),
            'y' => round(($finalY / $h) * 100, 2),
            'w' => round(($finalW / $w) * 100, 2),
            'h' => round(($finalH / $h) * 100, 2),
        ];
    }

    /**
     * Composite a sticker image onto the base bottle's label rectangle and store on public disk.
     *
     * @param  array{x?: float|int, y?: float|int, w?: float|int, h?: float|int}|null  $boxPercent
     */
    public function compositeAndStore(
        string $baseBottlePublicPath,
        string $stickerPublicPath,
        string $outputDirectory = 'combos/generated',
        ?array $boxPercent = null,
        string $fitMode = 'cover'
    ): ?string {
        if (!extension_loaded('gd')) {
            return null;
        }

        $disk = Storage::disk('public');
        $baseAbs = $disk->path($baseBottlePublicPath);
        $stickerAbs = $disk->path($stickerPublicPath);

        if (!file_exists($baseAbs) || !file_exists($stickerAbs)) {
            return null;
        }

        if (
            !$boxPercent ||
            !isset($boxPercent['x'], $boxPercent['y'], $boxPercent['w'], $boxPercent['h']) ||
            (float) $boxPercent['w'] <= 0 ||
            (float) $boxPercent['h'] <= 0
        ) {
            $boxPercent = $this->detectBlackStickerBox($baseAbs) ?? [
                'x' => 33.0,
                'y' => 46.0,
                'w' => 34.0,
                'h' => 38.0,
            ];
        }

        $baseImg = $this->loadGdImage($baseAbs);
        $stickerImg = $this->loadGdImage($stickerAbs);
        if (!$baseImg || !$stickerImg) {
            if ($baseImg) imagedestroy($baseImg);
            if ($stickerImg) imagedestroy($stickerImg);
            return null;
        }

        $baseW = imagesx($baseImg);
        $baseH = imagesy($baseImg);

        // Create truecolor output canvas preserving alpha
        $canvas = imagecreatetruecolor($baseW, $baseH);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);
        imagecopy($canvas, $baseImg, 0, 0, 0, 0, $baseW, $baseH);

        $dstX = (int) round(((float) $boxPercent['x'] / 100) * $baseW);
        $dstY = (int) round(((float) $boxPercent['y'] / 100) * $baseH);
        $dstW = max(1, (int) round(((float) $boxPercent['w'] / 100) * $baseW));
        $dstH = max(1, (int) round(((float) $boxPercent['h'] / 100) * $baseH));

        $srcW = imagesx($stickerImg);
        $srcH = imagesy($stickerImg);

        // If sticker is a wide wrap-around label (landscape) placed on a portrait front box,
        // automatically center-crop the front face to match the label box aspect ratio.
        $srcX = 0;
        $srcY = 0;
        $cropW = $srcW;
        $cropH = $srcH;

        $dstRatio = $dstW / $dstH;
        $srcRatio = $srcW / $srcH;

        if ($fitMode === 'cover') {
            if ($srcRatio > $dstRatio) {
                $cropW = max(1, (int) round($srcH * $dstRatio));
                $srcX = (int) floor(($srcW - $cropW) / 2);
            } else {
                $cropH = max(1, (int) round($srcW / $dstRatio));
                $srcY = (int) floor(($srcH - $cropH) / 2);
            }
        }

        imagecopyresampled(
            $canvas,
            $stickerImg,
            $dstX,
            $dstY,
            $srcX,
            $srcY,
            $dstW,
            $dstH,
            $cropW,
            $cropH
        );

        // Subtle cylindrical edge shading (left/right glass reflection) for realistic bottle look
        $edgeWidth = max(2, (int) round($dstW * 0.05));
        for ($i = 0; $i < $edgeWidth; $i++) {
            $alphaVal = (int) round(105 + (($i / $edgeWidth) * 22)); // 105 (subtle dark) -> 127 (transparent)
            $shade = imagecolorallocatealpha($canvas, 0, 0, 0, min(127, $alphaVal));
            imageline($canvas, $dstX + $i, $dstY, $dstX + $i, $dstY + $dstH - 1, $shade);
            imageline($canvas, $dstX + $dstW - 1 - $i, $dstY, $dstX + $dstW - 1 - $i, $dstY + $dstH - 1, $shade);
        }

        $targetDir = $disk->path($outputDirectory);
        if (!File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $ext = strtolower(pathinfo($baseBottlePublicPath, PATHINFO_EXTENSION)) === 'png' ? 'png' : 'jpg';
        $filename = trim($outputDirectory, '/') . '/' . uniqid('bottle_', true) . '.' . $ext;
        $outputAbs = $disk->path($filename);

        $saved = $ext === 'png'
            ? imagepng($canvas, $outputAbs, 6)
            : imagejpeg($canvas, $outputAbs, 90);

        imagedestroy($baseImg);
        imagedestroy($stickerImg);
        imagedestroy($canvas);

        return $saved ? $filename : null;
    }

    private function loadGdImage(string $path)
    {
        $info = @getimagesize($path);
        if (!$info || empty($info['mime'])) {
            return @imagecreatefromstring((string) @file_get_contents($path));
        }

        return match ($info['mime']) {
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
            'image/gif' => @imagecreatefromgif($path),
            default => @imagecreatefromstring((string) @file_get_contents($path)),
        };
    }
}
