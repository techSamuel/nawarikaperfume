<?php

namespace App\Console\Commands;

use App\Services\ImageOptimizationService;
use Illuminate\Console\Command;

class OptimizeUploadedImages extends Command
{
    protected $signature = 'images:optimize-uploads
                            {--prune-orphans : Delete unreferenced auto-generated single-* product images}
                            {--min-kb=120 : Minimum image size in KB to convert to WebP}';

    protected $description = 'Convert oversized PNG/JPG uploads (banners, categories, products) to WebP and optionally prune orphaned product images';

    public function handle(ImageOptimizationService $optimizer): int
    {
        $minBytes = max(10, (int) $this->option('min-kb')) * 1024;
        $prune = (bool) $this->option('prune-orphans');

        $result = $optimizer->optimizeExistingUploads($prune, $minBytes);

        $this->info("Converted to WebP: {$result['converted']} file(s) (Saved {$result['saved_kb']} KB)");
        if ($prune) {
            $this->info("Pruned orphan product images: {$result['pruned_orphans']} file(s)");
        }
        if ($result['errors'] > 0) {
            $this->warn("Skipped with errors: {$result['errors']}");
        }

        return self::SUCCESS;
    }
}
