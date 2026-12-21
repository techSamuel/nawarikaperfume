<?php

namespace App\Console\Commands;

use App\Services\ProductSeoContentService;
use Illuminate\Console\Command;

class RewriteProductSeoContent extends Command
{
    protected $signature = 'products:seo-rewrite
        {--dry-run : Preview the new titles without saving anything}
        {--only= : Limit to "single" or "combo" products}
        {--restore : Restore the original titles/descriptions saved before the first rewrite}';

    protected $description = 'Rewrite product titles (SEO) and Bangla descriptions. Slugs are never changed.';

    public function handle(ProductSeoContentService $service): int
    {
        if ($this->option('restore')) {
            $count = $service->restoreAll();
            $this->info("Restored {$count} product(s) to their original titles and descriptions.");
            return self::SUCCESS;
        }

        $only = $this->option('only');
        if ($only && !in_array($only, ['single', 'combo'], true)) {
            $this->error('--only must be "single" or "combo".');
            return self::INVALID;
        }

        $dry = (bool) $this->option('dry-run');
        $rows = $service->rewriteAll($dry, $only ?: null);

        $table = array_map(fn ($r) => [
            $r['id'],
            $r['type'],
            mb_strimwidth($r['old'], 0, 42, '…'),
            mb_strimwidth($r['new'], 0, 70, '…'),
            $r['changed'] ? ($dry ? 'would change' : 'updated') : 'same',
        ], $rows);

        $this->table(['ID', 'Type', 'Old title', 'New title', 'Result'], $table);

        $changed = count(array_filter($rows, fn ($r) => $r['changed']));
        $skipped = count(array_filter($rows, fn ($r) => $r['type'] === 'skipped'));
        $this->info(($dry ? 'Dry run: ' : '') . "{$changed} product(s) " . ($dry ? 'would be updated' : 'updated') . ", {$skipped} skipped (not recognised as perfumes).");

        return self::SUCCESS;
    }
}
