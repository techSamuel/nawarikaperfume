<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\ComboPerfumeSticker;
use App\Models\Product;
use App\Models\ReviewScreenshot;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageOptimizationService
{
    /**
     * Store an uploaded image onto the `public` disk (public/uploads), converting PNG/JPG to
     * resized WebP whenever PHP GD supports imagewebp(). Falls back cleanly to standard store().
     */
    public function storeOptimized(UploadedFile $file, string $directory, int $maxWidth = 1200, int $quality = 82): string
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !function_exists('imagewebp')) {
            return $file->store($directory, 'public');
        }

        $tmpPath = $file->getRealPath();
        if (!$tmpPath || !is_file($tmpPath)) {
            return $file->store($directory, 'public');
        }

        try {
            $img = $this->loadGdImage($tmpPath);
            if (!$img) {
                return $file->store($directory, 'public');
            }

            $resized = $this->resizeToMaxWidth($img, $maxWidth);
            $relativeDir = trim($directory, '/');
            $filename = Str::random(40) . '.webp';
            $relativePath = ($relativeDir !== '' ? $relativeDir . '/' : '') . $filename;

            $disk = Storage::disk('public');
            $fullPath = $disk->path($relativePath);
            File::ensureDirectoryExists(dirname($fullPath));

            $saved = @imagewebp($resized, $fullPath, max(60, min(95, $quality)));
            if ($resized !== $img) {
                imagedestroy($resized);
            }
            imagedestroy($img);

            if ($saved && is_file($fullPath) && filesize($fullPath) > 0) {
                return $relativePath;
            }
        } catch (\Throwable $e) {
            Log::debug('ImageOptimizationService fallback to raw store: ' . $e->getMessage());
        }

        return $file->store($directory, 'public');
    }

    /**
     * Store an uploaded image center-cropped to an exact 1:1 square WebP (for Shop cards,
     * Facebook Catalog XML, and Google Merchant Center XML). Never upscales small images.
     */
    public function storeSquareOptimized(UploadedFile $file, string $directory, int $maxSize = 1080, int $quality = 86): string
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !function_exists('imagewebp')) {
            return $file->store($directory, 'public');
        }

        $tmpPath = $file->getRealPath();
        if (!$tmpPath || !is_file($tmpPath)) {
            return $file->store($directory, 'public');
        }

        try {
            $img = $this->loadGdImage($tmpPath);
            if (!$img) {
                return $file->store($directory, 'public');
            }

            $srcW = imagesx($img);
            $srcH = imagesy($img);
            if ($srcW <= 0 || $srcH <= 0) {
                imagedestroy($img);
                return $file->store($directory, 'public');
            }

            $side = min($srcW, $srcH);
            $srcX = (int) floor(($srcW - $side) / 2);
            $srcY = (int) floor(($srcH - $side) / 2);
            $targetSize = min($side, max(100, $maxSize));

            $canvas = imagecreatetruecolor($targetSize, $targetSize);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetSize, $targetSize, $transparent);
            imagecopyresampled($canvas, $img, 0, 0, $srcX, $srcY, $targetSize, $targetSize, $side, $side);

            $relativeDir = trim($directory, '/');
            $filename = Str::random(40) . '.webp';
            $relativePath = ($relativeDir !== '' ? $relativeDir . '/' : '') . $filename;

            $disk = Storage::disk('public');
            $fullPath = $disk->path($relativePath);
            File::ensureDirectoryExists(dirname($fullPath));

            $saved = @imagewebp($canvas, $fullPath, max(60, min(95, $quality)));
            imagedestroy($canvas);
            imagedestroy($img);

            if ($saved && is_file($fullPath) && filesize($fullPath) > 0) {
                return $relativePath;
            }
        } catch (\Throwable $e) {
            Log::debug('ImageOptimizationService square fallback to raw store: ' . $e->getMessage());
        }

        return $file->store($directory, 'public');
    }

    /**
     * Optimize existing large PNG/JPG files in settings, categories, and products to WebP
     * and update their DB references. Optionally prunes orphaned files in uploads/products.
     *
     * @return array{converted: int, saved_kb: float, pruned_orphans: int, errors: int}
     */
    public function optimizeExistingUploads(bool $pruneOrphans = false, int $minBytes = 120000): array
    {
        $converted = 0;
        $savedBytes = 0;
        $errors = 0;
        $disk = Storage::disk('public');

        if (function_exists('imagewebp')) {
            // 1. Settings banners & logos (highest LCP win!)
            $settingImageKeys = [
                'slider_1_image', 'slider_2_image', 'slider_3_image',
                'social_preview_image', 'custom_combo_default_perfume_image',
            ];
            foreach ($settingImageKeys as $key) {
                $val = Setting::where('key', $key)->value('value');
                if (!$val || !is_string($val)) {
                    continue;
                }
                $res = $this->convertExistingDiskFile($val, 1600, 82, $minBytes);
                if ($res['new_path']) {
                    Setting::where('key', $key)->update(['value' => $res['new_path']]);
                    $converted++;
                    $savedBytes += $res['saved_bytes'];
                } elseif ($res['error']) {
                    $errors++;
                }
            }

            // 2. Category images
            foreach (Category::whereNotNull('image')->get() as $cat) {
                $res = $this->convertExistingDiskFile($cat->image, 900, 82, $minBytes);
                if ($res['new_path']) {
                    $cat->update(['image' => $res['new_path']]);
                    $converted++;
                    $savedBytes += $res['saved_bytes'];
                } elseif ($res['error']) {
                    $errors++;
                }
            }

            // 3. Product main images & galleries
            foreach (Product::whereNotNull('image')->get() as $product) {
                $res = $this->convertExistingDiskFile($product->image, 1000, 82, $minBytes);
                if ($res['new_path']) {
                    $product->image = $res['new_path'];
                    $product->saveQuietly();
                    $converted++;
                    $savedBytes += $res['saved_bytes'];
                } elseif ($res['error']) {
                    $errors++;
                }
            }

            Cache::forget('site_settings');
            Cache::forget('home_page_data_v1');
            Cache::forget('sitemap_xml_v1');
        }

        $prunedOrphans = 0;
        if ($pruneOrphans) {
            $prunedOrphans = $this->pruneOrphanProductImages();
        }

        return [
            'converted' => $converted,
            'saved_kb' => round($savedBytes / 1024, 1),
            'pruned_orphans' => $prunedOrphans,
            'errors' => $errors,
        ];
    }

    /**
     * Remove unreferenced generated product images in public/uploads/products.
     */
    public function pruneOrphanProductImages(): int
    {
        $disk = Storage::disk('public');
        $productsDir = $disk->path('products');
        if (!is_dir($productsDir)) {
            return 0;
        }

        $referenced = [];
        foreach (Product::all(['image', 'gallery']) as $p) {
            if (!empty($p->image)) {
                $referenced[ltrim(str_replace('\\', '/', $p->image), '/')] = true;
            }
            if (is_array($p->gallery)) {
                foreach ($p->gallery as $g) {
                    if (!empty($g)) {
                        $referenced[ltrim(str_replace('\\', '/', $g), '/')] = true;
                    }
                }
            }
        }
        if (Schema::hasTable('combo_packs')) {
            foreach (ComboPack::whereNotNull('image')->pluck('image') as $img) {
                $referenced[ltrim(str_replace('\\', '/', $img), '/')] = true;
            }
        }
        if (Schema::hasTable('combo_perfumes')) {
            foreach (ComboPerfume::whereNotNull('image')->pluck('image') as $img) {
                $referenced[ltrim(str_replace('\\', '/', $img), '/')] = true;
            }
        }
        if (Schema::hasTable('combo_bottle_variations')) {
            foreach (ComboBottleVariation::whereNotNull('image')->pluck('image') as $img) {
                $referenced[ltrim(str_replace('\\', '/', $img), '/')] = true;
            }
        }
        if (Schema::hasTable('combo_perfume_stickers')) {
            foreach (ComboPerfumeSticker::all(['sticker_image', 'generated_image']) as $st) {
                if (!empty($st->sticker_image)) {
                    $referenced[ltrim(str_replace('\\', '/', $st->sticker_image), '/')] = true;
                }
                if (!empty($st->generated_image)) {
                    $referenced[ltrim(str_replace('\\', '/', $st->generated_image), '/')] = true;
                }
            }
        }
        if (Schema::hasTable('review_screenshots')) {
            foreach (ReviewScreenshot::whereNotNull('image')->pluck('image') as $img) {
                $referenced[ltrim(str_replace('\\', '/', $img), '/')] = true;
            }
        }

        $pruned = 0;
        foreach (File::files($productsDir) as $file) {
            $rel = 'products/' . $file->getFilename();
            // Only prune auto-generated single-* orphans safely so manually staged assets are never touched accidentally
            if (!isset($referenced[$rel]) && str_starts_with($file->getFilename(), 'single-')) {
                if (@unlink($file->getPathname())) {
                    $pruned++;
                }
            }
        }

        return $pruned;
    }

    /**
     * @return array{new_path: ?string, saved_bytes: int, error: bool}
     */
    private function convertExistingDiskFile(string $relativePath, int $maxWidth, int $quality, int $minBytes): array
    {
        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
            return ['new_path' => null, 'saved_bytes' => 0, 'error' => false];
        }

        $disk = Storage::disk('public');
        $fullPath = $disk->path($relativePath);
        if (!is_file($fullPath)) {
            return ['new_path' => null, 'saved_bytes' => 0, 'error' => false];
        }

        $origSize = (int) filesize($fullPath);
        if ($origSize < $minBytes) {
            return ['new_path' => null, 'saved_bytes' => 0, 'error' => false];
        }

        try {
            $img = $this->loadGdImage($fullPath);
            if (!$img) {
                return ['new_path' => null, 'saved_bytes' => 0, 'error' => true];
            }

            $resized = $this->resizeToMaxWidth($img, $maxWidth);
            $newRelative = preg_replace('/\.(png|jpe?g)$/i', '.webp', $relativePath);
            $newFull = $disk->path($newRelative);
            $saved = @imagewebp($resized, $newFull, $quality);

            if ($resized !== $img) {
                imagedestroy($resized);
            }
            imagedestroy($img);

            if ($saved && is_file($newFull)) {
                $newSize = (int) filesize($newFull);
                if ($newSize > 0 && $newSize < $origSize) {
                    @unlink($fullPath);
                    return ['new_path' => $newRelative, 'saved_bytes' => $origSize - $newSize, 'error' => false];
                }
                @unlink($newFull);
            }
        } catch (\Throwable $e) {
            Log::warning("WebP conversion failed for {$relativePath}: " . $e->getMessage());
            return ['new_path' => null, 'saved_bytes' => 0, 'error' => true];
        }

        return ['new_path' => null, 'saved_bytes' => 0, 'error' => false];
    }

    private function loadGdImage(string $path)
    {
        $info = @getimagesize($path);
        if (!$info || empty($info[2])) {
            return null;
        }
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
            default => null,
        };
        if (!$img) {
            return null;
        }

        if ($info[2] === IMAGETYPE_PNG) {
            imagepalettetotruecolor($img);
            imagealphablending($img, true);
            imagesavealpha($img, true);
        }

        return $img;
    }

    private function resizeToMaxWidth($img, int $maxWidth)
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= $maxWidth || $maxWidth <= 0) {
            return $img;
        }

        $newW = $maxWidth;
        $newH = max(1, (int) round(($h / $w) * $newW));
        $dst = imagecreatetruecolor($newW, $newH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);

        return $dst;
    }
}
